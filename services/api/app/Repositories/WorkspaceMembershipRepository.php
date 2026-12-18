<?php

namespace App\\Repositories;

use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Collection;

final class WorkspaceMembershipRepository
{
    public function transaction(callable $callback): mixed
    {
        return DB::transaction($callback);
    }

    /** @return Collection<int, object> */
    public function activeMembers(string $workspaceId): Collection
    {
        return DB::table('workspace_memberships as wm')
            ->join('users as u', 'u.id', '=', 'wm.user_id')
            ->where('wm.workspace_id', $workspaceId)
            ->where('wm.status', 'ACTIVE')
            ->whereNull('wm.revoked_at')
            ->orderBy('u.display_name')
            ->get([
                'wm.user_id', 'wm.role_key', 'wm.status', 'wm.created_at',
                'u.display_name',
            ]);
    }

    public function pendingInvitationExists(string $workspaceId, string $emailLookupHash): bool
    {
        return DB::table('workspace_invitations')
            ->where('workspace_id', $workspaceId)
            ->where('invited_email_lookup_hash', $emailLookupHash)
            ->where('status', 'PENDING')
            ->where('expires_at', '>', now())
            ->exists();
    }

    public function createInvitation(array $attributes): void
    {
        DB::table('workspace_invitations')->insert($attributes);
    }

    public function lockPendingInvitationByTokenHash(string $tokenHash): ?object
    {
        return DB::table('workspace_invitations')
            ->where('token_hash', $tokenHash)
            ->where('status', 'PENDING')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->lockForUpdate()
            ->first();
    }

    public function findMembership(string $workspaceId, string $userId): ?object
    {
        return DB::table('workspace_memberships')
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)
            ->first();
    }

    public function findActiveMembership(string $workspaceId, string $userId): ?object
    {
        return DB::table('workspace_memberships')
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)
            ->where('status', 'ACTIVE')
            ->whereNull('revoked_at')
            ->first();
    }

    public function createMembership(array $attributes): void
    {
        DB::table('workspace_memberships')->insert($attributes);
    }

    public function updateMembership(string $workspaceId, string $userId, array $attributes): int
    {
        return DB::table('workspace_memberships')
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)
            ->update($attributes);
    }

    public function updatePendingInvitation(string $workspaceId, string $invitationId, array $attributes): int
    {
        return DB::table('workspace_invitations')
            ->where('workspace_id', $workspaceId)
            ->where('id', $invitationId)
            ->where('status', 'PENDING')
            ->update($attributes);
    }

    /**
     * Revoke every business/branch grant for one member inside one workspace.
     */
    public function deleteBusinessAndBranchAccess(string $workspaceId, string $userId): void
    {
        DB::table('workspace_business_access')
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)
            ->delete();

        DB::table('workspace_branch_access')
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)
            ->delete();
    }
}
