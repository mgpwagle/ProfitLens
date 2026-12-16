<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CatalogueCoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_units_products_and_manual_aliases(): void
    {
        [$token, $workspaceId] = $this->createWorkspace('catalogue-owner@example.com');
        $headers = ['X-Workspace-ID' => $workspaceId];

        $unit = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/units', [
            'unit_code' => 'ea',
            'display_name' => 'Each',
            'dimension_key' => 'COUNT',
        ])->assertCreated()
            ->assertJsonPath('data.unit_code', 'EA')
            ->assertJsonPath('data.dimension_key', 'COUNT');
        $unitId = $unit->json('data.id');

        $business = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses', [
            'business_code' => 'MAIN',
            'legal_name' => 'Main Store',
            'timezone_name' => 'Asia/Kolkata',
        ])->assertCreated();
        $businessId = $business->json('data.id');

        $product = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products', [
            'sku' => 'milk-1l',
            'name' => 'Milk 1 Litre',
            'base_unit_id' => $unitId,
        ])->assertCreated()
            ->assertJsonPath('data.sku', 'MILK-1L')
            ->assertJsonPath('data.status', 'ACTIVE');
        $productId = $product->json('data.id');

        $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products/'.$productId.'/aliases', [
            'alias' => 'Milk 1 Litre Pack',
        ])->assertCreated()
            ->assertJsonPath('data.normalized_alias', 'milk 1 litre pack');

        $this->withToken($token)->withHeaders($headers)->getJson('/api/v1/workspace/units')
            ->assertOk()->assertJsonPath('data.0.id', $unitId);
        $this->withToken($token)->withHeaders($headers)->getJson('/api/v1/workspace/businesses/'.$businessId.'/products')
            ->assertOk()->assertJsonPath('data.0.id', $productId);

        $this->assertDatabaseHas('audit_events', ['workspace_id' => $workspaceId, 'event_type' => 'UNIT_CREATED']);
        $this->assertDatabaseHas('audit_events', ['workspace_id' => $workspaceId, 'event_type' => 'PRODUCT_CREATED']);
        $this->assertDatabaseHas('audit_events', ['workspace_id' => $workspaceId, 'event_type' => 'PRODUCT_ALIAS_CREATED']);
    }

    public function test_catalogue_rejects_duplicate_codes_aliases_and_cross_workspace_units(): void
    {
        [$tokenA, $workspaceA] = $this->createWorkspace('catalogue-a@example.com');
        [$tokenB, $workspaceB] = $this->createWorkspace('catalogue-b@example.com');
        $headersA = ['X-Workspace-ID' => $workspaceA];
        $headersB = ['X-Workspace-ID' => $workspaceB];

        $unitA = $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/units', [
            'unit_code' => 'EA', 'display_name' => 'Each', 'dimension_key' => 'COUNT',
        ])->assertCreated()->json('data.id');
        $unitB = $this->withToken($tokenB)->withHeaders($headersB)->postJson('/api/v1/workspace/units', [
            'unit_code' => 'EA', 'display_name' => 'Each', 'dimension_key' => 'COUNT',
        ])->assertCreated()->json('data.id');

        $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/units', [
            'unit_code' => 'ea', 'display_name' => 'Each duplicate', 'dimension_key' => 'COUNT',
        ])->assertUnprocessable();

        $businessId = $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses', [
            'business_code' => 'MAIN', 'legal_name' => 'Main Store', 'timezone_name' => 'Asia/Kolkata',
        ])->assertCreated()->json('data.id');

        $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products', [
            'sku' => 'SKU-1', 'name' => 'Product One', 'base_unit_id' => $unitB,
        ])->assertUnprocessable();

        $productId = $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products', [
            'sku' => 'SKU-1', 'name' => 'Product One', 'base_unit_id' => $unitA,
        ])->assertCreated()->json('data.id');

        $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products', [
            'sku' => 'sku-1', 'name' => 'Product Duplicate', 'base_unit_id' => $unitA,
        ])->assertUnprocessable();

        $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products/'.$productId.'/aliases', [
            'alias' => 'Milk Pack',
        ])->assertCreated();
        $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products/'.$productId.'/aliases', [
            'alias' => '  MILK   PACK ',
        ])->assertUnprocessable();
        $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products/'.$productId.'/aliases', [
            'alias' => '   ',
        ])->assertUnprocessable();

        $this->withToken($tokenB)->withHeaders($headersB)->getJson('/api/v1/workspace/businesses/'.$businessId.'/products')
            ->assertNotFound();

        $this->assertSame(1, DB::table('products')->where('workspace_id', $workspaceA)->count());
    }

    public function test_supplier_and_customer_masters_are_business_scoped_and_minimize_contact_data(): void
    {
        [$tokenA, $workspaceA] = $this->createWorkspace('party-a@example.com');
        [$tokenB, $workspaceB] = $this->createWorkspace('party-b@example.com');
        $headersA = ['X-Workspace-ID' => $workspaceA];
        $headersB = ['X-Workspace-ID' => $workspaceB];

        $businessId = $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses', [
            'business_code' => 'MAIN', 'legal_name' => 'Main Store', 'timezone_name' => 'Asia/Kolkata',
        ])->assertCreated()->json('data.id');

        $supplier = $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses/'.$businessId.'/suppliers', [
            'code' => 'SUP-001', 'display_name' => 'Local Wholesale Co',
        ])->assertCreated()->assertJsonPath('data.code', 'SUP-001');
        $customer = $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses/'.$businessId.'/customers', [
            'code' => 'CUST-001', 'display_name' => 'Walk-in Customer',
        ])->assertCreated()->assertJsonPath('data.code', 'CUST-001');

        $this->withToken($tokenA)->withHeaders($headersA)->getJson('/api/v1/workspace/businesses/'.$businessId.'/suppliers')
            ->assertOk()->assertJsonPath('data.0.id', $supplier->json('data.id'));
        $this->withToken($tokenA)->withHeaders($headersA)->getJson('/api/v1/workspace/businesses/'.$businessId.'/customers')
            ->assertOk()->assertJsonPath('data.0.id', $customer->json('data.id'));

        $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses/'.$businessId.'/suppliers', [
            'code' => 'sup-001', 'display_name' => 'Duplicate Supplier',
        ])->assertUnprocessable();
        $this->withToken($tokenB)->withHeaders($headersB)->getJson('/api/v1/workspace/businesses/'.$businessId.'/suppliers')
            ->assertNotFound();

        $this->assertDatabaseHas('audit_events', ['workspace_id' => $workspaceA, 'event_type' => 'SUPPLIER_CREATED']);
        $this->assertDatabaseHas('audit_events', ['workspace_id' => $workspaceA, 'event_type' => 'CUSTOMER_CREATED']);
        $this->assertArrayNotHasKey('email', $supplier->json('data'));
        $this->assertArrayNotHasKey('phone', $customer->json('data'));
    }

    public function test_product_unit_conversions_require_confirmation_and_support_audited_replacement(): void
    {
        [$token, $workspaceId] = $this->createWorkspace('conversion-owner@example.com');
        $headers = ['X-Workspace-ID' => $workspaceId];

        $eachId = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/units', [
            'unit_code' => 'EA', 'display_name' => 'Each', 'dimension_key' => 'COUNT',
        ])->assertCreated()->json('data.id');
        $caseId = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/units', [
            'unit_code' => 'CASE', 'display_name' => 'Case', 'dimension_key' => 'COUNT',
        ])->assertCreated()->json('data.id');
        $kgId = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/units', [
            'unit_code' => 'KG', 'display_name' => 'Kilogram', 'dimension_key' => 'MASS',
        ])->assertCreated()->json('data.id');

        $businessId = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses', [
            'business_code' => 'MAIN', 'legal_name' => 'Main Store', 'timezone_name' => 'Asia/Kolkata',
        ])->assertCreated()->json('data.id');
        $productId = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products', [
            'sku' => 'CASE-GOODS', 'name' => 'Canned Goods', 'base_unit_id' => $eachId,
        ])->assertCreated()->json('data.id');

        $conversion = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products/'.$productId.'/unit-conversions', [
            'from_unit_id' => $caseId,
            'to_unit_id' => $eachId,
            'conversion_factor' => '12.00000000',
        ])->assertCreated()->assertJsonPath('data.status', 'CONFIRMED');
        $conversionId = $conversion->json('data.id');

        $this->withToken($token)->withHeaders($headers)->getJson('/api/v1/workspace/businesses/'.$businessId.'/products/'.$productId.'/unit-conversions')
            ->assertOk()->assertJsonPath('data.0.from_unit_code', 'CASE')
            ->assertJsonPath('data.0.to_unit_code', 'EA');

        $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products/'.$productId.'/unit-conversions', [
            'from_unit_id' => $caseId, 'to_unit_id' => $eachId, 'conversion_factor' => '10',
        ])->assertUnprocessable();

        $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products/'.$productId.'/unit-conversions', [
            'from_unit_id' => $kgId, 'to_unit_id' => $eachId, 'conversion_factor' => '1',
        ])->assertUnprocessable();

        $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products/'.$productId.'/unit-conversions/'.$conversionId.'/revoke')
            ->assertOk()->assertJsonPath('data.status', 'REVOKED');

        $replacement = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products/'.$productId.'/unit-conversions', [
            'from_unit_id' => $caseId, 'to_unit_id' => $eachId, 'conversion_factor' => '10.5',
        ])->assertCreated();
        $this->assertNotSame($conversionId, $replacement->json('data.id'));
        $this->assertDatabaseHas('product_unit_conversions', ['id' => $conversionId, 'status' => 'REVOKED']);
        $this->assertDatabaseHas('product_unit_conversions', ['id' => $replacement->json('data.id'), 'status' => 'CONFIRMED']);
        $this->assertDatabaseHas('audit_events', ['workspace_id' => $workspaceId, 'event_type' => 'PRODUCT_UNIT_CONVERSION_CONFIRMED']);
        $this->assertDatabaseHas('audit_events', ['workspace_id' => $workspaceId, 'event_type' => 'PRODUCT_UNIT_CONVERSION_REVOKED']);
    }

    public function test_supplier_price_history_normalizes_confirmed_units_and_separates_tax_basis(): void
    {
        [$tokenA, $workspaceA] = $this->createWorkspace('price-a@example.com');
        [$tokenB, $workspaceB] = $this->createWorkspace('price-b@example.com');
        $headersA = ['X-Workspace-ID' => $workspaceA];
        $headersB = ['X-Workspace-ID' => $workspaceB];

        $eachId = $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/units', [
            'unit_code' => 'EA', 'display_name' => 'Each', 'dimension_key' => 'COUNT',
        ])->assertCreated()->json('data.id');
        $caseId = $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/units', [
            'unit_code' => 'CASE', 'display_name' => 'Case', 'dimension_key' => 'COUNT',
        ])->assertCreated()->json('data.id');
        $businessId = $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses', [
            'business_code' => 'MAIN', 'legal_name' => 'Main Store', 'timezone_name' => 'Asia/Kolkata',
        ])->assertCreated()->json('data.id');
        $productId = $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products', [
            'sku' => 'PRICE-1', 'name' => 'Packaged Goods', 'base_unit_id' => $eachId,
        ])->assertCreated()->json('data.id');
        $supplierA = $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses/'.$businessId.'/suppliers', [
            'code' => 'SUP-A', 'display_name' => 'Supplier A',
        ])->assertCreated()->json('data.id');
        $supplierB = $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses/'.$businessId.'/suppliers', [
            'code' => 'SUP-B', 'display_name' => 'Supplier B',
        ])->assertCreated()->json('data.id');

        $this->withToken($tokenA)->withHeaders($headersA)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products/'.$productId.'/unit-conversions', [
            'from_unit_id' => $caseId, 'to_unit_id' => $eachId, 'conversion_factor' => '12',
        ])->assertCreated();

        $basePath = '/api/v1/workspace/businesses/'.$businessId.'/products/'.$productId.'/supplier-prices';
        $firstObservation = $this->withToken($tokenA)->withHeaders($headersA)->postJson($basePath, [
            'supplier_id' => $supplierA, 'unit_id' => $caseId, 'quoted_price' => '120.0000',
            'currency' => 'INR', 'tax_inclusive' => true, 'observed_at' => '2026-12-08 10:00:00',
        ])->assertCreated();
        $duplicateObservation = $this->withToken($tokenA)->withHeaders($headersA)->postJson($basePath, [
            'supplier_id' => $supplierA, 'unit_id' => $caseId, 'quoted_price' => '120',
            'currency' => 'INR', 'tax_inclusive' => true, 'observed_at' => '2026-12-08 10:00:00',
        ])->assertOk();
        $this->assertSame($firstObservation->json('data.id'), $duplicateObservation->json('data.id'));
        $this->withToken($tokenA)->withHeaders($headersA)->postJson($basePath, [
            'supplier_id' => $supplierB, 'unit_id' => $eachId, 'quoted_price' => '11.0000', 'quantity' => '5', 'discount_per_unit' => '1.0000',
            'currency' => 'INR', 'tax_inclusive' => true, 'observed_at' => '2026-12-08 11:00:00',
        ])->assertCreated();
        $this->withToken($tokenA)->withHeaders($headersA)->postJson($basePath, [
            'supplier_id' => $supplierA, 'unit_id' => $eachId, 'quoted_price' => '9.5000',
            'currency' => 'INR', 'tax_inclusive' => false, 'observed_at' => '2026-12-08 12:00:00',
        ])->assertCreated();
        $this->withToken($tokenA)->withHeaders($headersA)->postJson($basePath, [
            'supplier_id' => $supplierA, 'unit_id' => $caseId, 'quoted_price' => '132.0000',
            'currency' => 'INR', 'tax_inclusive' => true, 'observed_at' => '2026-12-08 13:00:00',
        ])->assertCreated();

        $history = $this->withToken($tokenA)->withHeaders($headersA)->getJson($basePath)
            ->assertOk()
            ->assertJsonPath('data.summary.observation_count', 4)
            ->assertJsonPath('data.summary.normalized_count', 4)
            ->assertJsonPath('data.summary.latest_comparable_supplier_count', 3)
            ->assertJsonPath('data.summary.fx_conversion_applied', false);
        $prices = $history->json('data.prices');
        $this->assertSame('NORMALIZED', $prices[0]['normalization_state']);
        $this->assertEqualsWithDelta(10.0, (float) $prices[3]['normalized_unit_price'], 0.0001);
        $lowest = collect($history->json('data.summary.lowest_by_tax_basis'))->keyBy('tax_basis');
        $this->assertEqualsWithDelta(10.0, (float) $lowest['TAX_INCLUSIVE']['normalized_unit_price'], 0.0001);
        $this->assertEqualsWithDelta(10.0, (float) $prices[2]['normalized_unit_price'], 0.0001);
        $this->assertEqualsWithDelta(5.0, (float) $prices[2]['quantity'], 0.0001);
        $this->assertEqualsWithDelta(1.0, (float) $prices[2]['discount_per_unit'], 0.0001);
        $trend = collect($history->json('data.summary.supplier_trends'))->firstWhere('supplier_id', $supplierA);
        $this->assertEqualsWithDelta(10.0, (float) $trend['change_percent'], 0.01);
        $this->assertEqualsWithDelta(9.5, (float) $lowest['TAX_EXCLUSIVE']['normalized_unit_price'], 0.0001);

        $this->withToken($tokenA)->withHeaders($headersA)->postJson($basePath, [
            'supplier_id' => $supplierA, 'unit_id' => $eachId, 'quoted_price' => '5.00',
            'currency' => 'USD', 'tax_inclusive' => false, 'observed_at' => '2026-12-08 12:00:00',
        ])->assertUnprocessable();
        $this->withToken($tokenA)->withHeaders($headersA)->postJson($basePath, [
            'supplier_id' => $supplierA, 'unit_id' => $eachId, 'quoted_price' => '10.00',
            'quantity' => '2', 'discount_per_unit' => '10.00',
            'currency' => 'INR', 'tax_inclusive' => false, 'observed_at' => '2026-12-08 12:00:00',
        ])->assertUnprocessable();

        $this->withToken($tokenB)->withHeaders($headersB)->getJson($basePath)->assertNotFound();
        $this->assertSame(4, DB::table('supplier_product_prices')->where('workspace_id', $workspaceA)->count());
        $this->assertDatabaseHas('audit_events', ['workspace_id' => $workspaceA, 'event_type' => 'SUPPLIER_PRICE_OBSERVED']);
    }

    public function test_supplier_price_observation_keeps_business_scoped_csv_row_provenance(): void
    {
        [$token, $workspaceId] = $this->createWorkspace('price-source@example.com');
        $headers = ['X-Workspace-ID' => $workspaceId];
        $userId = (string) DB::table('workspace_memberships')->where('workspace_id', $workspaceId)->value('user_id');
        $businessId = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses', [
            'business_code' => 'MAIN', 'legal_name' => 'Main Store', 'timezone_name' => 'Asia/Kolkata',
        ])->assertCreated()->json('data.id');
        $unitId = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/units', [
            'unit_code' => 'EA', 'display_name' => 'Each', 'dimension_key' => 'COUNT',
        ])->assertCreated()->json('data.id');
        $productId = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products', [
            'sku' => 'SOURCE-1', 'name' => 'Sourced Product', 'base_unit_id' => $unitId,
        ])->assertCreated()->json('data.id');
        $supplierId = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses/'.$businessId.'/suppliers', [
            'code' => 'SUP-1', 'display_name' => 'Source Supplier',
        ])->assertCreated()->json('data.id');

        $sourceFileId = (string) \Illuminate\Support\Str::uuid();
        DB::table('workspace_files')->insert([
            'id' => $sourceFileId,
            'workspace_id' => $workspaceId,
            'business_id' => $businessId,
            'created_by_user_id' => $userId,
            'original_name' => 'supplier-invoice.csv',
            'storage_disk' => 'private',
            'storage_path' => 'test/'.$sourceFileId.'.csv',
            'mime_type' => 'text/csv',
            'file_size_bytes' => 128,
            'sha256' => hash('sha256', 'supplier-invoice-csv'),
            'status' => 'AVAILABLE',
            'created_at' => now(),
        ]);

        $pricePath = '/api/v1/workspace/businesses/'.$businessId.'/products/'.$productId.'/supplier-prices';
        $this->withToken($token)->withHeaders($headers)->postJson($pricePath, [
            'supplier_id' => $supplierId, 'unit_id' => $unitId, 'quoted_price' => '25.50',
            'currency' => 'INR', 'tax_inclusive' => true, 'observed_at' => '2026-12-08 10:00:00',
            'source_file_id' => $sourceFileId, 'source_row_number' => 7,
        ])->assertCreated();

        $history = $this->withToken($token)->withHeaders($headers)->getJson($pricePath)->assertOk();
        $this->assertSame($sourceFileId, $history->json('data.prices.0.source_file_id'));
        $this->assertSame(7, $history->json('data.prices.0.source_row_number'));
        $this->assertSame('supplier-invoice.csv', $history->json('data.prices.0.source_file_name'));
        $this->withToken($token)->withHeaders($headers)->deleteJson('/api/v1/workspace/files/'.$sourceFileId)
            ->assertStatus(409);
        $this->assertDatabaseHas('workspace_files', ['id' => $sourceFileId, 'status' => 'AVAILABLE', 'deleted_at' => null]);

        $this->withToken($token)->withHeaders($headers)->postJson($pricePath, [
            'supplier_id' => $supplierId, 'unit_id' => $unitId, 'quoted_price' => '26.00',
            'currency' => 'INR', 'tax_inclusive' => true, 'observed_at' => '2026-12-08 11:00:00',
            'source_file_id' => $sourceFileId,
        ])->assertUnprocessable();

        $otherBusinessId = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses', [
            'business_code' => 'OTHER', 'legal_name' => 'Other Store', 'timezone_name' => 'Asia/Kolkata',
        ])->assertCreated()->json('data.id');
        $otherFileId = (string) \Illuminate\Support\Str::uuid();
        DB::table('workspace_files')->insert([
            'id' => $otherFileId,
            'workspace_id' => $workspaceId,
            'business_id' => $otherBusinessId,
            'created_by_user_id' => $userId,
            'original_name' => 'other-business.csv',
            'storage_disk' => 'private',
            'storage_path' => 'test/'.$otherFileId.'.csv',
            'mime_type' => 'text/csv',
            'file_size_bytes' => 128,
            'sha256' => hash('sha256', 'other-business-csv'),
            'status' => 'AVAILABLE',
            'created_at' => now(),
        ]);
        $this->withToken($token)->withHeaders($headers)->postJson($pricePath, [
            'supplier_id' => $supplierId, 'unit_id' => $unitId, 'quoted_price' => '27.00',
            'currency' => 'INR', 'tax_inclusive' => true, 'observed_at' => '2026-12-08 12:00:00',
            'source_file_id' => $otherFileId, 'source_row_number' => 9,
        ])->assertNotFound();
    }

    public function test_f2_dashboard_normalizes_pack_size_and_supports_tenant_scoped_review_actions(): void
    {
        [$token, $workspaceId] = $this->createWorkspace('f2-dashboard@example.com');
        $headers = ['X-Workspace-ID' => $workspaceId];
        $businessId = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses', [
            'business_code' => 'MAIN', 'legal_name' => 'Main Store', 'timezone_name' => 'Asia/Kolkata',
        ])->assertCreated()->json('data.id');
        $unitId = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/units', [
            'unit_code' => 'EA', 'display_name' => 'Each', 'dimension_key' => 'COUNT',
        ])->assertCreated()->json('data.id');
        $productId = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses/'.$businessId.'/products', [
            'sku' => 'F2-1', 'name' => 'Pack Product', 'base_unit_id' => $unitId,
        ])->assertCreated()->json('data.id');
        $supplierId = $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses/'.$businessId.'/suppliers', [
            'code' => 'SUP-1', 'display_name' => 'Supplier One',
        ])->assertCreated()->json('data.id');

        $pricePath = '/api/v1/workspace/businesses/'.$businessId.'/products/'.$productId.'/supplier-prices';
        $this->withToken($token)->withHeaders($headers)->postJson($pricePath, [
            'supplier_id' => $supplierId, 'unit_id' => $unitId, 'quoted_price' => '24',
            'pack_size' => '2', 'discount_per_unit' => '4', 'currency' => 'INR',
            'tax_inclusive' => true, 'observed_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ])->assertCreated();

        $dashboardPath = '/api/v1/workspace/businesses/'.$businessId.'/supplier-price-intelligence';
        $dashboard = $this->withToken($token)->withHeaders($headers)->getJson($dashboardPath)->assertOk();
        $this->assertEqualsWithDelta(10.0, (float) $dashboard->json('data.observations.0.normalized_unit_price'), 0.0001);
        $this->assertSame('TAX_INCLUSIVE', $dashboard->json('data.observations.0.tax_basis'));

        $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses/'.$businessId.'/supplier-price-reviews/actions', [
            'review_key' => 'PRICE_INCREASE:'.$productId.':'.$supplierId.':TAX_INCLUSIVE',
            'product_id' => $productId, 'supplier_id' => $supplierId, 'action' => 'ACKNOWLEDGE',
            'notes' => 'Reviewed against invoice.',
        ])->assertOk()->assertJsonPath('data.status', 'ACKNOWLEDGED');

        $this->assertDatabaseHas('supplier_price_reviews', [
            'workspace_id' => $workspaceId, 'business_id' => $businessId,
            'action' => 'ACKNOWLEDGE', 'status' => 'ACKNOWLEDGED',
        ]);

        [$otherToken, $otherWorkspaceId] = $this->createWorkspace('f2-other-workspace@example.com');
        $this->withToken($otherToken)->withHeaders(['X-Workspace-ID' => $otherWorkspaceId])
            ->getJson($dashboardPath)->assertNotFound();

        DB::table('workspace_feature_entitlements')->where('workspace_id', $workspaceId)
            ->where('feature_key', 'supplier_price_intelligence')->update(['enabled' => false]);
        $this->withToken($token)->withHeaders($headers)->getJson($dashboardPath)->assertForbidden();
    }

    private function createWorkspace(string $email): array
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => $email,
            'display_name' => 'Catalogue Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $workspaceId = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'Catalogue Workspace',
            'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');

        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspaceId,
            'feature_key' => 'supplier_price_intelligence', 'enabled' => true,
            'valid_from' => now()->subMinute(), 'valid_until' => null, 'source' => 'TEST',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$token, $workspaceId];
    }
}
