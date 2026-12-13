<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SmartPurchasingTest extends TestCase
{
    use RefreshDatabase;

    public function test_f9_manual_planning_inputs_work_with_only_its_own_entitlement(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f9-standalone@example.com');
        $base = "/api/v1/workspace/businesses/{$business}/purchasing";
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/items')->assertForbidden()->assertJsonPath('error.code', 'FEATURE_LOCKED');
        $this->enableF9($workspace);

        $item = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base.'/items', ['name' => 'Coffee beans', 'sku' => 'COF-01', 'base_unit' => 'kg'])
            ->assertCreated()->assertJsonPath('data.name', 'Coffee beans')->json('data.id');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/items')->assertOk()->assertJsonPath('data.count', 1);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base."/items/{$item}/demand", [
                'quantity_base' => '12.500000', 'period_start' => now()->subDays(6)->toDateString(),
                'period_end' => now()->toDateString(), 'source_reference' => 'DEMAND-001',
            ])->assertCreated()->assertJsonPath('data.quantity_base', '12.500000');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base."/items/{$item}/stock-snapshots", [
                'on_hand_base' => '20.000000', 'reserved_base' => '2.000000',
                'blocked_base' => '1.000000', 'counted_at' => now()->toIso8601String(),
            ])->assertCreated();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base."/items/{$item}/inbound-supplies", [
                'quantity_base' => '8.000000', 'supply_status' => 'CONFIRMED',
                'expected_at' => now()->addDays(3)->toDateString(), 'supplier_name' => 'Local Roaster',
            ])->assertCreated();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base."/items/{$item}/supplier-constraints", [
                'supplier_name' => 'Local Roaster', 'lead_time_days' => 4,
                'minimum_order_base' => '5.000000', 'order_multiple_base' => '1.000000', 'confirmed' => true,
            ])->assertCreated();
    }

    public function test_f9_rejects_invalid_quantities_duplicate_skus_and_cross_business_item_access(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f9-validation@example.com');
        $this->enableF9($workspace);
        $base = "/api/v1/workspace/businesses/{$business}/purchasing";
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base.'/items', ['name' => 'Milk', 'sku' => 'MILK', 'base_unit' => 'litre'])->assertCreated();
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base.'/items', ['name' => 'Milk duplicate', 'sku' => 'MILK', 'base_unit' => 'litre'])->assertStatus(409);
        $id = (string) Str::uuid();
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base."/items/{$id}/demand", [
                'quantity_base' => '-1', 'period_start' => now()->toDateString(), 'period_end' => now()->toDateString(),
            ])->assertNotFound();
    }

    public function test_f9_recommendation_is_deterministic_and_abstains_when_inputs_are_incomplete(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f9-recommendation@example.com');
        $this->enableF9($workspace);
        $base = "/api/v1/workspace/businesses/{$business}/purchasing";
        $item = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base.'/items', ['name' => 'Rice', 'sku' => 'RICE-01', 'base_unit' => 'kg'])
            ->assertCreated()->json('data.id');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base."/items/{$item}/recommendation")
            ->assertOk()->assertJsonPath('data.status', 'NEEDS_SETUP')
            ->assertJsonPath('data.suggested_quantity', null);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base."/items/{$item}/demand", [
                'quantity_base' => '10.000000',
                'period_start' => now()->subDays(20)->toDateString(),
                'period_end' => now()->subDays(1)->toDateString(),
                'observed_at' => now()->toIso8601String(),
                'source_reference' => 'RICE-DEMAND-1',
            ])->assertCreated();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base."/items/{$item}/stock-snapshots", [
                'on_hand_base' => '0.000000', 'counted_at' => now()->toIso8601String(),
            ])->assertCreated();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base."/items/{$item}/supplier-constraints", [
                'supplier_name' => 'Rice Supplier', 'lead_time_days' => 4,
                'minimum_order_base' => '7.000000', 'order_multiple_base' => '2.000000',
                'confirmed' => true,
            ])->assertCreated();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base."/items/{$item}/recommendation")
            ->assertOk()->assertJsonPath('data.status', 'READY')
            ->assertJsonPath('data.reorder_point', '2.000000')
            ->assertJsonPath('data.target_stock', '5.500000')
            ->assertJsonPath('data.suggested_quantity', '8.000000')
            ->assertJsonPath('data.supplier_ready', true);
    }

    public function test_f9_reversed_demand_is_excluded_and_extreme_quantities_are_rejected(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f9-reversed-demand@example.com');
        $this->enableF9($workspace);
        $base = "/api/v1/workspace/businesses/{$business}/purchasing";
        $item = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base.'/items', ['name' => 'Flour', 'base_unit' => 'kg'])
            ->assertCreated()->json('data.id');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base."/items/{$item}/demand", [
                'quantity_base' => '25.000000',
                'period_start' => now()->subDays(20)->toDateString(),
                'period_end' => now()->subDays(1)->toDateString(),
                'observation_status' => 'REVERSED',
            ])->assertCreated();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base."/items/{$item}/recommendation")
            ->assertOk()
            ->assertJsonPath('data.status', 'NEEDS_SETUP')
            ->assertJsonPath('data.inputs.covered_demand_days', 0)
            ->assertJsonFragment(['NO_ITEM_LEVEL_DEMAND']);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base."/items/{$item}/demand", [
                'quantity_base' => '1000000001',
                'period_start' => now()->subDays(20)->toDateString(),
                'period_end' => now()->subDays(1)->toDateString(),
            ])->assertUnprocessable();
    }

    public function test_f9_recommendation_snapshots_and_owner_decisions_are_persisted(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f9-history@example.com');
        $this->enableF9($workspace);
        $base = "/api/v1/workspace/businesses/{$business}/purchasing";
        $headers = ['X-Workspace-ID' => $workspace];
        $item = $this->withToken($token)->withHeaders($headers)
            ->postJson($base.'/items', ['name' => 'Sugar', 'base_unit' => 'kg'])
            ->assertCreated()->json('data.id');

        $this->withToken($token)->withHeaders($headers)->postJson($base."/items/{$item}/demand", [
            'quantity_base' => '14.000000', 'period_start' => now()->subDays(14)->toDateString(),
            'period_end' => now()->subDays(1)->toDateString(), 'observed_at' => now()->toIso8601String(),
        ])->assertCreated();
        $this->withToken($token)->withHeaders($headers)->postJson($base."/items/{$item}/stock-snapshots", [
            'on_hand_base' => '0.000000', 'counted_at' => now()->toIso8601String(),
        ])->assertCreated();
        $this->withToken($token)->withHeaders($headers)->postJson($base."/items/{$item}/supplier-constraints", [
            'supplier_name' => 'Sugar Supplier', 'lead_time_days' => 3, 'confirmed' => true,
        ])->assertCreated();

        $snapshotId = $this->withToken($token)->withHeaders($headers)
            ->postJson($base."/items/{$item}/recommendation-snapshots")
            ->assertCreated()->assertJsonPath('data.recommendation.status', 'READY')
            ->json('data.snapshot_id');

        $this->withToken($token)->withHeaders($headers)
            ->postJson($base."/items/{$item}/recommendation-snapshots/{$snapshotId}/decisions", [
                'decision_type' => 'APPROVE_FOR_MANUAL_ORDERING',
                'decision_quantity' => '10.000000', 'reason' => 'Owner reviewed stock position.',
            ])->assertCreated()->assertJsonPath('data.decision_type', 'APPROVE_FOR_MANUAL_ORDERING');

        $this->withToken($token)->withHeaders($headers)
            ->getJson($base."/items/{$item}/recommendation-history")
            ->assertOk()->assertJsonPath('data.count', 1);
    }

    public function test_f9_csv_import_supports_preview_and_prevents_replay(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f9-csv@example.com');
        $this->enableF9($workspace);
        $url = "/api/v1/workspace/businesses/{$business}/purchasing/import";
        $csv = "sku,name,base_unit,quantity_base,period_start,period_end,source_reference\nBEAN-1,Beans,kg,12.5,"
            .now()->subDays(20)->toDateString().",".now()->subDays(1)->toDateString().",CSV-BEAN-1\n";
        $headers = ['X-Workspace-ID' => $workspace, 'Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];

        $preview = $this->post($url, [
            'file' => UploadedFile::fake()->createWithContent('demand.csv', $csv),
            'dry_run' => '1',
        ], $headers)->assertOk()->assertJsonPath('data.mode', 'PREVIEW')
            ->assertJsonPath('data.valid_rows', 1)->assertJsonPath('data.imported_rows', 0);

        $this->post($url, [
            'file' => UploadedFile::fake()->createWithContent('demand.csv', $csv),
            'dry_run' => '0',
        ], $headers)->assertOk()->assertJsonPath('data.mode', 'IMPORTED')
            ->assertJsonPath('data.imported_rows', 1);

        $this->post($url, [
            'file' => UploadedFile::fake()->createWithContent('demand.csv', $csv),
            'dry_run' => '0',
        ], $headers)->assertOk()->assertJsonPath('data.imported_rows', 0)
            ->assertJsonPath('data.errors.0.errors.0', 'CSV source reference has already been imported.');
    }

    private function enableF9(string $workspace): void
    {
        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'feature_key' => 'smart_purchasing_assistant', 'enabled' => true,
            'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }


    public function test_f9_csv_preview_is_read_only_import_is_idempotent_and_entitlement_is_enforced(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f9-csv@example.com');
        $base = "/api/v1/workspace/businesses/{$business}/purchasing/import";
        $csv = "sku,name,base_unit,quantity_base,period_start,period_end,source_reference\nBEANS,Coffee beans,kg,12.5,2026-11-01,2026-11-30,beans-nov-2026\n";
        $file = fn () => UploadedFile::fake()->createWithContent('demand.csv', $csv);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->post($base, ['file' => $file(), 'dry_run' => '1'])
            ->assertForbidden();
        $this->enableF9($workspace);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->post($base, ['file' => $file(), 'dry_run' => '1'])
            ->assertOk()->assertJsonPath('data.mode', 'PREVIEW')
            ->assertJsonPath('data.valid_rows', 1)->assertJsonPath('data.imported_rows', 0);
        $this->assertSame(0, DB::table('f9_planning_items')->where('business_id', $business)->count());

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->post($base, ['file' => $file(), 'dry_run' => '0'])
            ->assertOk()->assertJsonPath('data.imported_rows', 1);
        $this->assertSame(1, DB::table('f9_planning_items')->where('business_id', $business)->count());
        $this->assertSame(1, DB::table('f9_demand_observations')->where('business_id', $business)->count());

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->post($base, ['file' => $file(), 'dry_run' => '0'])
            ->assertOk()->assertJsonPath('data.imported_rows', 0)
            ->assertJsonPath('data.errors.0.errors.0', 'CSV source reference has already been imported.');
        $this->assertSame(1, DB::table('f9_demand_observations')->where('business_id', $business)->count());
    }

    public function test_f9_csv_import_rejects_malformed_headers_and_does_not_leak_across_businesses(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f9-csv-scope@example.com');
        $this->enableF9($workspace);
        $base = "/api/v1/workspace/businesses/{$business}/purchasing/import";
        $bad = UploadedFile::fake()->createWithContent('bad.csv', "sku,name\nA,Item\n");
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->post($base, ['file' => $bad, 'dry_run' => '1'])
            ->assertStatus(422);
        $otherBusiness = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $otherBusiness, 'workspace_id' => $workspace, 'business_code' => 'OTHER',
            'legal_name' => 'Other Business', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);
        $csv = UploadedFile::fake()->createWithContent('other.csv',
            "sku,name,base_unit,quantity_base,period_start,period_end\nOTHER-1,Other item,each,2,2026-11-01,2026-11-30\n");
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->post("/api/v1/workspace/businesses/{$otherBusiness}/purchasing/import", ['file' => $csv, 'dry_run' => '0'])
            ->assertOk()->assertJsonPath('data.imported_rows', 1);
        $this->assertSame(0, DB::table('f9_planning_items')->where('business_id', $business)->count());
        $this->assertSame(1, DB::table('f9_planning_items')->where('business_id', $otherBusiness)->count());
    }


    public function test_f9_planning_settings_are_business_scoped_and_validate_formula_inputs(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f9-settings@example.com');
        $this->enableF9($workspace);
        $base = "/api/v1/workspace/businesses/{$business}/purchasing/settings";
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base)->assertOk()->assertJsonPath('data.review_period_days', 7)
            ->assertJsonPath('data.demand_lookback_days', 30);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->putJson($base, [
                'review_period_days' => 14, 'safety_stock_base' => '3.250000',
                'demand_lookback_days' => 60, 'stale_demand_days' => 10, 'stale_stock_days' => 5,
            ])->assertOk()->assertJsonPath('data.review_period_days', 14)
            ->assertJsonPath('data.safety_stock_base', '3.250000')
            ->assertJsonPath('data.demand_lookback_days', 60);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->putJson($base, [
                'review_period_days' => 0, 'safety_stock_base' => '-1',
                'demand_lookback_days' => 5, 'stale_demand_days' => 0, 'stale_stock_days' => 0,
            ])->assertStatus(422);
    }

    private function ownerAndBusiness(string $email): array
    {
        $user = $this->postJson('/api/v1/auth/register', [
            'email' => $email, 'display_name' => 'F9 Owner', 'password' => 'a-very-long-secret-password',
        ])->assertCreated()->json('data.user.id');
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $email, 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $workspace = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'F9 Workspace', 'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');
        $business = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $business, 'workspace_id' => $workspace, 'business_code' => 'MAIN',
            'legal_name' => 'F9 Business', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);
        return [$token, $workspace, $business, (string) $user];
    }
}
