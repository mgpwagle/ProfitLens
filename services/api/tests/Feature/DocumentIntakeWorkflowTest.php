<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DocumentIntakeWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_document_requires_review_and_approval_is_idempotent(): void
    {
        Storage::fake('private');
        [$token, $workspace, $business] = $this->ownerAndBusiness('ingest-review@example.com');
        $fileId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->createWithContent('invoice.pdf', '%PDF-1.4 test'),
                'business_id' => $business,
            ])->assertCreated()->json('data.id');

        $documentId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$fileId}/intake")
            ->assertCreated()->assertJsonPath('data.automatic_posting', false)->json('data.id');

        $payload = [
            'document_type' => 'PURCHASE_INVOICE', 'supplier_name' => 'Acme',
            'invoice_number' => 'INV-100', 'invoice_date' => '2026-12-10',
            'currency' => 'INR', 'subtotal' => '100.00', 'discount_total' => '0.00',
            'tax_total' => '18.00', 'grand_total' => '118.00',
            'line_items' => [[
                'description' => 'Widget', 'quantity' => '2.0000', 'unit' => 'EA',
                'rate' => '50.0000', 'tax_amount' => '18.00', 'line_total' => '100.00',
            ]],
        ];
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->putJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/review", $payload)
            ->assertOk()->assertJsonPath('data.approval_allowed', true);

        $first = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/approve")
            ->assertCreated()->json('data.record_id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/approve")
            ->assertOk()->assertJsonPath('data.already_recorded', true)
            ->assertJsonPath('data.record_id', $first);
        $this->assertDatabaseCount('business_document_records', 1);
        $this->assertDatabaseHas('business_documents', ['id' => $documentId, 'status' => 'RECORDED']);
    }

    public function test_arithmetic_errors_prevent_document_approval(): void
    {
        Storage::fake('private');
        [$token, $workspace, $business] = $this->ownerAndBusiness('ingest-mismatch@example.com');
        $fileId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->createWithContent('invoice.csv', "item,qty,rate\nA,1,10\n"),
                'business_id' => $business,
            ])->assertCreated()->json('data.id');
        $documentId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$fileId}/intake")
            ->assertCreated()->json('data.id');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->putJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/review", [
                'document_type' => 'PURCHASE_INVOICE', 'supplier_name' => 'Acme',
                'invoice_number' => 'INV-101', 'invoice_date' => '2026-12-10',
                'currency' => 'INR', 'subtotal' => '10.00', 'discount_total' => '0.00',
                'tax_total' => '1.80', 'grand_total' => '11.80',
                'line_items' => [[
                    'description' => 'A', 'quantity' => '1', 'rate' => '10',
                    'tax_amount' => '1.80', 'line_total' => '9.00',
                ]],
            ])->assertOk()->assertJsonPath('data.approval_allowed', false);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/approve")
            ->assertUnprocessable();
        $this->assertDatabaseCount('business_document_records', 0);
    }

    /** @return array{string, string, string} */
    private function ownerAndBusiness(string $email): array
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => $email, 'display_name' => 'Document Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $email, 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $workspace = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'Document Workspace', 'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');
        $business = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $business, 'workspace_id' => $workspace, 'business_code' => 'MAIN',
            'legal_name' => 'Document Business', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);

        return [$token, $workspace, $business];
    }
}
