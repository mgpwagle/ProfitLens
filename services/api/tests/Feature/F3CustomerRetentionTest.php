<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class F3CustomerRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_retention_segments_drilldown_and_reversible_identity_merge_are_tenant_scoped(): void
    {
        Storage::fake('private');
        [$token, $workspace, $business, $user] = $this->ownerAndBusiness('f3-owner@example.com');
        $headers = ['X-Workspace-ID' => $workspace];

        $customerA = $this->createCustomer($token, $headers, $business, 'CUST-A', 'Alpha Retail');
        $customerB = $this->createCustomer($token, $headers, $business, 'CUST-B', 'Alpha Retail');
        $this->createSale($token, $headers, $business, $user, '2026-10-01', 100, $customerA);
        $this->createSale($token, $headers, $business, $user, '2026-10-20', 150, $customerA);
        $saleB = $this->createSale($token, $headers, $business, $user, '2026-10-15', 80, $customerB);
        $this->createSale($token, $headers, $business, $user, '2026-10-25', 40, null);

        DB::table('sales_returns')->insert([
            'id' => (string) Str::uuid(),
            'workspace_id' => $workspace,
            'business_id' => $business,
            'sales_transaction_id' => $saleB,
            'idempotency_key' => (string) Str::uuid(),
            'return_date' => '2026-10-28',
            'reference' => 'RET-1',
            'reason' => 'Test return',
            'status' => 'POSTED',
            'credit_subtotal' => 20,
            'credit_tax_total' => 0,
            'credit_total' => 20,
            'created_by_user_id' => $user,
            'created_at' => now(),
        ]);

        $dashboardPath = '/api/v1/workspace/businesses/'.$business.'/customer-retention';
        $dashboard = $this->withToken($token)->withHeaders($headers)
            ->getJson($dashboardPath.'?from=2026-10-01&to=2026-10-31')->assertOk();
        $this->assertSame(2, $dashboard->json('data.summary.active_customers'));
        $this->assertSame(1, $dashboard->json('data.summary.repeat_customers'));
        $this->assertSame(1, $dashboard->json('data.summary.anonymous_sales_excluded'));
        $customerBMetrics = array_values(array_filter(
            $dashboard->json('data.customers'),
            fn (array $customer): bool => $customer['customer_id'] === $customerB
        ))[0];
        $this->assertEquals(60.0, (float) $customerBMetrics['net_revenue_by_currency']['INR']);
        $this->assertSame(2, $dashboard->json('data.cohorts.0.cohort_size'));
        $this->assertSame(2, $dashboard->json('data.cohorts.0.periods.0.retained_customers'));

        $segment = $this->withToken($token)->withHeaders($headers)->postJson(
            '/api/v1/workspace/businesses/'.$business.'/customer-segments',
            ['segment_key' => 'REPEAT_BUYERS', 'name' => 'Repeat buyers', 'criteria' => ['min_orders' => 2]]
        )->assertCreated()->json('data.id');
        $dashboard = $this->withToken($token)->withHeaders($headers)
            ->getJson($dashboardPath.'?from=2026-10-01&to=2026-10-31')->assertOk();
        $this->assertSame(1, $dashboard->json('data.segments.0.member_count'));
        $this->assertDatabaseHas('f3_customer_segment_memberships', [
            'workspace_id' => $workspace, 'business_id' => $business, 'segment_id' => $segment,
            'customer_id' => $customerA, 'exited_at' => null,
        ]);

        $this->withToken($token)->withHeaders($headers)->postJson(
            '/api/v1/workspace/businesses/'.$business.'/customers/'.$customerA.'/activity',
            ['event_type' => 'FOLLOW_UP', 'occurred_at' => '2026-10-29 10:00:00', 'channel' => 'PHONE',
                'metadata' => ['note' => 'Customer called']]
        )->assertCreated();
        $this->withToken($token)->withHeaders($headers)
            ->getJson($dashboardPath.'/customers/'.$customerA.'?to=2026-10-31')
            ->assertOk()->assertJsonPath('data.metrics.lifetime_orders', 2)
            ->assertJsonPath('data.activity_events.0.event_type', 'FOLLOW_UP');

        $reviewId = $this->withToken($token)->withHeaders($headers)->postJson(
            '/api/v1/workspace/businesses/'.$business.'/customer-identity-reviews',
            ['customer_a_id' => $customerA, 'customer_b_id' => $customerB, 'review_note' => 'Owner confirmed duplicate.']
        )->assertCreated()->json('data.id');

        $this->withToken($token)->withHeaders($headers)->postJson(
            '/api/v1/workspace/businesses/'.$business.'/customer-identity-reviews/'.$reviewId.'/merge',
            ['target_customer_id' => $customerA, 'reason' => 'Confirmed same customer.']
        )->assertOk()->assertJsonPath('data.status', 'MERGED');
        $this->assertDatabaseHas('business_transactions', ['id' => $saleB, 'customer_id' => $customerA]);
        $this->assertDatabaseHas('customers', ['id' => $customerB, 'status' => 'MERGED', 'merged_into_customer_id' => $customerA]);

        $this->withToken($token)->withHeaders($headers)->postJson(
            '/api/v1/workspace/businesses/'.$business.'/customer-identity-reviews/'.$reviewId.'/reverse',
            ['reason' => 'Merge review was incorrect.']
        )->assertOk()->assertJsonPath('data.status', 'REVERSED');
        $this->assertDatabaseHas('business_transactions', ['id' => $saleB, 'customer_id' => $customerB]);
        $this->assertDatabaseHas('customers', ['id' => $customerB, 'status' => 'ACTIVE', 'merged_into_customer_id' => null]);

        [, $otherWorkspace] = $this->ownerAndBusiness('f3-other@example.com');
        $this->withToken($token)->withHeaders(['X-Workspace-ID' => $otherWorkspace])
            ->getJson($dashboardPath)->assertNotFound();
    }

    private function ownerAndBusiness(string $email): array
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => $email, 'display_name' => 'F3 Owner', 'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $email, 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $user = DB::table('users')->where('email', $email)->value('id');
        $workspace = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'F3 Workspace', 'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');
        $headers = ['X-Workspace-ID' => $workspace];
        $business = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses', [
            'business_code' => 'MAIN', 'legal_name' => 'F3 Main Store', 'timezone_name' => 'Asia/Kolkata',
        ])->assertCreated()->json('data.id');
        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'feature_key' => 'customer_retention_analysis', 'enabled' => true,
            'valid_from' => now()->subMinute(), 'valid_until' => null, 'source' => 'TEST',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return [$token, $workspace, $business, $user];
    }

    private function createCustomer(string $token, array $headers, string $business, string $code, string $name): string
    {
        return $this->withToken($token)->withHeaders($headers)->postJson(
            '/api/v1/workspace/businesses/'.$business.'/customers',
            ['code' => $code, 'display_name' => $name]
        )->assertCreated()->json('data.id');
    }

    private function createSale(string $token, array $headers, string $business, string $user, string $date, float $amount, ?string $customer): string
    {
        $file = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/files', [
            'file' => UploadedFile::fake()->createWithContent('sale-'.Str::uuid().'.csv', "date,total\n{$date},{$amount}\n"),
            'business_id' => $business,
        ])->assertCreated()->json('data.id');
        $document = $this->withToken($token)->withHeaders($headers)->postJson(
            '/api/v1/workspace/businesses/'.$business.'/documents/'.$file.'/intake'
        )->assertCreated()->json('data.id');
        $id = (string) Str::uuid();
        DB::table('business_transactions')->insert([
            'id' => $id, 'workspace_id' => $headers['X-Workspace-ID'], 'business_id' => $business,
            'customer_id' => $customer, 'source_document_id' => $document, 'transaction_type' => 'SALE',
            'counterparty_name' => 'Retail customer', 'invoice_number' => 'SALE-'.substr($id, 0, 8),
            'transaction_date' => $date, 'currency' => 'INR', 'subtotal' => $amount, 'discount_total' => 0,
            'tax_total' => 0, 'grand_total' => $amount, 'status' => 'POSTED',
            'created_by_user_id' => $user, 'created_at' => now(),
        ]);
        return $id;
    }
}
