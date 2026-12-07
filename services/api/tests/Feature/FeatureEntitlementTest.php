<?php

namespace Tests\Feature;

use App\Services\FeatureEntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class FeatureEntitlementTest extends TestCase
{
    use RefreshDatabase;

    public function test_explicit_active_entitlement_is_allowed(): void
    {
        $workspaceId = $this->createWorkspace();
        $this->grant($workspaceId, 'profit_leakage_detector');

        $this->assertTrue(app(FeatureEntitlementService::class)->allows(
            $workspaceId,
            'profit_leakage_detector',
        ));
    }

    public function test_missing_disabled_expired_and_unknown_entitlements_fail_closed(): void
    {
        $workspaceId = $this->createWorkspace();
        $this->grant($workspaceId, 'supplier_price_intelligence', false);
        $this->grant($workspaceId, 'cash_flow_analysis', true, now()->subDay());

        $service = app(FeatureEntitlementService::class);

        $this->assertFalse($service->allows($workspaceId, 'profit_leakage_detector'));
        $this->assertFalse($service->allows($workspaceId, 'supplier_price_intelligence'));
        $this->assertFalse($service->allows($workspaceId, 'cash_flow_analysis'));
        $this->assertFalse($service->allows($workspaceId, 'unregistered_feature'));
    }

    private function createWorkspace(): string
    {
        $id = (string) Str::uuid();

        DB::table('workspaces')->insert([
            'id' => $id,
            'name' => 'Entitlement test',
            'status' => 'ACTIVE',
            'base_currency' => 'INR',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function grant(string $workspaceId, string $featureKey, bool $enabled = true, $validUntil = null): void
    {
        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(),
            'workspace_id' => $workspaceId,
            'feature_key' => $featureKey,
            'enabled' => $enabled,
            'valid_from' => now()->subMinute(),
            'valid_until' => $validUntil,
            'source' => 'MANUAL',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
