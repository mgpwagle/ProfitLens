<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class WorkspaceBusinessAccess
{
    public function allows(string $workspaceId, string $userId, string $role, ?string $businessId): bool
    {
        if (in_array(strtoupper($role), ['OWNER', 'ADMIN'], true)) {
            return true;
        }

        if ($businessId === null || $businessId === '') {
            return false;
        }

        return DB::table('workspace_business_access')
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)
            ->where('business_id', $businessId)
            ->exists();
    }

    public function allowsBranch(string $workspaceId, string $userId, string $role, string $businessId, string $branchId): bool
    {
        if (! $this->allows($workspaceId, $userId, $role, $businessId)) {
            return false;
        }

        // Branch resources use an explicit allow-list for every role, including owner/admin.
        return DB::table('workspace_branch_access')
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)
            ->where('business_id', $businessId)
            ->where('branch_id', $branchId)
            ->exists();
    }
}
