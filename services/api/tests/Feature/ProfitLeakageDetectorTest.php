<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProfitLeakageDetectorTest extends TestCase
{
    use RefreshDatabase;

    public function test_f1_is_independently_entitled_and_accepts_manual_observations(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f1-manual@example.com');
        $base = "/api/v1/workspace/businesses/{$business}/profit-leakage";
        $headers = ['X-Workspace-ID' => $workspace];
        $this->withToken($token)->withHeaders($headers)->getJson($base.'/dashboard')->assertForbidden();
        $this->enableF1($workspace);
        $this->withToken($token)->withHeaders($headers)->postJson($base.'/observations', [
            'event_type' => 'PURCHASE', 'occurred_on' => now()->subDays(3)->toDateString(),
            'product_name' => 'Coffee Beans', 'quantity' => 10, 'unit_cost' => '30.00',
            'currency' => 'INR', 'reference' => 'INV-1',
        ])->assertCreated()->assertJsonPath('data.product_name', 'Coffee Beans');
        $this->withToken($token)->withHeaders($headers)->getJson($base.'/observations')
            ->assertOk()->assertJsonPath('data.observations.0.product_name', 'Coffee Beans');
    }

    public function test_csv_import_and_data_driven_thresholds_use_business_history(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f1-csv@example.com');
        $this->enableF1($workspace);
        $base = "/api/v1/workspace/businesses/{$business}/profit-leakage";
        $csv = "event_type,occurred_on,product_name,quantity,unit_cost,currency,reference\n";
        foreach ([60, 50, 40] as $i => $days) {
            $csv .= "PURCHASE,".now()->subDays($days)->toDateString().",Coffee Beans,10,30.00,INR,OLD-{$i}\n";
        }
        $csv .= "PURCHASE,".now()->subDays(2)->toDateString().",Coffee Beans,10,36.00,INR,NEW-1\n";
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->post($base.'/import', ['file' => UploadedFile::fake()->createWithContent('f1.csv', $csv)])
            ->assertCreated()->assertJsonPath('data.imported_count', 4);
        $dashboard = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/dashboard?days=30')->assertOk();
        $this->assertNotEmpty(collect($dashboard->json('data.alerts'))->where('type', 'PURCHASE_COST_INCREASE')->all());
        $this->assertSame(4.5, $dashboard->json('data.thresholds.recommended.cost_increase_absolute'));
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->putJson($base.'/settings', ['custom_thresholds' => ['cost_increase_percent' => 25]])
            ->assertOk()->assertJsonPath('data.custom_thresholds.cost_increase_percent', 25);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/dashboard?days=60')->assertOk()->assertJsonPath('data.period_days', 60);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/dashboard?days=90')->assertOk()->assertJsonPath('data.period_days', 90);
    }

    public function test_invalid_csv_is_atomic_and_alert_actions_require_dismissal_reason(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f1-actions@example.com');
        $this->enableF1($workspace);
        $base = "/api/v1/workspace/businesses/{$business}/profit-leakage";
        $bad = "event_type,occurred_on\nNOT_VALID,".now()->toDateString()."\n";
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->post($base.'/import', ['file' => UploadedFile::fake()->createWithContent('bad.csv', $bad)])
            ->assertUnprocessable();
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/observations')->assertOk()->assertJsonCount(0, 'data.observations');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base.'/alerts/not-a-real-alert/actions', ['action' => 'DISMISSED', 'reason' => 'Invalid alert key regression test'])
            ->assertNotFound();
    }

    public function test_observations_are_isolated_by_business_and_workspace(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f1-isolation@example.com');
        $this->enableF1($workspace);
        $other = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $other, 'workspace_id' => $workspace, 'business_code' => 'OTHER',
            'legal_name' => 'Other Business', 'timezone_name' => 'Asia/Kolkata', 'status' => 'ACTIVE', 'created_at' => now(),
        ]);
        $base = "/api/v1/workspace/businesses/{$business}/profit-leakage";
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
            'event_type' => 'PURCHASE', 'occurred_on' => now()->toDateString(), 'product_name' => 'Rice', 'unit_cost' => 30,
        ])->assertCreated();
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$other}/profit-leakage/observations")
            ->assertOk()->assertJsonCount(0, 'data.observations');
    }

    public function test_discount_spikes_and_alert_action_history_are_supported(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f1-discount@example.com');
        $this->enableF1($workspace);
        $base = "/api/v1/workspace/businesses/{$business}/profit-leakage";
        foreach ([55, 48, 40] as $days) {
            $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
                'event_type' => 'DISCOUNT', 'occurred_on' => now()->subDays($days)->toDateString(),
                'product_name' => 'Coffee Beans', 'amount' => '10.00', 'currency' => 'INR',
            ])->assertCreated();
        }
        foreach ([20, 14, 8] as $days) {
            $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
                'event_type' => 'DISCOUNT', 'occurred_on' => now()->subDays($days)->toDateString(),
                'product_name' => 'Coffee Beans', 'amount' => '20.00', 'currency' => 'INR',
            ])->assertCreated();
        }
        $dashboard = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/dashboard?days=30')->assertOk();
        $alert = collect($dashboard->json('data.alerts'))->firstWhere('type', 'DISCOUNT_SPIKE');
        $this->assertNotNull($alert);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base.'/alerts/'.$alert['id'].'/actions', ['action' => 'ACKNOWLEDGED'])
            ->assertOk()->assertJsonPath('data.workflow_status', 'ACKNOWLEDGED');
        $assignee = DB::table('workspace_memberships')->where('workspace_id', $workspace)->where('status', 'ACTIVE')->value('user_id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base.'/alerts/'.$alert['id'].'/actions', ['action' => 'ASSIGNED', 'assigned_to_user_id' => $assignee])
            ->assertOk()->assertJsonPath('data.workflow_status', 'ASSIGNED');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($base.'/alerts/'.$alert['id'].'/actions', ['action' => 'RESOLVED'])
            ->assertOk()->assertJsonPath('data.workflow_status', 'RESOLVED');
        // New evidence must not create a new alert identity or erase the saved workflow.
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
            'event_type' => 'DISCOUNT', 'occurred_on' => now()->subDays(3)->toDateString(),
            'product_name' => 'Coffee Beans', 'amount' => '25.00', 'currency' => 'INR',
        ])->assertCreated();
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/dashboard?days=30')->assertOk()
            ->assertJsonPath('data.alerts.0.workflow_status', 'RESOLVED');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/alerts/'.$alert['id'].'/history')
            ->assertOk()->assertJsonCount(3, 'data.events');
    }

    public function test_category_margin_below_cost_and_missing_cost_safeguards(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f1-coverage@example.com');
        $this->enableF1($workspace);
        $base = "/api/v1/workspace/businesses/{$business}/profit-leakage";
        foreach ([55, 48, 40] as $days) {
            $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
                'event_type' => 'SALE', 'occurred_on' => now()->subDays($days)->toDateString(),
                'product_name' => 'Coffee', 'category_name' => 'Beverages', 'quantity' => 1,
                'unit_cost' => 50, 'unit_price' => 100, 'amount' => 100, 'currency' => 'INR',
            ])->assertCreated();
        }
        foreach ([20, 14, 8] as $days) {
            $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
                'event_type' => 'SALE', 'occurred_on' => now()->subDays($days)->toDateString(),
                'product_name' => 'Coffee', 'category_name' => 'Beverages', 'quantity' => 1,
                'unit_cost' => 80, 'unit_price' => 100, 'amount' => 100, 'currency' => 'INR',
            ])->assertCreated();
            $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
                'event_type' => 'SALE', 'occurred_on' => now()->subDays($days)->toDateString(),
                'product_name' => 'Tea', 'category_name' => 'Hot drinks', 'quantity' => 1,
                'unit_cost' => 120, 'unit_price' => 100, 'amount' => 100, 'currency' => 'INR',
            ])->assertCreated();
            $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
                'event_type' => 'SALE', 'occurred_on' => now()->subDays($days)->toDateString(),
                'product_name' => 'Unknown cost', 'quantity' => 1,
                'unit_price' => 100, 'amount' => 100, 'currency' => 'INR',
            ])->assertCreated();
        }
        foreach ([18, 12, 6] as $days) {
            $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
                'event_type' => 'STOCK_ADJUSTMENT', 'occurred_on' => now()->subDays($days)->toDateString(),
                'product_name' => 'Uncounted stock', 'currency' => 'INR',
            ])->assertCreated();
        }
        $dashboard = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/dashboard?days=30')->assertOk();
        $alerts = collect($dashboard->json('data.alerts'));
        $this->assertTrue($alerts->contains(fn ($alert) => $alert['type'] === 'CATEGORY_MARGIN_DETERIORATION'));
        $this->assertTrue($alerts->contains(fn ($alert) => $alert['type'] === 'SELLING_PRICE_BELOW_COST'));
        $this->assertFalse($alerts->contains(fn ($alert) => $alert['subject'] === 'Unknown cost'));
        $this->assertFalse($alerts->contains(fn ($alert) => $alert['type'] === 'STOCK_ADJUSTMENT_RECORDED_VALUE'));
        $this->assertGreaterThan(0, $dashboard->json('data.data_gaps.missing_unit_cost'));
    }

    public function test_return_wastage_and_both_stock_adjustment_directions_use_quantity_history(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f1-quantity-baselines@example.com');
        $this->enableF1($workspace);
        $base = "/api/v1/workspace/businesses/{$business}/profit-leakage";

        foreach ([60, 50, 40] as $days) {
            foreach (['RETURN', 'WASTAGE'] as $type) {
                $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
                    'event_type' => 'SALE', 'occurred_on' => now()->subDays($days)->toDateString(),
                    'product_name' => 'Coffee '.$type, 'quantity' => 10, 'unit_price' => 10,
                    'unit_cost' => 5, 'amount' => 100, 'currency' => 'INR',
                ])->assertCreated();
                $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
                    'event_type' => $type, 'occurred_on' => now()->subDays($days)->toDateString(),
                    'product_name' => 'Coffee '.$type, 'quantity' => 1, 'unit_cost' => 5,
                    'amount' => 5, 'currency' => 'INR',
                ])->assertCreated();
            }
            foreach (['INCREASE', 'DECREASE'] as $direction) {
                $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
                    'event_type' => 'STOCK_ADJUSTMENT', 'occurred_on' => now()->subDays($days)->toDateString(),
                    'product_name' => 'Stock '.$direction, 'stock_adjustment_direction' => $direction,
                    'quantity' => 1, 'unit_cost' => 10, 'currency' => 'INR',
                ])->assertCreated();
            }
        }

        foreach ([20, 14, 8] as $days) {
            foreach (['RETURN', 'WASTAGE'] as $type) {
                $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
                    'event_type' => 'SALE', 'occurred_on' => now()->subDays($days)->toDateString(),
                    'product_name' => 'Coffee '.$type, 'quantity' => 10, 'unit_price' => 10,
                    'unit_cost' => 5, 'amount' => 100, 'currency' => 'INR',
                ])->assertCreated();
                $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
                    'event_type' => $type, 'occurred_on' => now()->subDays($days)->toDateString(),
                    'product_name' => 'Coffee '.$type, 'quantity' => 5, 'unit_cost' => 5,
                    'amount' => 25, 'currency' => 'INR',
                ])->assertCreated();
            }
            foreach (['INCREASE', 'DECREASE'] as $direction) {
                $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
                    'event_type' => 'STOCK_ADJUSTMENT', 'occurred_on' => now()->subDays($days)->toDateString(),
                    'product_name' => 'Stock '.$direction, 'stock_adjustment_direction' => $direction,
                    'quantity' => 10, 'unit_cost' => 10, 'currency' => 'INR',
                ])->assertCreated();
            }
        }

        $dashboard = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/dashboard?days=30')->assertOk();
        $types = collect($dashboard->json('data.alerts'))->pluck('type');
        $this->assertTrue($types->contains('RETURN_RATE_ANOMALY'));
        $this->assertTrue($types->contains('WASTAGE_RATE_ANOMALY'));
        $this->assertTrue($types->contains('STOCK_ADJUSTMENT_INCREASE'));
        $this->assertTrue($types->contains('STOCK_ADJUSTMENT_DECREASE'));
    }

    public function test_supplier_purchase_baselines_are_independent_and_use_supplier_history_thresholds(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f1-supplier-baseline@example.com');
        $this->enableF1($workspace);
        $base = "/api/v1/workspace/businesses/{$business}/profit-leakage";

        foreach ([60, 50, 40] as $days) {
            foreach (['Supplier A' => 10, 'Supplier B' => 100] as $supplier => $cost) {
                $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
                    'event_type' => 'PURCHASE', 'occurred_on' => now()->subDays($days)->toDateString(),
                    'product_name' => 'Coffee Beans', 'supplier_name' => $supplier,
                    'quantity' => 10, 'unit_cost' => $cost, 'currency' => 'INR',
                ])->assertCreated();
            }
        }

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
            'event_type' => 'PURCHASE', 'occurred_on' => now()->subDays(2)->toDateString(),
            'product_name' => 'Coffee Beans', 'supplier_name' => 'Supplier B',
            'quantity' => 10, 'unit_cost' => 150, 'currency' => 'INR',
        ])->assertCreated();

        $dashboard = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/dashboard?days=30')->assertOk();
        $alerts = collect($dashboard->json('data.alerts'));

        $this->assertFalse($alerts->contains(fn ($alert) => $alert['type'] === 'PURCHASE_COST_INCREASE'));
        $supplierAlert = $alerts->first(fn ($alert) => $alert['type'] === 'SUPPLIER_PURCHASE_COST_INCREASE'
            && $alert['evidence']['supplier'] === 'Supplier B');
        $this->assertNotNull($supplierAlert);
        $this->assertEquals(50.0, (float) $supplierAlert['evidence']['change_percent']);
        $this->assertSame(1.0, (float) $supplierAlert['evidence']['threshold_percent']);
    }

    public function test_supplier_cost_above_selling_price_is_detected_without_sale_cost_snapshot(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f1-supplier-spread@example.com');
        $this->enableF1($workspace);
        $base = "/api/v1/workspace/businesses/{$business}/profit-leakage";

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
            'event_type' => 'PURCHASE', 'occurred_on' => now()->subDays(2)->toDateString(),
            'product_name' => 'Coffee Beans', 'supplier_name' => 'Local Supplier',
            'quantity' => 1, 'unit_cost' => 30, 'currency' => 'INR',
        ])->assertCreated();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)->postJson($base.'/observations', [
            'event_type' => 'SALE', 'occurred_on' => now()->subDay()->toDateString(),
            'product_name' => 'Coffee Beans', 'quantity' => 1,
            'unit_price' => 25, 'currency' => 'INR',
        ])->assertCreated();

        $dashboard = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($base.'/dashboard?days=30')->assertOk();
        $alert = collect($dashboard->json('data.alerts'))->firstWhere('type', 'SUPPLIER_COST_ABOVE_SELLING_PRICE');

        $this->assertNotNull($alert);
        $this->assertSame('Local Supplier', $alert['evidence']['supplier']);
        $this->assertEquals(5.0, (float) $alert['estimated_impact']);
        $this->assertCount(2, $alert['evidence']['evidence_ids']);
    }

    public function test_xlsx_parser_failures_return_a_safe_standard_api_error(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f1-xlsx-error@example.com');
        $this->enableF1($workspace);

        $parser = $this->createMock(\App\Services\XlsxInvoiceParser::class);
        $parser->method('extract')->willThrowException(new \RuntimeException('private parser path and secret detail'));
        $this->app->instance(\App\Services\XlsxInvoiceParser::class, $parser);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->post('/api/v1/workspace/businesses/'.$business.'/profit-leakage/import-xlsx', [
                'file' => UploadedFile::fake()->create(
                    'invalid.xlsx',
                    2,
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.message', 'One or more fields need attention.')
            ->assertDontSee('private parser path and secret detail');
    }


    public function test_f1_business_object_standard_crud_contract_is_tenant_scoped_and_preserves_imported_evidence(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f1-bo-crud@example.com');
        $this->enableF1($workspace);
        $actor = (string) DB::table('workspace_memberships')
            ->where('workspace_id', $workspace)->where('status', 'ACTIVE')->value('user_id');
        $bo = app(\\App\\BusinessObjects\\Features\\F1ProfitLeakageBusinessObject::class);

        $validated = $bo->validatePost([
            'event_type' => 'PURCHASE',
            'occurred_on' => now()->toDateString(),
            'product_name' => 'Manual Coffee',
            'quantity' => 2,
            'unit_cost' => 10,
        ]);
        $this->assertSame('INR', $validated['currency']);

        $record = $bo->post([
            'workspace_id' => $workspace,
            'business_id' => $business,
            'created_by_user_id' => $actor,
            'event_type' => 'PURCHASE',
            'occurred_on' => now()->toDateString(),
            'product_name' => 'Manual Coffee',
            'quantity' => 2,
            'unit_cost' => 10,
        ]);
        $this->assertSame('Manual Coffee', $record->product_name);

        $updated = $bo->put((string) $record->id, [
            'workspace_id' => $workspace,
            'business_id' => $business,
            'updated_by_user_id' => $actor,
            'product_name' => 'Updated Coffee',
        ]);
        $this->assertSame('Updated Coffee', $updated->product_name);

        $rows = $bo->get([
            'workspace_id' => $workspace,
            'business_id' => $business,
            'product_name' => 'Updated',
            'page' => 1,
            'limit' => 10,
        ]);
        $this->assertCount(1, $rows);
        $this->assertSame((string) $record->id, (string) $rows->first()->id);

        $importedIds = $bo->importObservations([[
            'event_type' => 'PURCHASE',
            'occurred_on' => now()->toDateString(),
            'product_name' => 'Imported Coffee',
            'quantity' => 1,
            'unit_cost' => 12,
        ]], $workspace, $business, $actor, 'CSV', 'f1.observations.csv_imported');
        try {
            $bo->validatePut($importedIds[0], ['product_name' => 'tampered'], $workspace, $business);
            $this->fail('Imported evidence must not be eligible for update.');
        } catch (\\App\\Domain\\Exceptions\\DomainRuleViolation $exception) {
            $this->assertSame('F1_IMPORTED_OBSERVATION_READ_ONLY', $exception->errorCode);
        }
        try {
            $bo->validateDelete($importedIds[0], $workspace, $business);
            $this->fail('Imported evidence must not be eligible for deletion.');
        } catch (\\App\\Domain\\Exceptions\\DomainRuleViolation $exception) {
            $this->assertSame('F1_IMPORTED_OBSERVATION_DELETE_BLOCKED', $exception->errorCode);
        }

        $this->assertTrue($bo->delete([
            'id' => (string) $record->id,
            'workspace_id' => $workspace,
            'business_id' => $business,
            'actor_user_id' => $actor,
        ]));
        $this->assertCount(0, $bo->get([
            'workspace_id' => $workspace,
            'business_id' => $business,
            'id' => (string) $record->id,
        ]));
    }

    private function enableF1(string $workspace): void
    {
        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'feature_key' => 'profit_leakage_detector', 'enabled' => true,
            'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ownerAndBusiness(string $email): array
    {
        $user = $this->postJson('/api/v1/auth/register', [
            'email' => $email, 'display_name' => 'F1 Owner', 'password' => 'a-very-long-secret-password',
        ])->assertCreated()->json('data.user.id');
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $email, 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $workspace = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'F1 Workspace', 'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');
        $business = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $business, 'workspace_id' => $workspace, 'business_code' => 'MAIN',
            'legal_name' => 'F1 Business', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);
        return [$token, $workspace, $business];
    }
}
