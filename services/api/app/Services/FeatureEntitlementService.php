<?php

namespace App\Services;

use App\Repositories\WorkspaceAccessRepository;

class FeatureEntitlementService
{
    public function __construct(private readonly WorkspaceAccessRepository $repository) {}

    public function allows(string $workspaceId, string $featureKey): bool
    {
        if (! in_array($featureKey, (array) config('features.keys', []), true)) {
            return false;
        }

        return $this->repository->hasActiveEntitlement($workspaceId, $featureKey);
    }
}
