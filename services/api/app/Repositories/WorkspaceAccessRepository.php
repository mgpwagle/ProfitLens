<?php

namespace App\Repositories;

use App\Models\WorkspaceMembership;
use Illuminate\Support\Facades\DB;

final class WorkspaceAccessRepository
{
    public function workspaceIsActive(string $workspaceId): bool
    {
        return DB::table('workspaces')->where('id', $workspaceId)
            ->where('status', 'ACTIVE')->exists();
    }

    public function activeMembership(string $workspaceId, string $userId): ?WorkspaceMembership
    {
        return WorkspaceMembership::query()->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)->where('status', 'ACTIVE')
            ->whereNull('revoked_at')->first();
    }

    public function activeBusinessBelongsToWorkspace(string $workspaceId, string $businessId): bool
    {
        return DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists();
    }

    public function allowsBusiness(string $workspaceId, string $userId, string $businessId): bool
    {
        return DB::table('workspace_business_access')->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)->where('business_id', $businessId)->exists();
    }

    public function allowsBranch(string $workspaceId, string $userId, string $businessId, string $branchId): bool
    {
        return DB::table('workspace_branch_access')->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)->where('business_id', $businessId)
            ->where('branch_id', $branchId)->exists();
    }

    public function hasActiveEntitlement(string $workspaceId, string $featureKey): bool
    {
        return DB::table('workspace_feature_entitlements')
            ->where('workspace_id', $workspaceId)->where('feature_key', $featureKey)
            ->where('enabled', true)
            ->where(fn ($query) => $query->whereNull('valid_from')->orWhere('valid_from', '<=', now()))
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>', now()))
            ->exists();
    }
}
