<?php

namespace App\Repositories;

use App\Models\AuthSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class IdentityRepository
{
    public function transaction(callable $callback): mixed
    {
        return DB::transaction($callback);
    }

    public function createUser(array $attributes): User
    {
        return User::query()->create($attributes);
    }

    public function findUserByEmailLookupHash(string $hash): ?User
    {
        return User::query()->where('email_lookup_hash', $hash)->first();
    }

    public function createSession(array $attributes): AuthSession
    {
        return AuthSession::query()->create($attributes);
    }

    public function revokeSession(string $sessionId, string $userId): int
    {
        return AuthSession::query()->whereKey($sessionId)->where('user_id', $userId)
            ->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    public function revokeCurrentSession(string $sessionId): int
    {
        return AuthSession::query()->whereKey($sessionId)->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    public function activeSessions(string $userId): array
    {
        return AuthSession::query()->where('user_id', $userId)->whereNull('revoked_at')
            ->where('expires_at', '>', now())->orderByDesc('created_at')
            ->get(['id', 'device_name', 'created_at', 'last_used_at', 'expires_at'])->all();
    }

    public function revokeOtherSessions(string $userId, string $currentSessionId): int
    {
        $query = AuthSession::query()->where('user_id', $userId)
            ->whereNull('revoked_at')->where('id', '<>', $currentSessionId);
        $count = $query->count();
        $query->update(['revoked_at' => now()]);

        return $count;
    }

    public function activeWorkspacesForUser(string $userId): array
    {
        return DB::table('workspace_memberships')
            ->join('workspaces', 'workspaces.id', '=', 'workspace_memberships.workspace_id')
            ->where('workspace_memberships.user_id', $userId)
            ->where('workspace_memberships.status', 'ACTIVE')
            ->whereNull('workspace_memberships.revoked_at')
            ->where('workspaces.status', 'ACTIVE')
            ->orderBy('workspaces.name')
            ->get([
                'workspaces.id as workspace_id', 'workspaces.name', 'workspaces.base_currency',
                'workspace_memberships.role_key',
            ])->all();
    }
}
