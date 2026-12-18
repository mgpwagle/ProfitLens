<?php

namespace App\\Repositories;

use Illuminate\\Support\\Facades\\DB;

final class WorkspaceMembershipRepository
{
    /**
     * Invitation tokens are high-entropy capabilities. The token hash is the
     * lookup key before a workspace is known; lock the row inside the caller's
     * transaction, then all subsequent writes use the discovered workspace_id.
     */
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

    /**
     * Revoke every business/branch grant for one member inside one workspace.
     * This is intentionally workspace+member scoped: a member may have grants
     * for multiple businesses, so requiring one business_id would be incorrect.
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
