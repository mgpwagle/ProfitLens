<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class FeatureEntitlementService
{
    public function allows(string $workspaceId, string $featureKey): bool
    {
        if (! in_array($featureKey, (array) config('features.keys', []), true)) {
            return false;
        }

        return DB::table('workspace_feature_entitlements')
            ->where('workspace_id', $workspaceId)
            ->where('feature_key', $featureKey)
            ->where('enabled', true)
            ->where(function ($query): void {
                $query->whereNull('valid_from')->orWhere('valid_from', '<=', now());
            })
            ->where(function ($query): void {
                $query->whereNull('valid_until')->orWhere('valid_until', '>', now());
            })
            ->exists();
    }
}
