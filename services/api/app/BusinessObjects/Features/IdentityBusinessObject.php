<?php

namespace App\BusinessObjects\Features;

use App\Models\AuthSession;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class IdentityBusinessObject
{
    private function emailLookupHash(string $email): string
    {
        $key = (string) config('identity.email_lookup_key');
        if (strlen($key) < 32) {
            throw new RuntimeException('EMAIL_LOOKUP_KEY must be configured with at least 32 characters.');
        }
        return hash_hmac('sha256', $email, $key);
    }

    public function register(array $data, AuditLogger $audit): User
    {
        $email = mb_strtolower(trim($data['email']));
        try {
            return DB::transaction(function () use ($data, $email, $audit): User {
                $user = User::query()->create([
                    'id' => (string) Str::uuid(),
                    'email_ciphertext' => Crypt::encryptString($email),
                    'email_lookup_hash' => $this->emailLookupHash($email),
                    'display_name' => trim($data['display_name']),
                    'password_hash' => Hash::make($data['password']),
                    'status' => 'ACTIVE',
                ]);
                $audit->record('IDENTITY_REGISTERED', null, $user->id);
                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => ['Unable to create account with these details.']]);
        }
    }

    public function login(array $data, Request $request, AuditLogger $audit): array
    {
        $email = mb_strtolower(trim($data['email']));
        $user = User::query()->where('email_lookup_hash', $this->emailLookupHash($email))->first();
        if (! $user || $user->status !== 'ACTIVE' || ! Hash::check($data['password'], $user->password_hash)) {
            throw ValidationException::withMessages(['credentials' => ['The supplied credentials are invalid.']]);
        }
        $plain = Str::random(64);
        $session = DB::transaction(function () use ($user, $plain, $data, $request, $audit): AuthSession {
            $session = AuthSession::query()->create([
                'id' => (string) Str::uuid(), 'user_id' => $user->id,
                'token_hash' => hash('sha256', $plain),
                'device_name' => $data['device_name'] ?? 'unknown',
                'ip_hash' => hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')),
                'expires_at' => now()->addDays(30), 'created_at' => now(), 'last_used_at' => now(),
            ]);
            $audit->record('IDENTITY_LOGIN', null, $user->id, ['session_id' => $session->id]);
            return $session;
        });
        return ['token' => $plain, 'session' => $session, 'user' => $user];
    }

    public function logout(AuthSession $session, string $userId, AuditLogger $audit): void
    {
        DB::transaction(function () use ($session, $userId, $audit): void {
            AuthSession::query()->whereKey($session->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $audit->record('IDENTITY_LOGOUT', null, $userId, ['session_id' => $session->id]);
        });
    }

    public function sessions(string $userId): array
    {
        return AuthSession::query()->where('user_id', $userId)->whereNull('revoked_at')
            ->where('expires_at', '>', now())->orderByDesc('created_at')
            ->get(['id', 'device_name', 'created_at', 'last_used_at', 'expires_at'])->all();
    }

    public function revokeSession(string $sessionId, string $userId, AuditLogger $audit): bool
    {
        return (bool) DB::transaction(function () use ($sessionId, $userId, $audit): int {
            $changed = AuthSession::query()->whereKey($sessionId)->where('user_id', $userId)
                ->whereNull('revoked_at')->update(['revoked_at' => now()]);
            if ($changed) $audit->record('IDENTITY_SESSION_REVOKED', null, $userId, ['session_id' => $sessionId]);
            return $changed;
        });
    }

    public function revokeOtherSessions(string $userId, AuthSession $current, AuditLogger $audit): int
    {
        return DB::transaction(function () use ($userId, $current, $audit): int {
            $query = AuthSession::query()->where('user_id', $userId)->whereNull('revoked_at')->where('id', '<>', $current->id);
            $count = $query->count();
            $query->update(['revoked_at' => now()]);
            if ($count > 0) $audit->record('IDENTITY_OTHER_SESSIONS_REVOKED', null, $userId, ['count' => $count]);
            return $count;
        });
    }

    public function workspaces(string $userId): array
    {
        return DB::table('workspace_memberships')
            ->join('workspaces', 'workspaces.id', '=', 'workspace_memberships.workspace_id')
            ->where('workspace_memberships.user_id', $userId)->where('workspace_memberships.status', 'ACTIVE')
            ->whereNull('workspace_memberships.revoked_at')->where('workspaces.status', 'ACTIVE')
            ->orderBy('workspaces.name')->get([
                'workspaces.id as workspace_id', 'workspaces.name', 'workspaces.base_currency',
                'workspace_memberships.role_key',
            ])->all();
    }
}
