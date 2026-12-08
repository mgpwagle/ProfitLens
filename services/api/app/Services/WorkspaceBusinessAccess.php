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
}
