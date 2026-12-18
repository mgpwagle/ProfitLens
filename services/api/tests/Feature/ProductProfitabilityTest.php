<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductProfitabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_profitability_endpoint_requires_entitlement_and_returns_not_enough_data_state(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('profitability-owner@example.com');
        $url = "/api/v1/workspace/businesses/{$business}/product-profitability?from=2026-12-01&to=2026-12-12";

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($url)->assertForbidden()->assertJsonPath('error.code', 'FEATURE_LOCKED');

        $this->enableFeature($workspace);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($url)->assertOk()
            ->assertJsonPath('data.readiness', 'NOT_ENOUGH_DATA')
            ->assertJsonPath('data.products', [])
            ->assertJsonPath('data.categories', [])
            ->assertJsonPath('data.trends', [])
            ->assertJsonPath('data.period.from', '2026-12-01')
            ->assertJsonPath('data.period.to', '2026-12-12');
    }

    public function test_profitability_reconciles_receipt_fulfilment_late_return_categories_and_monthly_trend(): void
    {
        Storage::fake('private');
        [$token, $workspace, $business, $userId] = $this->ownerAndBusiness('profitability-math@example.com');

        $unitId = (string) Str::uuid();
        $productId = (string) Str::uuid();
        DB::table('units')->insert([
            'id' => $unitId, 'workspace_id' => $workspace, 'unit_code' => 'EA',
            'display_name' => 'Each', 'dimension_key' => 'COUNT',
            'created_by_user_id' => $userId, 'created_at' => now(),
        ]);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/products", [
                'sku' => 'F6-001', 'name' => 'Test Drink', 'base_unit_id' => $unitId,
            ])->assertCreated();

        $productId = (string) DB::table('products')->where('workspace_id', $workspace)
            ->where('business_id', $business)->where('sku', 'F6-001')->value('id');

        $purchase = $this->createApprovedInvoice($token, $workspace, $business, 'PURCHASE_INVOICE',
            'Test Supplier', 'F6-P-001', '100.00', '10.0000', '10.0000', '100.00');
        $purchaseLine = (string) DB::table('business_transaction_lines')->where('workspace_id', $workspace)
            ->where('transaction_id', $purchase)->value('id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/transactions/{$purchase}/goods-receipts", [
                'idempotency_key' => (string) Str::uuid(), 'received_date' => '2026-12-10',
                'lines' => [['transaction_line_id' => $purchaseLine, 'product_id' => $productId, 'quantity_received' => '10.0000']],
            ])->assertCreated();

        $sale = $this->createApprovedInvoice($token, $workspace, $business, 'SALES_INVOICE',
            'Test Customer', 'F6-S-001', '198.00', '2.0000', '100.0000', '200.00', '20.00', '18.00', '18.00');
        $saleLine = (string) DB::table('business_transaction_lines')->where('workspace_id', $workspace)
            ->where('transaction_id', $sale)->value('id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/transactions/{$sale}/fulfilments", [
                'idempotency_key' => (string) Str::uuid(), 'fulfilled_date' => '2026-12-10',
                'lines' => [['transaction_line_id' => $saleLine, 'product_id' => $productId, 'quantity_fulfilled' => '2.0000']],
            ])->assertCreated();
        $fulfilmentLine = (string) DB::table('sales_fulfilment_lines')->where('workspace_id', $workspace)
            ->where('source_transaction_line_id', $saleLine)->value('id');

        $this->enableFeature($workspace);
        $category = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/product-categories", ['name' => 'Beverages'])
            ->assertCreated()->json('data.id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/product-categories", ['name' => ' beverages '])
            ->assertUnprocessable();
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->putJson("/api/v1/workspace/businesses/{$business}/products/{$productId}/category", ['category_id' => $category])
            ->assertOk();

        // The return is posted after the selected fulfilment period. It must still adjust
        // the original fulfilment cohort rather than disappear from historical profitability.
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/transactions/{$sale}/returns", [
                'idempotency_key' => (string) Str::uuid(), 'return_date' => '2026-12-12',
                'lines' => [['fulfilment_line_id' => $fulfilmentLine, 'quantity_returned' => '1.0000']],
            ])->assertCreated();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/product-profitability?from=2026-12-01&to=2026-12-10")
            ->assertOk()
            ->assertJsonPath('data.readiness', 'AVAILABLE')
            ->assertJsonPath('data.net_sales', '90.00')
            ->assertJsonPath('data.gross_profit', '80.00')
            ->assertJsonPath('data.products.0.gross_sales', '200.00')
            ->assertJsonPath('data.products.0.discounts', '20.00')
            ->assertJsonPath('data.products.0.returned_sales', '90.00')
            ->assertJsonPath('data.products.0.net_sales', '90.00')
            ->assertJsonPath('data.products.0.cogs', '10.00')
            ->assertJsonPath('data.products.0.gross_profit', '80.00')
            ->assertJsonPath('data.products.0.category_name', 'Beverages')
            ->assertJsonPath('data.products.0.contribution_share_percent', '100.00')
            ->assertJsonPath('data.categories.0.gross_profit', '80.00')
            ->assertJsonPath('data.trends.0.gross_profit', '80.00')
            ->assertJsonPath('data.products.0.sources.0.fulfilment_id', DB::table('sales_fulfilment_lines')
                ->join('sales_fulfilments', 'sales_fulfilments.id', '=', 'sales_fulfilment_lines.fulfilment_id')
                ->where('sales_fulfilment_lines.id', $fulfilmentLine)->value('sales_fulfilments.id'));
    }

    public function test_profitability_reports_zero_and_negative_margin_using_cost_at_each_fulfilment_date(): void
    {
        Storage::fake('private');
        [$token, $workspace, $business, $userId] = $this->ownerAndBusiness('profitability-cost-change@example.com');
        $unitId = (string) Str::uuid();
        DB::table('units')->insert([
            'id' => $unitId, 'workspace_id' => $workspace, 'unit_code' => 'EA',
            'display_name' => 'Each', 'dimension_key' => 'COUNT',
            'created_by_user_id' => $userId, 'created_at' => now(),
        ]);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/products", [
                'sku' => 'F6-COST-CHANGE', 'name' => 'Cost Change Item', 'base_unit_id' => $unitId,
            ])->assertCreated();
        $productId = (string) DB::table('products')->where('workspace_id', $workspace)
            ->where('business_id', $business)->where('sku', 'F6-COST-CHANGE')->value('id');

        $purchaseOne = $this->createApprovedInvoice($token, $workspace, $business, 'PURCHASE_INVOICE',
            'Supplier', 'F6-COST-P-1', '100.00', '1.0000', '100.0000', '100.00');
        $purchaseLineOne = (string) DB::table('business_transaction_lines')->where('workspace_id', $workspace)
            ->where('transaction_id', $purchaseOne)->value('id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/transactions/{$purchaseOne}/goods-receipts", [
                'idempotency_key' => (string) Str::uuid(), 'received_date' => '2026-12-10',
                'lines' => [['transaction_line_id' => $purchaseLineOne, 'product_id' => $productId, 'quantity_received' => '1.0000']],
            ])->assertCreated();

        $saleOne = $this->createApprovedInvoice($token, $workspace, $business, 'SALES_INVOICE',
            'Customer', 'F6-COST-S-1', '100.00', '1.0000', '100.0000', '100.00');
        $saleLineOne = (string) DB::table('business_transaction_lines')->where('workspace_id', $workspace)
            ->where('transaction_id', $saleOne)->value('id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/transactions/{$saleOne}/fulfilments", [
                'idempotency_key' => (string) Str::uuid(), 'fulfilled_date' => '2026-12-10',
                'lines' => [['transaction_line_id' => $saleLineOne, 'product_id' => $productId, 'quantity_fulfilled' => '1.0000']],
            ])->assertCreated();

        $purchaseTwo = $this->createApprovedInvoice($token, $workspace, $business, 'PURCHASE_INVOICE',
            'Supplier', 'F6-COST-P-2', '200.00', '1.0000', '200.0000', '200.00');
        $purchaseLineTwo = (string) DB::table('business_transaction_lines')->where('workspace_id', $workspace)
            ->where('transaction_id', $purchaseTwo)->value('id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/transactions/{$purchaseTwo}/goods-receipts", [
                'idempotency_key' => (string) Str::uuid(), 'received_date' => '2026-12-11',
                'lines' => [['transaction_line_id' => $purchaseLineTwo, 'product_id' => $productId, 'quantity_received' => '1.0000']],
            ])->assertCreated();

        $saleTwo = $this->createApprovedInvoice($token, $workspace, $business, 'SALES_INVOICE',
            'Customer', 'F6-COST-S-2', '150.00', '1.0000', '150.0000', '150.00');
        $saleLineTwo = (string) DB::table('business_transaction_lines')->where('workspace_id', $workspace)
            ->where('transaction_id', $saleTwo)->value('id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/transactions/{$saleTwo}/fulfilments", [
                'idempotency_key' => (string) Str::uuid(), 'fulfilled_date' => '2026-12-12',
                'lines' => [['transaction_line_id' => $saleLineTwo, 'product_id' => $productId, 'quantity_fulfilled' => '1.0000']],
            ])->assertCreated();

        $this->enableFeature($workspace);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/product-profitability?from=2026-12-10&to=2026-12-10")
            ->assertOk()->assertJsonPath('data.gross_profit', '0.00')
            ->assertJsonPath('data.products.0.gross_margin_percent', '0.00');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/product-profitability?from=2026-12-12&to=2026-12-12")
            ->assertOk()->assertJsonPath('data.gross_profit', '-50.00')
            ->assertJsonPath('data.products.0.cogs', '200.00')
            ->assertJsonPath('data.products.0.gross_margin_percent', '-33.33');
    }

    public function test_profitability_endpoint_rejects_periods_longer_than_one_year(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('profitability-period@example.com');
        $this->enableFeature($workspace);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/product-profitability?from=2025-01-01&to=2026-12-31")
            ->assertUnprocessable();
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/product-profitability?from=2026-12-31")
            ->assertUnprocessable();
    }

    public function test_sales_return_partial_replay_over_return_and_cross_business_idempotency_are_enforced(): void
    {
        [$token, $workspace, $business, $userId, $sale, $fulfilmentLine, $productId] =
            $this->salesReturnFixture('sales-return-replay@example.com');

        $key = (string) Str::uuid();
        $payload = [
            'idempotency_key' => $key,
            'return_date' => '2026-12-12',
            'lines' => [['fulfilment_line_id' => $fulfilmentLine, 'quantity_returned' => '1.0000']],
        ];
        $first = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/transactions/{$sale}/returns", $payload)
            ->assertCreated()->assertJsonPath('data.idempotent_replay', false);
        $returnId = $first->json('data.id');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/transactions/{$sale}/returns", $payload)
            ->assertOk()->assertJsonPath('data.id', $returnId)
            ->assertJsonPath('data.idempotent_replay', true);
        $this->assertSame(1, DB::table('sales_return_lines')->where('workspace_id', $workspace)
            ->where('sales_return_id', $returnId)->count());

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/transactions/{$sale}/returns", [
                'idempotency_key' => (string) Str::uuid(),
                'return_date' => '2026-12-12',
                'lines' => [['fulfilment_line_id' => $fulfilmentLine, 'quantity_returned' => '1.0001']],
            ])->assertUnprocessable();

        $secondBusiness = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $secondBusiness, 'workspace_id' => $workspace, 'business_code' => 'SECOND',
            'legal_name' => 'Second Return Business', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);
        $otherSale = $this->createApprovedInvoice($token, $workspace, $secondBusiness, 'SALES_INVOICE',
            'Other Customer', 'RETURN-COLLISION-001', '100.00', '1.0000', '100.0000', '100.00');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$secondBusiness}/transactions/{$otherSale}/returns", $payload)
            ->assertUnprocessable();
    }

    public function test_sales_return_cannot_cross_workspace_boundary(): void
    {
        [$tokenA, $workspaceA, $businessA] = $this->ownerAndBusiness('sales-return-tenant-a@example.com');
        [$tokenB, $workspaceB] = $this->ownerAndBusiness('sales-return-tenant-b@example.com');

        $this->withToken($tokenB)->withHeader('X-Workspace-ID', $workspaceB)
            ->getJson("/api/v1/workspace/businesses/{$businessA}/transactions/".Str::uuid()."/returns")
            ->assertNotFound();
    }

    public function test_sales_return_cannot_be_reversed_after_credit_note_is_applied(): void
    {
        [$token, $workspace, $business, $userId, $sale, $fulfilmentLine] =
            $this->salesReturnFixture('sales-return-credit@example.com');
        $posted = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/transactions/{$sale}/returns", [
                'idempotency_key' => (string) Str::uuid(), 'return_date' => '2026-12-12',
                'lines' => [['fulfilment_line_id' => $fulfilmentLine, 'quantity_returned' => '1.0000']],
            ])->assertCreated();
        $returnId = $posted->json('data.id');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/returns/{$returnId}/apply-credit", [
                'amount' => '10.00', 'idempotency_key' => (string) Str::uuid(),
            ])->assertOk();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/returns/{$returnId}/reverse", [
                'reason' => 'Attempt reversal after credit application',
            ])->assertStatus(409);
    }

    public function test_sales_return_cannot_be_reversed_after_returned_stock_is_consumed(): void
    {
        [$token, $workspace, $business, $userId, $sale, $fulfilmentLine, $productId] =
            $this->salesReturnFixture('sales-return-stock@example.com');
        $posted = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/transactions/{$sale}/returns", [
                'idempotency_key' => (string) Str::uuid(), 'return_date' => '2026-12-12',
                'lines' => [['fulfilment_line_id' => $fulfilmentLine, 'quantity_returned' => '1.0000']],
            ])->assertCreated();
        $returnId = $posted->json('data.id');

        $laterSale = $this->createApprovedInvoice($token, $workspace, $business, 'SALES_INVOICE',
            'Later Customer', 'RETURN-STOCK-CONSUME-001', '900.00', '9.0000', '100.0000', '900.00');
        $laterLine = (string) DB::table('business_transaction_lines')->where('workspace_id', $workspace)
            ->where('transaction_id', $laterSale)->value('id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/transactions/{$laterSale}/fulfilments", [
                'idempotency_key' => (string) Str::uuid(), 'fulfilled_date' => '2026-12-13',
                'lines' => [['transaction_line_id' => $laterLine, 'product_id' => $productId, 'quantity_fulfilled' => '9.0000']],
            ])->assertCreated();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/returns/{$returnId}/reverse", [
                'reason' => 'Attempt reversal after stock consumption',
            ])->assertUnprocessable();
    }

    /** @return array{string,string,string,string,string,string,string} */
    private function salesReturnFixture(string $email): array
    {
        Storage::fake('private');
        [$token, $workspace, $business, $userId] = $this->ownerAndBusiness($email);
        $unitId = (string) Str::uuid();
        DB::table('units')->insert([
            'id' => $unitId, 'workspace_id' => $workspace, 'unit_code' => 'EA',
            'display_name' => 'Each', 'dimension_key' => 'COUNT',
            'created_by_user_id' => $userId, 'created_at' => now(),
        ]);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/products", [
                'sku' => 'RETURN-ITEM', 'name' => 'Return Test Item', 'base_unit_id' => $unitId,
            ])->assertCreated();
        $productId = (string) DB::table('products')->where('workspace_id', $workspace)
            ->where('business_id', $business)->where('sku', 'RETURN-ITEM')->value('id');

        $purchase = $this->createApprovedInvoice($token, $workspace, $business, 'PURCHASE_INVOICE',
            'Return Supplier', 'RETURN-P-001', '100.00', '10.0000', '10.0000', '100.00');
        $purchaseLine = (string) DB::table('business_transaction_lines')->where('workspace_id', $workspace)
            ->where('transaction_id', $purchase)->value('id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/transactions/{$purchase}/goods-receipts", [
                'idempotency_key' => (string) Str::uuid(), 'received_date' => '2026-12-10',
                'lines' => [['transaction_line_id' => $purchaseLine, 'product_id' => $productId, 'quantity_received' => '10.0000']],
            ])->assertCreated();

        $sale = $this->createApprovedInvoice($token, $workspace, $business, 'SALES_INVOICE',
            'Return Customer', 'RETURN-S-001', '200.00', '2.0000', '100.0000', '200.00');
        $saleLine = (string) DB::table('business_transaction_lines')->where('workspace_id', $workspace)
            ->where('transaction_id', $sale)->value('id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/transactions/{$sale}/fulfilments", [
                'idempotency_key' => (string) Str::uuid(), 'fulfilled_date' => '2026-12-11',
                'lines' => [['transaction_line_id' => $saleLine, 'product_id' => $productId, 'quantity_fulfilled' => '2.0000']],
            ])->assertCreated();
        $fulfilmentLine = (string) DB::table('sales_fulfilment_lines')->where('workspace_id', $workspace)
            ->where('source_transaction_line_id', $saleLine)->value('id');

        return [$token, $workspace, $business, (string) $userId, $sale, $fulfilmentLine, $productId];
    }

    private function enableFeature(string $workspace): void
    {
        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'feature_key' => 'product_profitability_analysis', 'enabled' => true,
            'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function createApprovedInvoice(
        string $token, string $workspace, string $business, string $documentType,
        string $counterparty, string $invoiceNumber, string $grandTotal,
        string $quantity, string $rate, string $lineTotal,
        string $discountTotal = '0.00', string $taxTotal = '0.00', string $lineTax = '0.00'
    ): string {
        $fileId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->createWithContent($invoiceNumber.'.pdf', '%PDF-1.4 test '.$invoiceNumber),
                'business_id' => $business,
            ])->assertCreated()->json('data.id');
        $documentId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$fileId}/intake")
            ->assertCreated()->json('data.id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->putJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/review", [
                'document_type' => $documentType, 'supplier_name' => $counterparty,
                'invoice_number' => $invoiceNumber, 'invoice_date' => '2026-12-10',
                'currency' => 'INR', 'subtotal' => $lineTotal, 'discount_total' => $discountTotal,
                'tax_total' => $taxTotal, 'grand_total' => $grandTotal,
                'line_items' => [[
                    'description' => 'F6 test product', 'quantity' => $quantity, 'unit' => 'EA',
                    'rate' => $rate, 'tax_amount' => $lineTax, 'line_total' => $lineTotal,
                ]],
            ])->assertOk()->assertJsonPath('data.approval_allowed', true);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/approve")
            ->assertCreated();
        return (string) DB::table('business_transactions')->where('workspace_id', $workspace)
            ->where('business_id', $business)->where('source_document_id', $documentId)->value('id');
    }

    /** @return array{string, string, string, string} */
    private function ownerAndBusiness(string $email): array
    {
        $userId = $this->postJson('/api/v1/auth/register', [
            'email' => $email, 'display_name' => 'Profitability Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated()->json('data.user.id');
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $email, 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $workspace = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'Profitability Workspace', 'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');
        $business = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $business, 'workspace_id' => $workspace, 'business_code' => 'MAIN',
            'legal_name' => 'Profitability Business', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);
        return [$token, $workspace, $business, (string) $userId];
    }
}
