<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
            'document_type' => 'PURCHASE_INVOICE', 'supplier_name' => 'Acme Supplies',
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
        $this->assertDatabaseHas('business_transactions', [
            'source_document_id' => $documentId, 'transaction_type' => 'PURCHASE',
            'counterparty_name' => 'Acme Supplies',
        ]);
        self::assertEquals(118.0, (float) DB::table('business_transactions')
            ->where('source_document_id', $documentId)->value('grand_total'));
        $this->assertDatabaseHas('business_transaction_lines', [
            'description' => 'Widget', 'quantity' => '2.0000', 'line_total' => '100.00',
        ]);
        $transactionsResponse = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/transactions?type=PURCHASE")
            ->assertOk()->assertJsonPath('data.0.transaction_type', 'PURCHASE')
            ->assertJsonPath('data.0.lines.0.description', 'Widget');
        self::assertEquals(118.0, (float) $transactionsResponse->json('data.0.grand_total'));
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

    public function test_document_review_accepts_half_up_rounded_decimal_line_totals(): void
    {
        Storage::fake('private');
        [$token, $workspace, $business] = $this->ownerAndBusiness('ingest-decimal-rounding@example.com');
        $fileId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->createWithContent('rounding.csv', "item,qty,rate\\nA,3,0.335\\n"),
                'business_id' => $business,
            ])->assertCreated()->json('data.id');
        $documentId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$fileId}/intake")
            ->assertCreated()->json('data.id');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->putJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/review", [
                'document_type' => 'PURCHASE_INVOICE', 'supplier_name' => 'Precision Supplies',
                'invoice_number' => 'ROUND-100', 'invoice_date' => '2026-12-10',
                'currency' => 'INR', 'subtotal' => '1.01', 'discount_total' => '0.00',
                'tax_total' => '0.00', 'grand_total' => '1.01',
                'line_items' => [[
                    'description' => 'Fractional item', 'quantity' => '3',
                    'unit' => 'EA', 'rate' => '0.335', 'tax_amount' => '0.00',
                    'line_total' => '1.01',
                ]],
            ])->assertOk()->assertJsonPath('data.approval_allowed', true)
            ->assertJsonPath('data.validation_errors', []);
    }

    public function test_configured_extraction_prefills_unverified_fields_without_posting(): void
    {
        Storage::fake('private');
        [$token, $workspace, $business] = $this->ownerAndBusiness('ingest-ai@example.com');
        $fileId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->createWithContent('invoice.pdf', '%PDF-1.4 sample'),
                'business_id' => $business,
            ])->assertCreated()->json('data.id');
        $documentId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$fileId}/intake")
            ->assertCreated()->json('data.id');

        config([
            'document_extraction.enabled' => true,
            'document_extraction.endpoint' => 'https://extractor.example.test/invoices',
            'document_extraction.token' => 'test-provider-token',
            'document_extraction.timeout' => 5,
        ]);
        Http::fake([
            'https://extractor.example.test/invoices' => Http::response(['data' => [
                'document_type' => 'PURCHASE_INVOICE', 'supplier_name' => 'Acme Supplies',
                'invoice_number' => 'AI-100', 'invoice_date' => '2026-12-10',
                'currency' => 'INR', 'subtotal' => '100.00', 'discount_total' => '0.00',
                'tax_total' => '18.00', 'grand_total' => '118.00',
                'line_items' => [[
                    'description' => 'Widget', 'quantity' => '2.0000', 'unit' => 'EA',
                    'rate' => '50.0000', 'tax_amount' => '18.00', 'line_total' => '100.00',
                ]],
                'field_confidence' => ['supplier_name' => 0.98, 'invoice_number' => 0.95],
                'source_references' => ['supplier_name' => ['page' => 1, 'region' => [0.1, 0.2, 0.3, 0.1]]],
            ]], 200),
        ]);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/extract")
            ->assertOk()
            ->assertJsonPath('data.extraction_state', 'EXTRACTED_UNVERIFIED')
            ->assertJsonPath('data.automatic_posting', false)
            ->assertJsonPath('data.field_confidence.supplier_name', 0.98);

        $this->assertDatabaseHas('business_documents', [
            'id' => $documentId, 'status' => 'NEEDS_REVIEW', 'supplier_name' => 'Acme Supplies',
        ]);
        $this->assertDatabaseCount('business_document_records', 0);
        Http::assertSent(fn ($request) => $request->url() === 'https://extractor.example.test/invoices'
            && $request->hasHeader('Authorization', 'Bearer test-provider-token'));
    }

    public function test_same_file_cannot_create_a_second_intake_record(): void
    {
        Storage::fake('private');
        [$token, $workspace, $business] = $this->ownerAndBusiness('ingest-fingerprint@example.com');
        $fileId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->createWithContent('duplicate.pdf', '%PDF-1.4 identical content'),
                'business_id' => $business,
            ])->assertCreated()->json('data.id');
        $url = "/api/v1/workspace/businesses/{$business}/documents/{$fileId}/intake";
        $first = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($url)->assertCreated()->json('data.id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($url)->assertOk()->assertJsonPath('data.duplicate', true)
            ->assertJsonPath('data.duplicate_document_id', $first);
        $this->assertDatabaseCount('business_documents', 1);
    }

    public function test_csv_invoice_rows_are_deterministically_extracted_but_never_auto_posted(): void
    {
        Storage::fake('private');
        config(['document_extraction.enabled' => false]);
        [$token, $workspace, $business] = $this->ownerAndBusiness('ingest-csv@example.com');
        $csv = "supplier_name,invoice_number,invoice_date,currency,document_type,description,quantity,unit,rate,tax_amount,line_total,subtotal,tax_total,grand_total\n"
            ."Acme Supplies,CSV-100,2026-12-10,INR,purchase invoice,Widget,2,EA,50,18,100,100,18,118\n";
        $fileId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->createWithContent('invoice.csv', $csv),
                'business_id' => $business,
            ])->assertCreated()->json('data.id');
        $documentId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$fileId}/intake")
            ->assertCreated()->json('data.id');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/extract")
            ->assertOk()->assertJsonPath('data.extraction_state', 'EXTRACTED_UNVERIFIED')
            ->assertJsonPath('data.automatic_posting', false)
            ->assertJsonPath('data.field_confidence.supplier_name', 1);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}")
            ->assertOk()->assertJsonPath('data.supplier_name', 'Acme Supplies')
            ->assertJsonPath('data.invoice_number', 'CSV-100')
            ->assertJsonPath('data.line_items.0.quantity', '2.0000')
            ->assertJsonPath('data.extraction_payload.provider', 'deterministic-csv-parser')
            ->assertJsonPath('data.extraction_payload.source_references.line_items.0.row', 2);

        $this->assertDatabaseHas('business_documents', ['id' => $documentId, 'status' => 'NEEDS_REVIEW']);
        $this->assertDatabaseCount('business_document_records', 0);
    }

    public function test_xlsx_invoice_sheet_is_parsed_without_external_provider_or_auto_posting(): void
    {
        Storage::fake('private');
        config(['document_extraction.enabled' => false]);
        $path = tempnam(sys_get_temp_dir(), 'profitlens-test-xlsx-');
        self::assertNotFalse($path);
        $zip = new \ZipArchive();
        self::assertSame(true, $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Invoice" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $headers = ['supplier_name','invoice_number','invoice_date','currency','document_type','description','quantity','unit','rate','tax_amount','line_total','subtotal','tax_total','grand_total'];
        $values = ['Acme Supplies','XLSX-100','2026-12-10','INR','purchase invoice','Widget','2','EA','50','18','100','100','18','118'];
        $rowXml = static function (array $row, int $rowNumber): string {
            $cells = '';
            foreach ($row as $index => $value) {
                $column = '';
                $number = $index + 1;
                while ($number > 0) {
                    $remainder = ($number - 1) % 26;
                    $column = chr(65 + $remainder).$column;
                    $number = intdiv($number - 1, 26);
                }
                $reference = $column.$rowNumber;
                $escaped = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $cells .= '<c r="'.$reference.'" t="inlineStr"><is><t>'.$escaped.'</t></is></c>';
            }

            return '<row r="'.$rowNumber.'">'.$cells.'</row>';
        };
        $sheet = '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .$rowXml($headers, 1).$rowXml($values, 2).'</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();
        $contents = file_get_contents($path);
        @unlink($path);
        self::assertIsString($contents);

        [$token, $workspace, $business] = $this->ownerAndBusiness('ingest-xlsx@example.com');
        $fileId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->createWithContent('invoice.xlsx', $contents),
                'business_id' => $business,
            ])->assertCreated()->json('data.id');
        $documentId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$fileId}/intake")
            ->assertCreated()->json('data.id');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/extract")
            ->assertOk()->assertJsonPath('data.extraction_state', 'EXTRACTED_UNVERIFIED')
            ->assertJsonPath('data.automatic_posting', false);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}")
            ->assertOk()->assertJsonPath('data.supplier_name', 'Acme Supplies')
            ->assertJsonPath('data.line_items.0.description', 'Widget')
            ->assertJsonPath('data.extraction_payload.provider', 'deterministic-xlsx-parser');
        $this->assertDatabaseCount('business_document_records', 0);
    }

    public function test_duplicate_supplier_invoice_is_linked_and_cannot_be_approved(): void
    {
        Storage::fake('private');
        [$token, $workspace, $business] = $this->ownerAndBusiness('ingest-duplicate-invoice@example.com');
        $payload = [
            'document_type' => 'PURCHASE_INVOICE', 'supplier_name' => 'Acme Supplies',
            'invoice_number' => 'DUP-200', 'invoice_date' => '2026-12-10',
            'currency' => 'INR', 'subtotal' => '100.00', 'discount_total' => '0.00',
            'tax_total' => '18.00', 'grand_total' => '118.00',
            'line_items' => [[
                'description' => 'Widget', 'quantity' => '2.0000', 'unit' => 'EA',
                'rate' => '50.0000', 'tax_amount' => '18.00', 'line_total' => '100.00',
            ]],
        ];

        $documentIds = [];
        foreach (['duplicate-a.pdf', 'duplicate-b.pdf'] as $name) {
            $fileId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
                ->postJson('/api/v1/workspace/files', [
                    'file' => UploadedFile::fake()->createWithContent($name, '%PDF-1.4 '.$name),
                    'business_id' => $business,
                ])->assertCreated()->json('data.id');
            $documentIds[] = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
                ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$fileId}/intake")
                ->assertCreated()->json('data.id');
        }

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->putJson("/api/v1/workspace/businesses/{$business}/documents/{$documentIds[0]}/review", $payload)
            ->assertOk()->assertJsonPath('data.approval_allowed', true);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->putJson("/api/v1/workspace/businesses/{$business}/documents/{$documentIds[1]}/review", $payload)
            ->assertOk()->assertJsonPath('data.approval_allowed', false)
            ->assertJsonPath('data.validation_errors.0.code', 'POSSIBLE_DUPLICATE_INVOICE');

        $this->assertDatabaseHas('business_documents', [
            'id' => $documentIds[1], 'duplicate_of_id' => $documentIds[0],
        ]);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$documentIds[1]}/approve")
            ->assertUnprocessable();
        $this->assertDatabaseCount('business_document_records', 0);
    }

    public function test_document_cannot_be_approved_before_a_human_review_is_saved(): void
    {
        Storage::fake('private');
        [$token, $workspace, $business] = $this->ownerAndBusiness('ingest-human-review-required@example.com');
        $fileId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->createWithContent('unreviewed.csv', "item,qty,rate\nWidget,1,10\n"),
                'business_id' => $business,
            ])->assertCreated()->json('data.id');
        $documentId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$fileId}/intake")
            ->assertCreated()->json('data.id');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/approve")
            ->assertUnprocessable();
        $this->assertDatabaseCount('business_document_records', 0);
    }

    public function test_document_revisions_preserve_intake_review_and_recorded_snapshots(): void
    {
        Storage::fake('private');
        [$token, $workspace, $business] = $this->ownerAndBusiness('ingest-revisions@example.com');
        $fileId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->createWithContent('revision.csv', "item,qty,rate\nWidget,2,50\n"),
                'business_id' => $business,
            ])->assertCreated()->json('data.id');
        $documentId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$fileId}/intake")
            ->assertCreated()->json('data.id');

        $payload = [
            'document_type' => 'PURCHASE_INVOICE', 'supplier_name' => 'Acme',
            'invoice_number' => 'REV-100', 'invoice_date' => '2026-12-10',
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
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/approve")
            ->assertCreated();

        $response = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/revisions")
            ->assertOk()->assertJsonPath('data.0.event_type', 'INTAKE_CREATED')
            ->assertJsonPath('data.1.event_type', 'REVIEW_SAVED')
            ->assertJsonPath('data.2.event_type', 'RECORDED')
            ->assertJsonPath('data.2.snapshot.status', 'RECORDED')
            ->assertJsonPath('data.2.snapshot.invoice_number', 'REV-100');

        self::assertCount(3, $response->json('data'));
        $this->assertDatabaseCount('business_document_revisions', 3);
    }

    public function test_purchase_goods_receipts_increment_stock_and_prevent_over_receipt(): void
    {
        Storage::fake('private');
        [$token, $workspace, $business, $userId] = $this->ownerAndBusiness('goods-receipt@example.com');
        $unitId = (string) Str::uuid();
        $productId = (string) Str::uuid();
        DB::table('units')->insert([
            'id' => $unitId, 'workspace_id' => $workspace, 'unit_code' => 'EA',
            'display_name' => 'Each', 'dimension_key' => 'COUNT',
            'created_by_user_id' => $userId,
            'created_at' => now(),
        ]);
        DB::table('products')->insert([
            'id' => $productId, 'workspace_id' => $workspace, 'business_id' => $business,
            'sku' => 'WIDGET-1', 'name' => 'Widget', 'normalized_name' => 'widget',
            'base_unit_id' => $unitId, 'status' => 'ACTIVE',
            'created_by_user_id' => $userId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $fileId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->createWithContent('purchase.pdf', '%PDF-1.4 purchase'),
                'business_id' => $business,
            ])->assertCreated()->json('data.id');
        $documentId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$fileId}/intake")
            ->assertCreated()->json('data.id');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->putJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/review", [
                'document_type' => 'PURCHASE_INVOICE', 'supplier_name' => 'Acme',
                'invoice_number' => 'GR-100', 'invoice_date' => '2026-12-10',
                'currency' => 'INR', 'subtotal' => '100.00', 'discount_total' => '0.00',
                'tax_total' => '0.00', 'grand_total' => '100.00',
                'line_items' => [[
                    'description' => 'Widget', 'quantity' => '2.0000', 'unit' => 'EA',
                    'rate' => '50.0000', 'tax_amount' => '0.00', 'line_total' => '100.00',
                ]],
            ])->assertOk()->assertJsonPath('data.approval_allowed', true);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/approve")
            ->assertCreated();
        $transactionId = DB::table('business_transactions')
            ->where('workspace_id', $workspace)->where('business_id', $business)
            ->value('id');
        $transactionLineId = DB::table('business_transaction_lines')
            ->where('workspace_id', $workspace)->where('transaction_id', $transactionId)->value('id');
        $url = "/api/v1/workspace/businesses/{$business}/transactions/{$transactionId}/goods-receipts";
        $firstKey = (string) Str::uuid();
        $firstPayload = [
            'idempotency_key' => $firstKey, 'received_date' => '2026-12-10',
            'reference' => 'GRN-1', 'lines' => [[
                'transaction_line_id' => $transactionLineId,
                'product_id' => $productId, 'quantity_received' => '1.5000',
            ]],
        ];

        $firstReceiptId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($url, $firstPayload)->assertCreated()
            ->assertJsonPath('data.status', 'POSTED')
            ->assertJsonPath('data.idempotent_replay', false)->json('data.id');
        $firstReceiptLineId = DB::table('goods_receipt_lines')->where('workspace_id', $workspace)
            ->where('receipt_id', $firstReceiptId)->value('id');
        $this->assertDatabaseHas('inventory_movements', [
            'workspace_id' => $workspace, 'goods_receipt_line_id' => $firstReceiptLineId,
            'unit_cost_base' => '50.000000', 'extended_cost' => '75.00', 'cost_status' => 'VERIFIED',
        ]);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($url, $firstPayload)->assertOk()
            ->assertJsonPath('data.idempotent_replay', true);

        $secondPayload = [
            'idempotency_key' => (string) Str::uuid(), 'received_date' => '2026-12-10',
            'lines' => [[
                'transaction_line_id' => $transactionLineId,
                'product_id' => $productId, 'quantity_received' => '0.5000',
            ]],
        ];
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($url, $secondPayload)->assertCreated();

        $excessPayload = [
            'idempotency_key' => (string) Str::uuid(), 'received_date' => '2026-12-10',
            'lines' => [[
                'transaction_line_id' => $transactionLineId,
                'product_id' => $productId, 'quantity_received' => '0.0001',
            ]],
        ];
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($url, $excessPayload)->assertUnprocessable();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/stock")
            ->assertOk()->assertJsonPath('data.0.product_id', $productId)
            ->assertJsonPath('data.0.quantity_on_hand', '2.0000');

        $reverseUrl = "/api/v1/workspace/businesses/{$business}/goods-receipts/{$firstReceiptId}/reverse";
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($reverseUrl, ['reason' => 'Supplier returned incorrect goods'])
            ->assertOk()->assertJsonPath('data.status', 'REVERSED')
            ->assertJsonPath('data.already_reversed', false);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($reverseUrl, ['reason' => 'Supplier returned incorrect goods'])
            ->assertOk()->assertJsonPath('data.already_reversed', true);
        $this->assertDatabaseHas('inventory_movements', [
            'workspace_id' => $workspace, 'reversal_of_movement_id' => DB::table('inventory_movements')
                ->where('workspace_id', $workspace)->where('goods_receipt_line_id', $firstReceiptLineId)->value('id'),
            'extended_cost' => '-75.00', 'cost_status' => 'VERIFIED',
        ]);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/stock")
            ->assertOk()->assertJsonPath('data.0.quantity_on_hand', '0.5000');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/stock/movements?product_id={$productId}")
            ->assertOk()->assertJsonPath('total', 3)
            ->assertJsonPath('data.0.movement_type', 'PURCHASE_RECEIPT_REVERSAL');
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->assertDatabaseCount('goods_receipts', 2);
    }

    public function test_sales_fulfilment_deducts_stock_and_prevents_over_fulfilment(): void
    {
        Storage::fake('private');
        [$token, $workspace, $business, $userId] = $this->ownerAndBusiness('sales-fulfilment@example.com');

        $unitId = (string) Str::uuid();
        $productId = (string) Str::uuid();
        DB::table('units')->insert([
            'id' => $unitId, 'workspace_id' => $workspace, 'unit_code' => 'EA',
            'display_name' => 'Each', 'dimension_key' => 'COUNT',
            'created_by_user_id' => $userId, 'created_at' => now(),
        ]);
        DB::table('products')->insert([
            'id' => $productId, 'workspace_id' => $workspace, 'business_id' => $business,
            'sku' => 'SALE-WIDGET', 'name' => 'Sale Widget', 'normalized_name' => 'sale widget',
            'base_unit_id' => $unitId, 'status' => 'ACTIVE',
            'created_by_user_id' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('inventory_movements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'business_id' => $business, 'product_id' => $productId,
            'goods_receipt_line_id' => null, 'reversal_of_movement_id' => null,
            'movement_type' => 'OPENING_BALANCE', 'quantity_delta' => '3.5000',
            'unit_cost_base' => '50.000000', 'extended_cost' => '175.00', 'cost_status' => 'VERIFIED',
            'movement_date' => '2026-12-10', 'created_by_user_id' => $userId,
            'created_at' => now(),
        ]);

        $fileId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->createWithContent('sales.pdf', '%PDF-1.4 sales'),
                'business_id' => $business,
            ])->assertCreated()->json('data.id');
        $documentId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$fileId}/intake")
            ->assertCreated()->json('data.id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->putJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/review", [
                'document_type' => 'SALES_INVOICE', 'supplier_name' => 'Retail Customer',
                'invoice_number' => 'SALE-200', 'invoice_date' => '2026-12-10',
                'currency' => 'INR', 'subtotal' => '300.00', 'discount_total' => '0.00',
                'tax_total' => '0.00', 'grand_total' => '300.00',
                'line_items' => [[
                    'description' => 'Sale Widget', 'quantity' => '3.0000', 'unit' => 'EA',
                    'rate' => '100.0000', 'tax_amount' => '0.00', 'line_total' => '300.00',
                ]],
            ])->assertOk()->assertJsonPath('data.approval_allowed', true);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/approve")
            ->assertCreated();
        $transactionId = DB::table('business_transactions')->where('workspace_id', $workspace)
            ->where('business_id', $business)->value('id');
        $transactionLineId = DB::table('business_transaction_lines')
            ->where('workspace_id', $workspace)->where('transaction_id', $transactionId)->value('id');
        $url = "/api/v1/workspace/businesses/{$business}/transactions/{$transactionId}/fulfilments";
        $firstPayload = [
            'idempotency_key' => (string) Str::uuid(), 'fulfilled_date' => '2026-12-10',
            'lines' => [[
                'transaction_line_id' => $transactionLineId,
                'product_id' => $productId, 'quantity_fulfilled' => '2.0000',
            ]],
        ];
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($url, $firstPayload)->assertCreated()
            ->assertJsonPath('data.idempotent_replay', false);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($url, $firstPayload)->assertOk()
            ->assertJsonPath('data.idempotent_replay', true);

        $secondPayload = [
            'idempotency_key' => (string) Str::uuid(), 'fulfilled_date' => '2026-12-10',
            'lines' => [[
                'transaction_line_id' => $transactionLineId,
                'product_id' => $productId, 'quantity_fulfilled' => '1.0000',
            ]],
        ];
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($url, $secondPayload)->assertCreated();

        $excessPayload = [
            'idempotency_key' => (string) Str::uuid(), 'fulfilled_date' => '2026-12-10',
            'lines' => [[
                'transaction_line_id' => $transactionLineId,
                'product_id' => $productId, 'quantity_fulfilled' => '0.0001',
            ]],
        ];
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($url, $excessPayload)->assertUnprocessable();
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/stock")
            ->assertOk()->assertJsonPath('data.0.quantity_on_hand', '0.5000');

        $secondFulfilmentId = DB::table('sales_fulfilments')->where('workspace_id', $workspace)
            ->where('idempotency_key', $secondPayload['idempotency_key'])->value('id');
        $reverseUrl = "/api/v1/workspace/businesses/{$business}/fulfilments/{$secondFulfilmentId}/reverse";
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($reverseUrl, ['reason' => 'Customer order cancelled'])
            ->assertOk()->assertJsonPath('data.status', 'REVERSED')
            ->assertJsonPath('data.already_reversed', false);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($reverseUrl, ['reason' => 'Customer order cancelled'])
            ->assertOk()->assertJsonPath('data.already_reversed', true);

        $this->assertDatabaseHas('sales_fulfilment_lines', [
            'workspace_id' => $workspace, 'product_id' => $productId,
            'quantity_fulfilled' => '2.0000', 'cogs_total' => '100.00', 'cost_status' => 'VERIFIED',
        ]);
        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'feature_key' => 'product_profitability_analysis', 'enabled' => true,
            'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/product-profitability?from=2026-12-10&to=2026-12-10")
            ->assertOk()
            ->assertJsonPath('data.readiness', 'AVAILABLE')
            ->assertJsonPath('data.cost_coverage_percent', '100.00')
            ->assertJsonPath('data.net_sales', '200.00')
            ->assertJsonPath('data.gross_profit', '100.00')
            ->assertJsonPath('data.products.0.cogs', '100.00')
            ->assertJsonPath('data.products.0.gross_margin_percent', '50.00');

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/stock")
            ->assertOk()->assertJsonPath('data.0.quantity_on_hand', '1.5000');

        $this->assertDatabaseCount('sales_fulfilments', 2);
        $this->assertDatabaseCount('sales_fulfilment_lines', 2);
    }

    public function test_sales_returns_create_partial_credit_notes_restore_stock_and_reverse_safely(): void
    {
        Storage::fake('private');
        [$token, $workspace, $business, $userId] = $this->ownerAndBusiness('sales-return@example.com');
        $unitId = (string) Str::uuid();
        $productId = (string) Str::uuid();
        DB::table('units')->insert([
            'id' => $unitId, 'workspace_id' => $workspace, 'unit_code' => 'EA',
            'display_name' => 'Each', 'dimension_key' => 'COUNT',
            'created_by_user_id' => $userId, 'created_at' => now(),
        ]);
        DB::table('products')->insert([
            'id' => $productId, 'workspace_id' => $workspace, 'business_id' => $business,
            'sku' => 'RETURN-WIDGET', 'name' => 'Return Widget', 'normalized_name' => 'return widget',
            'base_unit_id' => $unitId, 'status' => 'ACTIVE',
            'created_by_user_id' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('inventory_movements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'business_id' => $business, 'product_id' => $productId,
            'goods_receipt_line_id' => null, 'reversal_of_movement_id' => null,
            'movement_type' => 'OPENING_BALANCE', 'quantity_delta' => '4.0000',
            'movement_date' => '2026-12-11', 'created_by_user_id' => $userId, 'created_at' => now(),
        ]);

        $fileId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson('/api/v1/workspace/files', [
                'file' => UploadedFile::fake()->createWithContent('return-sale.pdf', '%PDF-1.4 sale'),
                'business_id' => $business,
            ])->assertCreated()->json('data.id');
        $documentId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$fileId}/intake")
            ->assertCreated()->json('data.id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->putJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/review", [
                'document_type' => 'SALES_INVOICE', 'supplier_name' => 'Retail Customer',
                'invoice_number' => 'RETURN-100', 'invoice_date' => '2026-12-11',
                'currency' => 'INR', 'subtotal' => '200.00', 'discount_total' => '0.00',
                'tax_total' => '18.00', 'grand_total' => '218.00',
                'line_items' => [[
                    'description' => 'Return Widget', 'quantity' => '2.0000', 'unit' => 'EA',
                    'rate' => '100.0000', 'tax_amount' => '18.00', 'line_total' => '200.00',
                ]],
            ])->assertOk()->assertJsonPath('data.approval_allowed', true);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/documents/{$documentId}/approve")
            ->assertCreated();
        $transactionId = DB::table('business_transactions')->where('workspace_id', $workspace)
            ->where('business_id', $business)->value('id');
        $transactionLineId = DB::table('business_transaction_lines')->where('workspace_id', $workspace)
            ->where('transaction_id', $transactionId)->value('id');
        $fulfilmentUrl = "/api/v1/workspace/businesses/{$business}/transactions/{$transactionId}/fulfilments";
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($fulfilmentUrl, [
                'idempotency_key' => (string) Str::uuid(), 'fulfilled_date' => '2026-12-11',
                'lines' => [[
                    'transaction_line_id' => $transactionLineId,
                    'product_id' => $productId, 'quantity_fulfilled' => '2.0000',
                ]],
            ])->assertCreated();
        $fulfilmentLineId = DB::table('sales_fulfilment_lines')
            ->where('workspace_id', $workspace)->where('source_transaction_line_id', $transactionLineId)->value('id');
        $returnUrl = "/api/v1/workspace/businesses/{$business}/transactions/{$transactionId}/returns";
        $firstPayload = [
            'idempotency_key' => (string) Str::uuid(), 'return_date' => '2026-12-11',
            'reason' => 'Customer returned unused item',
            'lines' => [['fulfilment_line_id' => $fulfilmentLineId, 'quantity_returned' => '0.5000']],
        ];
        $first = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($returnUrl, $firstPayload)->assertCreated()
            ->assertJsonPath('data.status', 'POSTED')
            ->assertJsonPath('data.credit_total', fn ($value) => (float) $value === 54.5)
            ->assertJsonPath('data.idempotent_replay', false)->json('data.id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($returnUrl, $firstPayload)->assertOk()
            ->assertJsonPath('data.id', $first)->assertJsonPath('data.idempotent_replay', true);

        $secondPayload = [
            'idempotency_key' => (string) Str::uuid(), 'return_date' => '2026-12-11',
            'lines' => [['fulfilment_line_id' => $fulfilmentLineId, 'quantity_returned' => '0.5000']],
        ];
        $second = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($returnUrl, $secondPayload)->assertCreated()
            ->assertJsonPath('data.credit_total', fn ($value) => (float) $value === 54.5)->json('data.id');
        $fulfilmentId = DB::table('sales_fulfilments')->where('workspace_id', $workspace)
            ->where('sales_transaction_id', $transactionId)->value('id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("/api/v1/workspace/businesses/{$business}/fulfilments/{$fulfilmentId}/reverse", [
                'reason' => 'Should be blocked while returns are active',
            ])->assertStatus(409);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($returnUrl, [
                'idempotency_key' => (string) Str::uuid(), 'return_date' => '2026-12-11',
                'lines' => [['fulfilment_line_id' => $fulfilmentLineId, 'quantity_returned' => '1.0001']],
            ])->assertUnprocessable();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/stock")
            ->assertOk()->assertJsonPath('data.0.quantity_on_hand', '3.0000');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($returnUrl)->assertOk()->assertJsonPath('data.0.credit_total', fn ($value) => (float) $value === 54.5);

        $reverseUrl = "/api/v1/workspace/businesses/{$business}/returns/{$second}/reverse";
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($reverseUrl, ['reason' => 'Return entered in error'])
            ->assertOk()->assertJsonPath('data.status', 'REVERSED')
            ->assertJsonPath('data.already_reversed', false);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson($reverseUrl, ['reason' => 'Return entered in error'])
            ->assertOk()->assertJsonPath('data.already_reversed', true);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/stock")
            ->assertOk()->assertJsonPath('data.0.quantity_on_hand', '2.5000');

        [$otherToken, $otherWorkspace] = $this->ownerAndBusiness('sales-return-other-tenant@example.com');
        $this->withToken($otherToken)->withHeader('X-Workspace-ID', $otherWorkspace)
            ->getJson($returnUrl)->assertNotFound();
        $this->assertDatabaseCount('sales_returns', 2);
        $this->assertDatabaseCount('sales_return_lines', 2);
        $this->assertDatabaseCount('inventory_movements', 5);
    }

    public function test_payment_lifecycle_allocations_credit_notes_refunds_duplicates_reversals_and_tenant_scope(): void
    {
        Storage::fake('private');
        [$token, $workspace, $business, $userId] = $this->ownerAndBusiness('payments-owner@example.com');
        $purchaseOne = $this->createApprovedInvoice($token, $workspace, $business, 'PURCHASE_INVOICE', 'Acme Supplies', 'PAY-P-001', '118.00');
        $purchaseTwo = $this->createApprovedInvoice($token, $workspace, $business, 'PURCHASE_INVOICE', 'Acme Supplies', 'PAY-P-002', '100.00');
        $sale = $this->createApprovedInvoice($token, $workspace, $business, 'SALES_INVOICE', 'Retail Customer', 'PAY-S-001', '118.00');

        $base = "/api/v1/workspace/businesses/{$business}";
        $supplierPaymentKey = (string) Str::uuid();
        $supplierPayload = [
            'payment_type' => 'SUPPLIER_PAYMENT', 'counterparty_name' => 'Acme Supplies',
            'amount' => '150.00', 'currency' => 'INR', 'payment_date' => '2026-12-11',
            'reference' => 'BANK-UTR-001', 'idempotency_key' => $supplierPaymentKey,
            'allocations' => [
                ['invoice_transaction_id' => $purchaseOne, 'amount' => '100.00'],
                ['invoice_transaction_id' => $purchaseTwo, 'amount' => '50.00'],
            ],
        ];
        $supplierPayment = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments", $supplierPayload)->assertCreated()
            ->assertJsonPath('data.allocated_amount', fn ($value) => (float) $value === 150.0)
            ->assertJsonPath('data.unallocated_amount', fn ($value) => (float) $value === 0.0)->json('data.id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments", $supplierPayload)->assertOk()->assertJsonPath('data.id', $supplierPayment);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments", array_merge($supplierPayload, [
                'idempotency_key' => (string) Str::uuid(),
            ]))->assertUnprocessable();

        $advanceKey = (string) Str::uuid();
        $advance = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments", [
                'payment_type' => 'SUPPLIER_PAYMENT', 'counterparty_name' => 'Acme Supplies',
                'amount' => '25.00', 'currency' => 'INR', 'payment_date' => '2026-12-11',
                'idempotency_key' => $advanceKey,
            ])->assertCreated()->assertJsonPath('data.unallocated_amount', fn ($value) => (float) $value === 25.0)->json('data.id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments/{$advance}/allocate", [
                'idempotency_key' => (string) Str::uuid(),
                'allocations' => [['invoice_transaction_id' => $purchaseOne, 'amount' => '18.00']],
            ])->assertOk()->assertJsonPath('data.unallocated_amount', fn ($value) => (float) $value === 7.0);

        $receipt = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments", [
                'payment_type' => 'CUSTOMER_RECEIPT', 'counterparty_name' => 'Retail Customer',
                'amount' => '50.00', 'currency' => 'INR', 'payment_date' => '2026-12-11',
                'idempotency_key' => (string) Str::uuid(),
                'allocations' => [['invoice_transaction_id' => $sale, 'amount' => '50.00']],
            ])->assertCreated()->json('data.id');

        $returnId = (string) Str::uuid();
        DB::table('sales_returns')->insert([
            'id' => $returnId, 'workspace_id' => $workspace, 'business_id' => $business,
            'sales_transaction_id' => $sale, 'idempotency_key' => (string) Str::uuid(),
            'return_date' => '2026-12-11', 'status' => 'POSTED',
            'credit_subtotal' => '30.00', 'credit_tax_total' => '0.00', 'credit_total' => '30.00',
            'created_by_user_id' => $userId, 'created_at' => now(),
        ]);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/returns/{$returnId}/apply-credit", [
                'amount' => '20.00', 'idempotency_key' => (string) Str::uuid(),
            ])->assertOk()->assertJsonPath('data.amount', '20.00');
        $refund = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments", [
                'payment_type' => 'CUSTOMER_REFUND', 'counterparty_name' => 'Retail Customer',
                'amount' => '10.00', 'currency' => 'INR', 'payment_date' => '2026-12-11',
                'credit_note_id' => $returnId, 'idempotency_key' => (string) Str::uuid(),
            ])->assertCreated()->assertJsonPath('data.allocated_amount', fn ($value) => (float) $value === 10.0)->json('data.id');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/returns/{$returnId}/reverse", ['reason' => 'Return should remain active while credit is used'])
            ->assertStatus(409);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments", [
                'payment_type' => 'CUSTOMER_REFUND', 'counterparty_name' => 'Retail Customer',
                'amount' => '1.00', 'currency' => 'INR', 'payment_date' => '2026-12-11',
                'credit_note_id' => $returnId, 'idempotency_key' => (string) Str::uuid(),
            ])->assertUnprocessable();

        $finalCustomerReceipt = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments", [
                'payment_type' => 'CUSTOMER_RECEIPT', 'counterparty_name' => 'Retail Customer',
                'amount' => '48.00', 'currency' => 'INR', 'payment_date' => '2026-12-11',
                'idempotency_key' => (string) Str::uuid(),
                'allocations' => [['invoice_transaction_id' => $sale, 'amount' => '48.00']],
            ])->assertCreated()->assertJsonPath('data.unallocated_amount', fn ($value) => (float) $value === 0.0)->json('data.id');

        $supplierRefund = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments", [
                'payment_type' => 'SUPPLIER_REFUND', 'counterparty_name' => 'Acme Supplies',
                'amount' => '12.00', 'currency' => 'INR', 'payment_date' => '2026-12-11',
                'idempotency_key' => (string) Str::uuid(),
            ])->assertCreated()->assertJsonPath('data.unallocated_amount', fn ($value) => (float) $value === 12.0)->json('data.id');

        $bankMatch = [
            'bank_reference' => 'BANK-CREDIT-12', 'bank_date' => '2026-12-11',
            'bank_amount' => '12.00', 'bank_currency' => 'INR',
        ];
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments/{$supplierRefund}/reconcile", $bankMatch)
            ->assertOk()->assertJsonPath('data.reconciliation_status', 'RECONCILED')
            ->assertJsonPath('data.idempotent_replay', false);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments/{$supplierRefund}/reconcile", $bankMatch)
            ->assertOk()->assertJsonPath('data.idempotent_replay', true);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments/{$supplierRefund}/reverse", ['reason' => 'Refund bank match error'])
            ->assertStatus(409);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments/{$supplierRefund}/unreconcile", ['reason' => 'Bank statement was matched incorrectly'])
            ->assertOk()->assertJsonPath('data.reconciliation_status', 'UNRECONCILED');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments/{$supplierRefund}/reverse", ['reason' => 'Refund entered in error'])
            ->assertOk()->assertJsonPath('data.status', 'REVERSED');

        $balances = $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("{$base}/balances")->assertOk()->json('data');
        $saleBalance = collect($balances)->firstWhere('invoice_transaction_id', $sale);
        self::assertSame('98.00', $saleBalance['paid_amount']);
        self::assertSame('20.00', $saleBalance['credit_adjustment']);
        self::assertSame('0.00', $saleBalance['outstanding_amount']);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments/{$supplierPayment}/reverse", ['reason' => 'Incorrect payment entry'])
            ->assertOk()->assertJsonPath('data.status', 'REVERSED');
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->postJson("{$base}/payments/{$supplierPayment}/reverse", ['reason' => 'Incorrect payment entry'])
            ->assertOk()->assertJsonPath('data.already_reversed', true);
        $this->assertDatabaseHas('business_payments', ['id' => $receipt, 'status' => 'POSTED']);
        $this->assertDatabaseHas('business_payments', ['id' => $finalCustomerReceipt, 'status' => 'POSTED']);
        $this->assertDatabaseHas('business_payments', ['id' => $refund, 'status' => 'POSTED']);
        $this->assertDatabaseHas('business_payments', ['id' => $supplierRefund, 'status' => 'REVERSED']);

        [$otherToken, $otherWorkspace] = $this->ownerAndBusiness('payments-other@example.com');
        $this->withToken($otherToken)->withHeader('X-Workspace-ID', $otherWorkspace)
            ->postJson("{$base}/payments/{$advance}/allocate", [
                'idempotency_key' => (string) Str::uuid(),
                'allocations' => [['invoice_transaction_id' => $purchaseOne, 'amount' => '1.00']],
            ])->assertNotFound();
        $this->withToken($otherToken)->withHeader('X-Workspace-ID', $otherWorkspace)
            ->getJson("{$base}/balances")->assertNotFound();
    }

    private function createApprovedInvoice(string $token, string $workspace, string $business,
        string $documentType, string $counterparty, string $invoiceNumber, string $grandTotal): string
    {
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
                'invoice_number' => $invoiceNumber, 'invoice_date' => '2026-12-11',
                'currency' => 'INR', 'subtotal' => $grandTotal, 'discount_total' => '0.00',
                'tax_total' => '0.00', 'grand_total' => $grandTotal,
                'line_items' => [[
                    'description' => 'Payment test item', 'quantity' => '1.0000', 'unit' => 'EA',
                    'rate' => $grandTotal, 'tax_amount' => '0.00', 'line_total' => $grandTotal,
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
            'email' => $email, 'display_name' => 'Document Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated()->json('data.user.id');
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

        return [$token, $workspace, $business, $userId];
    }
}
