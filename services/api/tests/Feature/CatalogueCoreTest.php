<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        return [$token, $workspaceId];
    }
}
