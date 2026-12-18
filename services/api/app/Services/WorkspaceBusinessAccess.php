<?php

namespace App\Services;

use App\Repositories\WorkspaceAccessRepository;

class WorkspaceBusinessAccess
{
    public function __construct(private readonly WorkspaceAccessRepository $repository) {}

    public function allows(string $workspaceId, string $userId, string $role, ?string $businessId): bool
    {
        if ($businessId === null || $businessId === '') {
            return false;
        }

        // Authorization must never grant access to a business outside the
        // selected workspace, including for workspace owners and admins.
        if (! $this->repository->activeBusinessBelongsToWorkspace($workspaceId, $businessId)) {
            return false;
        }

        if (in_array(strtoupper($role), ['OWNER', 'ADMIN'], true)) {
            return true;
        }

        return $this->repository->allowsBusiness($workspaceId, $userId, $businessId);
    }

    public function allowsBranch(string $workspaceId, string $userId, string $role, string $businessId, string $branchId): bool
    {
        if (! $this->allows($workspaceId, $userId, $role, $businessId)) {
            return false;
        }

        // Branch resources use an explicit allow-list for every role, including owner/admin.
        return $this->repository->allowsBranch($workspaceId, $userId, $businessId, $branchId);
    }
}
