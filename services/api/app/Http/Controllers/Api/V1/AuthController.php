<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuthSession;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\AccountRecoveryService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AuthController extends Controller
{
    private function emailLookupHash(string $email): string
    {
        $key = (string) config('identity.email_lookup_key');
        if (strlen($key) < 32) {
            throw new RuntimeException('EMAIL_LOOKUP_KEY must be configured with at least 32 characters.');
        }

        return hash_hmac('sha256', $email, $key);
    }

    public function register(Request $request, AuditLogger $audit, AccountRecoveryService $recovery)
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254'],
            'display_name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:12', 'max:200'],
        ]);
        $email = mb_strtolower(trim($data['email']));
        $lookupHash = $this->emailLookupHash($email);

        try {
            $user = DB::transaction(function () use ($data, $email, $lookupHash, $audit) {
                $user = User::query()->create([
                    'id' => (string) Str::uuid(),
                    'email_ciphertext' => Crypt::encryptString($email),
                    'email_lookup_hash' => $lookupHash,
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

        // Start the verification flow immediately; delivery failures are safely
        // recorded by the recovery service and can be retried by the user later.
        $recovery->sendVerification($user);

        return response()->json(['data' => ['user' => [
            'id' => $user->id, 'email' => $user->emailAddress(), 'display_name' => $user->display_name,
        ]]], 201);
    }

    public function login(Request $request, AuditLogger $audit)
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', 'max:200'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        $email = mb_strtolower(trim($data['email']));
        $user = User::query()->where('email_lookup_hash', $this->emailLookupHash($email))->first();

        if (! $user || $user->status !== 'ACTIVE' || ! Hash::check($data['password'], $user->password_hash)) {
            throw ValidationException::withMessages(['credentials' => ['The supplied credentials are invalid.']]);
        }

        $plain = Str::random(64);
        $session = DB::transaction(function () use ($user, $plain, $data, $request, $audit) {
            $session = AuthSession::query()->create([
                'id' => (string) Str::uuid(),
                'user_id' => $user->id,
                'token_hash' => hash('sha256', $plain),
                'device_name' => $data['device_name'] ?? 'unknown',
                'ip_hash' => hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')),
                'expires_at' => now()->addDays(30),
                'created_at' => now(),
                'last_used_at' => now(),
            ]);
            $audit->record('IDENTITY_LOGIN', null, $user->id, ['session_id' => $session->id]);

            return $session;
        });

        return response()->json(['data' => [
            'token' => $plain,
            'token_type' => 'Bearer',
            'expires_at' => $session->expires_at,
            'user' => ['id' => $user->id, 'email' => $user->emailAddress(), 'display_name' => $user->display_name],
        ]]);
    }

    public function logout(Request $request, AuditLogger $audit)
    {
        $session = $request->attributes->get('auth_session');
        DB::transaction(function () use ($session, $request, $audit) {
            AuthSession::query()->whereKey($session->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $audit->record('IDENTITY_LOGOUT', null, $request->user()->id, ['session_id' => $session->id]);
        });

        return response()->json(['data' => ['revoked' => true]]);
    }

    public function sessions(Request $request)
    {
        $sessions = AuthSession::query()->where('user_id', $request->user()->id)
            ->whereNull('revoked_at')->where('expires_at', '>', now())
            ->orderByDesc('created_at')->get(['id', 'device_name', 'created_at', 'last_used_at', 'expires_at']);

        return response()->json(['data' => $sessions]);
    }

    public function revokeSession(Request $request, string $sessionId, AuditLogger $audit)
    {
        $affected = DB::transaction(function () use ($sessionId, $request, $audit) {
            $changed = AuthSession::query()->whereKey($sessionId)->where('user_id', $request->user()->id)
                ->whereNull('revoked_at')->update(['revoked_at' => now()]);
            if ($changed) {
                $audit->record('IDENTITY_SESSION_REVOKED', null, $request->user()->id, ['session_id' => $sessionId]);
            }

            return $changed;
        });

        return response()->json(['data' => ['revoked' => (bool) $affected]]);
    }

    public function revokeOtherSessions(Request $request, AuditLogger $audit)
    {
        $currentSession = $request->attributes->get('auth_session');
        $revokedCount = DB::transaction(function () use ($request, $currentSession, $audit): int {
            $query = AuthSession::query()->where('user_id', $request->user()->id)
                ->whereNull('revoked_at')->where('id', '<>', $currentSession->id);
            $count = $query->count();
            $query->update(['revoked_at' => now()]);
            if ($count > 0) {
                $audit->record('IDENTITY_OTHER_SESSIONS_REVOKED', null, $request->user()->id, ['count' => $count]);
            }

            return $count;
        });

        return response()->json(['data' => ['revoked_count' => $revokedCount, 'current_session_preserved' => true]]);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json(['data' => [
            'id' => $user->id, 'email' => $user->emailAddress(), 'display_name' => $user->display_name,
        ]]);
    }

    public function workspaces(Request $request)
    {
        $items = DB::table('workspace_memberships')
            ->join('workspaces', 'workspaces.id', '=', 'workspace_memberships.workspace_id')
            ->where('workspace_memberships.user_id', $request->user()->id)
            ->where('workspace_memberships.status', 'ACTIVE')
            ->whereNull('workspace_memberships.revoked_at')
            ->where('workspaces.status', 'ACTIVE')
            ->orderBy('workspaces.name')
            ->get([
                'workspaces.id as workspace_id',
                'workspaces.name',
                'workspaces.base_currency',
                'workspace_memberships.role_key',
            ]);

        return response()->json(['data' => $items]);
    }

    public function sendVerification(Request $request, AccountRecoveryService $recovery)
    {
        $recovery->sendVerification($request->user());

        return response()->json(['data' => ['message' => 'If verification is available, an email will be sent.']], 202);
    }

    public function verifyEmail(Request $request, AccountRecoveryService $recovery)
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:64']]);
        if (! $recovery->verifyEmail($data['token'])) {
            throw ValidationException::withMessages(['token' => ['This verification link is invalid or has expired.']]);
        }

        return response()->json(['data' => ['verified' => true]]);
    }

    public function forgotPassword(Request $request, AccountRecoveryService $recovery)
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:254']]);
        $recovery->requestPasswordReset($data['email']);

        return response()->json(['data' => ['message' => 'If an account matches those details, password reset instructions will be sent.']], 202);
    }

    public function resetPassword(Request $request, AccountRecoveryService $recovery)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'min:12', 'max:200'],
        ]);
        if (! $recovery->resetPassword($data['token'], $data['password'])) {
            throw ValidationException::withMessages(['token' => ['This password reset link is invalid or has expired.']]);
        }

        return response()->json(['data' => ['password_reset' => true]]);
    }
}
