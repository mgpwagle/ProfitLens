<?php

namespace App\BusinessObjects\Features;

use App\Models\AuthSession;
use App\Models\User;
use App\Repositories\IdentityRepository;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class IdentityBusinessObject
{
    public function __construct(private readonly IdentityRepository $repository) {}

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
            return $this->repository->transaction(function () use ($data, $email, $audit): User {
                $user = $this->repository->createUser([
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

    public function login(array $data, string $ipAddress, AuditLogger $audit): array
    {
        $email = mb_strtolower(trim($data['email']));
        $user = $this->repository->findUserByEmailLookupHash($this->emailLookupHash($email));

        if (! $user || $user->status !== 'ACTIVE' || ! Hash::check($data['password'], $user->password_hash)) {
            throw ValidationException::withMessages(['credentials' => ['The supplied credentials are invalid.']]);
        }

        $plain = Str::random(64);
        $session = $this->repository->transaction(function () use ($user, $plain, $data, $ipAddress, $audit): AuthSession {
            $session = $this->repository->createSession([
                'id' => (string) Str::uuid(),
                'user_id' => $user->id,
                'token_hash' => hash('sha256', $plain),
                'device_name' => $data['device_name'] ?? 'unknown',
                'ip_hash' => hash_hmac('sha256', $ipAddress, (string) config('app.key')),
                'expires_at' => now()->addDays(30),
                'created_at' => now(),
                'last_used_at' => now(),
            ]);
            $audit->record('IDENTITY_LOGIN', null, $user->id, ['session_id' => $session->id]);

            return $session;
        });

        return ['token' => $plain, 'session' => $session, 'user' => $user];
    }

    public function logout(AuthSession $session, string $userId, AuditLogger $audit): void
    {
        $this->repository->transaction(function () use ($session, $userId, $audit): void {
            $this->repository->revokeCurrentSession($session->id);
            $audit->record('IDENTITY_LOGOUT', null, $userId, ['session_id' => $session->id]);
        });
    }

    public function sessions(string $userId): array
    {
        return $this->repository->activeSessions($userId);
    }

    public function revokeSession(string $sessionId, string $userId, AuditLogger $audit): bool
    {
        return (bool) $this->repository->transaction(function () use ($sessionId, $userId, $audit): int {
            $changed = $this->repository->revokeSession($sessionId, $userId);
            if ($changed) {
                $audit->record('IDENTITY_SESSION_REVOKED', null, $userId, ['session_id' => $sessionId]);
            }

            return $changed;
        });
    }

    public function revokeOtherSessions(string $userId, AuthSession $current, AuditLogger $audit): int
    {
        return $this->repository->transaction(function () use ($userId, $current, $audit): int {
            $count = $this->repository->revokeOtherSessions($userId, $current->id);
            if ($count > 0) {
                $audit->record('IDENTITY_OTHER_SESSIONS_REVOKED', null, $userId, ['count' => $count]);
            }

            return $count;
        });
    }

    public function workspaces(string $userId): array
    {
        return $this->repository->activeWorkspacesForUser($userId);
    }
}
