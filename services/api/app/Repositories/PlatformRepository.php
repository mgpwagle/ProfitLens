<?php

namespace App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PlatformRepository
{
    public function transaction(callable $callback): mixed
    {
        return DB::transaction($callback);
    }

    public function createWorkspace(array $attributes): void
    {
        DB::table('workspaces')->insert($attributes);
    }

    public function createWorkspaceMembership(array $attributes): void
    {
        DB::table('workspace_memberships')->insert($attributes);
    }

    public function workspaceIsActive(string $workspaceId): bool
    {
        return DB::table('workspaces')->where('id', $workspaceId)
            ->where('status', 'ACTIVE')->exists();
    }

    public function businessCodeExists(string $workspaceId, string $businessCode): bool
    {
        return DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('business_code', $businessCode)->exists();
    }

    public function createBusiness(array $attributes): void
    {
        DB::table('businesses')->insert($attributes);
    }

    public function businessesForWorkspace(string $workspaceId): Collection
    {
        return DB::table('businesses')->where('workspace_id', $workspaceId)
            ->orderBy('legal_name')->limit(1000)->get();
    }

    /** @return list<string> */
    public function accessibleBusinessIds(string $workspaceId, string $userId): array
    {
        return DB::table('workspace_business_access')->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)->pluck('business_id')->all();
    }

    public function branchCodeExists(string $workspaceId, string $businessId, string $branchCode): bool
    {
        return DB::table('branches')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('branch_code', $branchCode)->exists();
    }

    public function activeBusinessExists(string $workspaceId, string $businessId): bool
    {
        return DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists();
    }

    public function createBranch(array $attributes): void
    {
        DB::table('branches')->insert($attributes);
    }

    public function grantBusinessAccess(string $workspaceId, string $userId, string $businessId): void
    {
        DB::table('workspace_business_access')->updateOrInsert(
            ['workspace_id' => $workspaceId, 'user_id' => $userId, 'business_id' => $businessId],
            ['created_at' => now()]
        );
    }

    public function grantBranchAccess(string $workspaceId, string $userId, string $businessId, string $branchId): void
    {
        DB::table('workspace_branch_access')->updateOrInsert(
            ['workspace_id' => $workspaceId, 'user_id' => $userId, 'business_id' => $businessId, 'branch_id' => $branchId],
            ['created_at' => now()]
        );
    }

    /** @return list<string> */
    public function accessibleBranchIds(string $workspaceId, string $userId): array
    {
        return DB::table('workspace_branch_access')->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)->pluck('branch_id')->all();
    }

    public function branchesForWorkspace(string $workspaceId, ?string $businessId): Collection
    {
        $query = DB::table('branches')->where('workspace_id', $workspaceId)->where('status', 'ACTIVE');
        if ($businessId !== null) {
            $query->where('business_id', $businessId);
        }

        return $query->orderBy('name')->limit(2000)->get();
    }

    public function unitCodeExists(string $workspaceId, string $unitCode): bool
    {
        return DB::table('units')->where('workspace_id', $workspaceId)
            ->where('unit_code', $unitCode)->exists();
    }

    public function createUnit(array $attributes): void
    {
        DB::table('units')->insert($attributes);
    }

    public function unitsForWorkspace(string $workspaceId): Collection
    {
        return DB::table('units')->where('workspace_id', $workspaceId)
            ->orderBy('unit_code')->limit(500)->get();
    }
}
