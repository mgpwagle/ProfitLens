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
            'Test Customer', 'F6-S-001', '200.00', '2.0000', '100.0000', '200.00');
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
            ->assertJsonPath('data.net_sales', '100.00')
            ->assertJsonPath('data.gross_profit', '90.00')
            ->assertJsonPath('data.products.0.cogs', '10.00')
            ->assertJsonPath('data.products.0.gross_profit', '90.00')
            ->assertJsonPath('data.products.0.category_name', 'Beverages')
            ->assertJsonPath('data.products.0.contribution_share_percent', '100.00')
            ->assertJsonPath('data.categories.0.gross_profit', '90.00')
            ->assertJsonPath('data.trends.0.gross_profit', '90.00')
            ->assertJsonPath('data.products.0.sources.0.fulfilment_id', DB::table('sales_fulfilment_lines')
                ->join('sales_fulfilments', 'sales_fulfilments.id', '=', 'sales_fulfilment_lines.fulfilment_id')
                ->where('sales_fulfilment_lines.id', $fulfilmentLine)->value('sales_fulfilments.id'));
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
        string $quantity, string $rate, string $lineTotal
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
                'currency' => 'INR', 'subtotal' => $lineTotal, 'discount_total' => '0.00',
                'tax_total' => '0.00', 'grand_total' => $grandTotal,
                'line_items' => [[
                    'description' => 'F6 test product', 'quantity' => $quantity, 'unit' => 'EA',
                    'rate' => $rate, 'tax_amount' => '0.00', 'line_total' => $lineTotal,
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
