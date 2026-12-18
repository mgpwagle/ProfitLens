<?php

namespace App\BusinessObjects;

use App\Http\Controllers\Controller;

use App\Http\Controllers\Controller;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use App\Services\AuditLogger;
use App\Services\DocumentExtractionService;
use App\Services\CsvInvoiceParser;
use App\Services\XlsxInvoiceParser;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DocumentIntakeBusinessObject extends Controller
{
    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $this->authorizeBusiness($request, $workspaceId, $businessId, $access);
        $documents = DB::table('business_documents')
            ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->orderByDesc('created_at')->limit(100)->get([
                'id', 'source_file_id', 'document_type', 'source_format', 'status',
                'supplier_name', 'invoice_number', 'invoice_date', 'currency', 'grand_total',
                'duplicate_of_id', 'review_version', 'created_at', 'updated_at',
            ]);

        return response()->json(['data' => $documents]);
    }

    public function intake(Request $request, string $businessId, string $fileId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $userId = (string) $request->user()->id;
        $this->authorizeBusiness($request, $workspaceId, $businessId, $access);
        $file = DB::table('workspace_files')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $fileId)
            ->whereNull('deleted_at')->where('status', 'AVAILABLE')->first();
        abort_if($file === null, 404, 'The source file is unavailable.');

        $existing = DB::table('business_documents')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('content_fingerprint', $file->sha256)->first();
        if ($existing) {
            return response()->json(['data' => [
                'id' => $existing->id, 'status' => $existing->status,
                'duplicate' => true, 'duplicate_document_id' => $existing->id,
            ]], 200);
        }

        $extension = strtolower(pathinfo($file->original_name, PATHINFO_EXTENSION));
        $format = match ($extension) {
            'jpg', 'jpeg', 'png', 'webp' => 'IMAGE',
            'pdf' => 'PDF',
            'csv' => 'CSV',
            'xls' => 'XLS',
            'xlsx' => 'XLSX',
            default => 'UNKNOWN',
        };
        $id = (string) Str::uuid();
        try {
            DB::transaction(function () use ($id, $workspaceId, $businessId, $fileId, $file, $format, $userId, $audit): void {
                DB::table('business_documents')->insert([
                    'id' => $id, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                    'source_file_id' => $fileId, 'document_type' => 'UNKNOWN',
                    'source_format' => $format, 'status' => 'NEEDS_REVIEW',
                    'content_fingerprint' => $file->sha256,
                    'extraction_payload' => json_encode([
                        'provider' => null, 'state' => 'NOT_CONFIGURED',
                        'message' => 'OCR provider is not configured; enter or correct extracted fields manually.',
                        'automatic_posting' => false,
                    ], JSON_THROW_ON_ERROR),
                    'validation_errors' => json_encode([], JSON_THROW_ON_ERROR),
                    'created_by_user_id' => $userId, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $audit->record('BUSINESS_DOCUMENT_INTAKE_CREATED', $workspaceId, $userId, [
                    'record_id' => $id, 'source_file_id' => $fileId, 'source_format' => $format,
                ]);
                $this->captureRevision($workspaceId, $businessId, $id, 'INTAKE_CREATED', $userId);
            });
        } catch (QueryException $exception) {
            $duplicate = DB::table('business_documents')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('content_fingerprint', $file->sha256)->first();
            if ($duplicate) {
                return response()->json(['data' => [
                    'id' => $duplicate->id, 'status' => $duplicate->status,
                    'duplicate' => true, 'duplicate_document_id' => $duplicate->id,
                ]], 200);
            }
            throw $exception;
        }

        return response()->json(['data' => [
            'id' => $id, 'status' => 'NEEDS_REVIEW', 'source_format' => $format,
            'extraction_state' => 'NOT_CONFIGURED', 'automatic_posting' => false,
        ]], 201);
    }

    public function extract(Request $request, string $businessId, string $documentId, WorkspaceBusinessAccess $access, DocumentExtractionService $extractor, CsvInvoiceParser $csvParser, XlsxInvoiceParser $xlsxParser, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $userId = (string) $request->user()->id;
        $this->authorizeBusiness($request, $workspaceId, $businessId, $access);
        $document = DB::table('business_documents')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $documentId)->first();
        abort_if($document === null, 404);
        abort_unless(in_array($document->status, ['NEEDS_REVIEW', 'REJECTED'], true), 409, 'This document is no longer eligible for extraction.');

        $file = DB::table('workspace_files')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $document->source_file_id)
            ->whereNull('deleted_at')->where('status', 'AVAILABLE')->first();
        abort_if($file === null, 404, 'The source file is unavailable.');

        try {
            $stream = Storage::disk($file->storage_disk)->readStream($file->storage_path);
            if (! is_resource($stream)) {
                throw new \RuntimeException('The private source file could not be read.');
            }
            try {
                $contents = stream_get_contents($stream);
            } finally {
                fclose($stream);
            }
            if (! is_string($contents) || $contents === '' || strlen($contents) > 20 * 1024 * 1024) {
                throw new \RuntimeException('The source file is empty or exceeds the extraction limit.');
            }
            if ($document->source_format === 'CSV') {
                $payload = $csvParser->extract($contents);
                $providerName = 'deterministic-csv-parser';
            } elseif ($document->source_format === 'XLSX') {
                $payload = $xlsxParser->extract($contents);
                $providerName = 'deterministic-xlsx-parser';
            } else {
                $payload = $extractor->extract($contents, $file->original_name, $file->mime_type, $document->source_format);
                $providerName = 'configured-http-adapter';
            }
        } catch (\Throwable $exception) {
            Log::warning('Document extraction unavailable or rejected.', [
                'workspace_id' => $workspaceId,
                'record_id' => $documentId,
                'exception_class' => $exception::class,
                'exception_message' => app()->environment('testing') ? $exception->getMessage() : null,
            ]);

            return response()->json(['error' => [
                'code' => 'DOCUMENT_EXTRACTION_UNAVAILABLE',
                'message' => 'Extraction is unavailable or returned invalid data. You can continue with manual review.',
            ]], 503);
        }

        $data = [
            'document_type' => $payload['document_type'] ?? 'OTHER',
            'supplier_name' => $payload['supplier_name'] ?? null,
            'invoice_number' => $payload['invoice_number'] ?? null,
            'invoice_date' => $payload['invoice_date'] ?? null,
            'currency' => $payload['currency'] ?? null,
            'subtotal' => $payload['subtotal'] ?? null,
            'discount_total' => $payload['discount_total'] ?? '0.00',
            'tax_total' => $payload['tax_total'] ?? null,
            'grand_total' => $payload['grand_total'] ?? null,
            'line_items' => $payload['line_items'] ?? [],
        ];
        $errors = $this->validateArithmetic($data);
        $duplicateDocumentId = null;
        $supplier = mb_strtolower(trim((string) ($data['supplier_name'] ?? '')));
        $invoice = mb_strtolower(trim((string) ($data['invoice_number'] ?? '')));
        if ($supplier !== '' && $invoice !== '') {
            $duplicate = DB::table('business_documents')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', '<>', $documentId)
                ->where('document_type', $data['document_type'] ?? 'UNKNOWN')
                ->whereRaw('LOWER(TRIM(supplier_name)) = ?', [$supplier])
                ->whereRaw('LOWER(TRIM(invoice_number)) = ?', [$invoice])->first();
            if ($duplicate) {
                $duplicateDocumentId = $duplicate->id;
                $errors[] = ['code' => 'POSSIBLE_DUPLICATE_INVOICE', 'duplicate_document_id' => $duplicate->id];
            }
        }

        $extractionMetadata = [
            'provider' => $providerName,
            'schema_version' => 'profitlens.invoice.v1',
            'state' => 'EXTRACTED_UNVERIFIED',
            'field_confidence' => $payload['field_confidence'] ?? [],
            'source_references' => $payload['source_references'] ?? [],
            'extracted_at' => now()->toISOString(),
            'automatic_posting' => false,
        ];
        DB::transaction(function () use ($workspaceId, $businessId, $documentId, $userId, $data, $errors, $duplicateDocumentId, $extractionMetadata, $audit): void {
            $lockedDocument = DB::table('business_documents')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $documentId)->lockForUpdate()->first();
            abort_if($lockedDocument === null, 404);
            abort_unless(in_array($lockedDocument->status, ['NEEDS_REVIEW', 'REJECTED'], true), 409, 'This document is no longer eligible for extraction.');
            DB::table('business_documents')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $documentId)->update([
                    ...$data,
                    'line_items' => json_encode($data['line_items'], JSON_THROW_ON_ERROR),
                    'extraction_payload' => json_encode($extractionMetadata, JSON_THROW_ON_ERROR),
                    'validation_errors' => json_encode($errors, JSON_THROW_ON_ERROR),
                    'duplicate_of_id' => $duplicateDocumentId,
                    'review_version' => DB::raw('review_version + 1'),
                    'status' => 'NEEDS_REVIEW',
                    'updated_at' => now(),
                ]);
            $audit->record('BUSINESS_DOCUMENT_EXTRACTION_COMPLETED', $workspaceId, $userId, [
                'record_id' => $documentId, 'line_item_count' => count($data['line_items']),
                'validation_error_count' => count($errors),
            ]);
            $this->captureRevision($workspaceId, $businessId, $documentId, 'EXTRACTION_COMPLETED', $userId);
        });

        return response()->json(['data' => [
            'id' => $documentId, 'status' => 'NEEDS_REVIEW',
            'extraction_state' => 'EXTRACTED_UNVERIFIED',
            'field_confidence' => $extractionMetadata['field_confidence'],
            'source_references' => $extractionMetadata['source_references'],
            'validation_errors' => $errors, 'automatic_posting' => false,
        ]]);
    }

    public function history(Request $request, string $businessId, string $documentId, WorkspaceBusinessAccess $access)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $this->authorizeBusiness($request, $workspaceId, $businessId, $access);
        $exists = DB::table('business_documents')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $documentId)->exists();
        abort_if(! $exists, 404);

        $needle = '"record_id":"'.$documentId.'"';
        $events = DB::table('audit_events')->where('workspace_id', $workspaceId)
            ->whereIn('event_type', [
                'BUSINESS_DOCUMENT_INTAKE_CREATED',
                'BUSINESS_DOCUMENT_EXTRACTION_COMPLETED',
                'BUSINESS_DOCUMENT_REVIEW_SAVED',
                'BUSINESS_DOCUMENT_REJECTED',
                'BUSINESS_DOCUMENT_RECORDED',
            ])
            ->where('metadata_json', 'like', '%'.$needle.'%')
            ->orderBy('created_at')->get([
                'id', 'actor_user_id', 'event_type', 'metadata_json', 'created_at',
            ])->map(static function ($event): array {
                return [
                    'id' => $event->id,
                    'actor_user_id' => $event->actor_user_id,
                    'event_type' => $event->event_type,
                    'metadata' => json_decode($event->metadata_json, true, 512, JSON_THROW_ON_ERROR),
                    'created_at' => $event->created_at,
                ];
            });

        return response()->json(['data' => $events]);
    }

    public function show(Request $request, string $businessId, string $documentId, WorkspaceBusinessAccess $access)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $this->authorizeBusiness($request, $workspaceId, $businessId, $access);
        $document = DB::table('business_documents')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $documentId)->first();
        abort_if($document === null, 404);

        return response()->json(['data' => $this->decodeDocument($document)]);
    }

    public function review(Request $request, string $businessId, string $documentId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $userId = (string) $request->user()->id;
        $this->authorizeBusiness($request, $workspaceId, $businessId, $access);
        $data = $request->validate([
            'document_type' => ['required', 'in:PURCHASE_INVOICE,SALES_INVOICE,EXPENSE_RECEIPT,OTHER'],
            'supplier_name' => ['nullable', 'string', 'max:200'],
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'invoice_date' => ['nullable', 'date_format:Y-m-d'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'subtotal' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'discount_total' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'tax_total' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'grand_total' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'line_items' => ['nullable', 'array', 'max:500'],
            'line_items.*.description' => ['required_with:line_items', 'string', 'max:200'],
            'line_items.*.quantity' => ['required_with:line_items', 'numeric', 'gt:0', 'decimal:0,4'],
            'line_items.*.unit' => ['nullable', 'string', 'max:32'],
            'line_items.*.rate' => ['required_with:line_items', 'numeric', 'min:0', 'decimal:0,4'],
            'line_items.*.tax_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'line_items.*.line_total' => ['required_with:line_items', 'numeric', 'min:0', 'decimal:0,2'],
        ]);
        $document = DB::table('business_documents')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $documentId)->first();
        abort_if($document === null, 404);
        abort_unless(in_array($document->status, ['NEEDS_REVIEW', 'REJECTED'], true), 409, 'This document is no longer editable.');

        $errors = $this->validateArithmetic($data);
        if (empty($data['supplier_name']) || empty($data['invoice_number']) || empty($data['invoice_date'])
            || empty($data['currency']) || ! isset($data['subtotal'], $data['tax_total'], $data['grand_total'])) {
            $errors[] = ['code' => 'MISSING_REQUIRED_DOCUMENT_FIELDS'];
        }
        if (empty($data['line_items'])) {
            $errors[] = ['code' => 'MISSING_LINE_ITEMS'];
        }
        if (! in_array($data['document_type'], ['PURCHASE_INVOICE', 'SALES_INVOICE', 'EXPENSE_RECEIPT'], true)) {
            $errors[] = ['code' => 'UNSUPPORTED_OPERATIONAL_DOCUMENT_TYPE'];
        }
        $duplicateDocumentId = null;
        $supplier = mb_strtolower(trim((string) ($data['supplier_name'] ?? '')));
        $invoice = mb_strtolower(trim((string) ($data['invoice_number'] ?? '')));
        if ($supplier !== '' && $invoice !== '') {
            $duplicate = DB::table('business_documents')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', '<>', $documentId)
                ->where('document_type', $data['document_type'] ?? 'UNKNOWN')
                ->whereRaw('LOWER(TRIM(supplier_name)) = ?', [$supplier])
                ->whereRaw('LOWER(TRIM(invoice_number)) = ?', [$invoice])->first();
            if ($duplicate) {
                $duplicateDocumentId = $duplicate->id;
                $errors[] = ['code' => 'POSSIBLE_DUPLICATE_INVOICE', 'duplicate_document_id' => $duplicate->id];
            }
        }

        DB::transaction(function () use ($data, $errors, $duplicateDocumentId, $workspaceId, $businessId, $documentId, $userId, $audit): void {
            $lockedDocument = DB::table('business_documents')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $documentId)->lockForUpdate()->first();
            abort_if($lockedDocument === null, 404);
            abort_unless(in_array($lockedDocument->status, ['NEEDS_REVIEW', 'REJECTED'], true), 409, 'This document is no longer editable.');
            DB::table('business_documents')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $documentId)->update([
                    'document_type' => $data['document_type'],
                    'supplier_name' => $data['supplier_name'] ?? null,
                    'invoice_number' => $data['invoice_number'] ?? null,
                    'invoice_date' => $data['invoice_date'] ?? null,
                    'currency' => $data['currency'] ?? null,
                    'subtotal' => $data['subtotal'] ?? null,
                    'discount_total' => $data['discount_total'] ?? 0,
                    'tax_total' => $data['tax_total'] ?? null,
                    'grand_total' => $data['grand_total'] ?? null,
                    'line_items' => json_encode($data['line_items'] ?? [], JSON_THROW_ON_ERROR),
                    'validation_errors' => json_encode($errors, JSON_THROW_ON_ERROR),
                    'duplicate_of_id' => $duplicateDocumentId,
                    'review_version' => DB::raw('review_version + 1'),
                    'reviewed_by_user_id' => $userId, 'reviewed_at' => now(), 'updated_at' => now(),
                    'status' => 'NEEDS_REVIEW',
                ]);
            $audit->record('BUSINESS_DOCUMENT_REVIEW_SAVED', $workspaceId, $userId, [
                'record_id' => $documentId, 'validation_error_count' => count($errors),
            ]);
            $this->captureRevision($workspaceId, $businessId, $documentId, 'REVIEW_SAVED', $userId);
        });

        return response()->json(['data' => [
            'id' => $documentId, 'status' => 'NEEDS_REVIEW',
            'validation_errors' => $errors, 'review_version' => (int) $document->review_version + 1,
            'approval_allowed' => $errors === [],
        ]]);
    }

    public function approve(Request $request, string $businessId, string $documentId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $userId = (string) $request->user()->id;
        $this->authorizeBusiness($request, $workspaceId, $businessId, $access);

        $result = DB::transaction(function () use ($workspaceId, $businessId, $documentId, $userId, $audit) {
            $document = DB::table('business_documents')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $documentId)->lockForUpdate()->first();
            abort_if($document === null, 404);
            $existing = DB::table('business_document_records')->where('workspace_id', $workspaceId)
                ->where('document_id', $documentId)->first();
            if ($existing) {
                $transaction = DB::table('business_transactions')->where('workspace_id', $workspaceId)->where('source_document_id', $documentId)->first();
                return ['record_id' => $existing->id, 'transaction_id' => $transaction?->id, 'already_recorded' => true];
            }
            abort_unless($document->status === 'NEEDS_REVIEW', 409, 'Only a reviewed document can be approved.');
            abort_if($document->reviewed_at === null, 422, 'A human review must be saved before approval.');
            abort_if($document->duplicate_of_id !== null, 422, 'Resolve the duplicate invoice before approval.');
            $errors = json_decode($document->validation_errors ?: '[]', true, 512, JSON_THROW_ON_ERROR);
            abort_if($errors !== [], 422, 'Resolve all validation errors before approval.');
            abort_if(
                ! $document->supplier_name || ! $document->invoice_number || ! $document->invoice_date
                || ! $document->currency || $document->subtotal === null || $document->tax_total === null
                || $document->grand_total === null,
                422,
                'Supplier, invoice number, date, currency and totals are required.'
            );
            $lines = json_decode($document->line_items ?: '[]', true, 512, JSON_THROW_ON_ERROR);
            abort_if(count($lines) === 0, 422, 'At least one reviewed line item is required.');

            abort_unless(in_array($document->document_type, ['PURCHASE_INVOICE', 'SALES_INVOICE', 'EXPENSE_RECEIPT'], true), 422, 'Only purchase, sales and expense documents can be recorded as operational transactions.');

            // A recorded invoice/receipt is a financial source transaction only.
            // It does not receive stock or fulfil a sale; those require separate
            // goods-receipt and fulfilment workflows with their own evidence.
            $transactionId = (string) Str::uuid();
            $transactionType = match ($document->document_type) {
                'PURCHASE_INVOICE' => 'PURCHASE',
                'SALES_INVOICE' => 'SALE',
                'EXPENSE_RECEIPT' => 'EXPENSE',
            };
            DB::table('business_transactions')->insert([
                'id' => $transactionId, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                'source_document_id' => $documentId, 'transaction_type' => $transactionType,
                'counterparty_name' => $document->supplier_name, 'invoice_number' => $document->invoice_number,
                'transaction_date' => $document->invoice_date, 'currency' => $document->currency,
                'subtotal' => $document->subtotal, 'discount_total' => $document->discount_total,
                'tax_total' => $document->tax_total, 'grand_total' => $document->grand_total,
                'status' => 'RECORDED', 'created_by_user_id' => $userId, 'created_at' => now(),
            ]);
            foreach ($lines as $index => $line) {
                DB::table('business_transaction_lines')->insert([
                    'id' => (string) Str::uuid(), 'workspace_id' => $workspaceId,
                    'transaction_id' => $transactionId, 'line_number' => $index + 1,
                    'description' => $line['description'], 'quantity' => $line['quantity'],
                    'unit' => $line['unit'] ?? null, 'rate' => $line['rate'],
                    'tax_amount' => $line['tax_amount'] ?? '0.00', 'line_total' => $line['line_total'],
                    'created_at' => now(),
                ]);
            }

            $recordId = (string) Str::uuid();
            $snapshot = [
                'document_id' => $documentId, 'document_type' => $document->document_type,
                'supplier_name' => $document->supplier_name, 'invoice_number' => $document->invoice_number,
                'invoice_date' => $document->invoice_date, 'currency' => $document->currency,
                'subtotal' => $document->subtotal, 'discount_total' => $document->discount_total,
                'tax_total' => $document->tax_total, 'grand_total' => $document->grand_total,
                'line_items' => $lines, 'source_file_id' => $document->source_file_id,
                'review_version' => $document->review_version,
            ];
            DB::table('business_document_records')->insert([
                'id' => $recordId, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                'document_id' => $documentId, 'record_type' => $document->document_type,
                'record_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'created_by_user_id' => $userId, 'created_at' => now(),
            ]);
            DB::table('business_documents')->where('workspace_id', $workspaceId)->where('id', $documentId)
                ->update(['status' => 'RECORDED', 'updated_at' => now()]);
            $audit->record('BUSINESS_DOCUMENT_RECORDED', $workspaceId, $userId, [
                'record_id' => $documentId, 'business_record_id' => $recordId, 'business_transaction_id' => $transactionId,
            ]);
            $this->captureRevision($workspaceId, $businessId, $documentId, 'RECORDED', $userId);

            return ['record_id' => $recordId, 'transaction_id' => $transactionId, 'already_recorded' => false];
        });

        return response()->json(['data' => $result], $result['already_recorded'] ? 200 : 201);
    }

    public function reject(Request $request, string $businessId, string $documentId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $userId = (string) $request->user()->id;
        $this->authorizeBusiness($request, $workspaceId, $businessId, $access);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        DB::transaction(function () use ($workspaceId, $businessId, $documentId, $userId, $data, $audit): void {
            $document = DB::table('business_documents')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $documentId)->lockForUpdate()->first();
            abort_if($document === null, 404);
            abort_unless(in_array($document->status, ['NEEDS_REVIEW', 'REJECTED'], true), 409, 'The document cannot be rejected in its current state.');
            DB::table('business_documents')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $documentId)->update([
                    'status' => 'REJECTED', 'rejection_reason' => $data['reason'],
                    'rejected_by_user_id' => $userId, 'rejected_at' => now(), 'updated_at' => now(),
                ]);
            $audit->record('BUSINESS_DOCUMENT_REJECTED', $workspaceId, $userId, ['record_id' => $documentId]);
            $this->captureRevision($workspaceId, $businessId, $documentId, 'REJECTED', $userId);
        });

        return response()->json(['data' => ['id' => $documentId, 'status' => 'REJECTED']]);
    }

    public function transactions(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $this->authorizeBusiness($request, $workspaceId, $businessId, $access);
        $filters = $request->validate([
            'type' => ['sometimes', 'in:PURCHASE,SALE,EXPENSE'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = DB::table('business_transactions')
            ->where('workspace_id', $workspaceId)->where('business_id', $businessId);
        if (isset($filters['type'])) {
            $query->where('transaction_type', $filters['type']);
        }
        if (isset($filters['from'])) {
            $query->whereDate('transaction_date', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->whereDate('transaction_date', '<=', $filters['to']);
        }
        $transactions = $query->orderByDesc('transaction_date')->orderByDesc('created_at')
            ->paginate((int) ($filters['per_page'] ?? 25));
        $ids = collect($transactions->items())->pluck('id')->all();
        $lines = $ids === [] ? collect() : DB::table('business_transaction_lines')
            ->where('workspace_id', $workspaceId)->whereIn('transaction_id', $ids)
            ->orderBy('line_number')->get()->groupBy('transaction_id');

        $transactions->getCollection()->transform(static function ($transaction) use ($lines): array {
            return [
                'id' => $transaction->id,
                'transaction_type' => $transaction->transaction_type,
                'counterparty_name' => $transaction->counterparty_name,
                'invoice_number' => $transaction->invoice_number,
                'transaction_date' => $transaction->transaction_date,
                'currency' => $transaction->currency,
                'subtotal' => $transaction->subtotal,
                'discount_total' => $transaction->discount_total,
                'tax_total' => $transaction->tax_total,
                'grand_total' => $transaction->grand_total,
                'status' => $transaction->status,
                'source_document_id' => $transaction->source_document_id,
                'lines' => ($lines->get($transaction->id) ?? collect())->map(static fn ($line): array => [
                    'line_number' => (int) $line->line_number,
                    'description' => $line->description,
                    'quantity' => $line->quantity,
                    'unit' => $line->unit,
                    'rate' => $line->rate,
                    'tax_amount' => $line->tax_amount,
                    'line_total' => $line->line_total,
                ])->values()->all(),
            ];
        });

        return response()->json($transactions);
    }

    public function revisions(Request $request, string $businessId, string $documentId, WorkspaceBusinessAccess $access)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $this->authorizeBusiness($request, $workspaceId, $businessId, $access);
        abort_unless(DB::table('business_documents')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $documentId)->exists(), 404);

        $revisions = DB::table('business_document_revisions')
            ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->where('document_id', $documentId)->orderBy('revision_number')
            ->get(['id', 'revision_number', 'event_type', 'snapshot', 'actor_user_id', 'created_at'])
            ->map(static function ($revision): array {
                return [
                    'id' => $revision->id,
                    'revision_number' => (int) $revision->revision_number,
                    'event_type' => $revision->event_type,
                    'snapshot' => json_decode($revision->snapshot, true, 512, JSON_THROW_ON_ERROR),
                    'actor_user_id' => $revision->actor_user_id,
                    'created_at' => $revision->created_at,
                ];
            });

        return response()->json(['data' => $revisions]);
    }

    private function captureRevision(string $workspaceId, string $businessId, string $documentId, string $eventType, ?string $actorUserId): void
    {
        $document = DB::table('business_documents')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $documentId)->lockForUpdate()->first();
        if ($document === null) {
            throw new \RuntimeException('Cannot capture a revision for a missing business document.');
        }

        $revisionNumber = ((int) DB::table('business_document_revisions')
            ->where('workspace_id', $workspaceId)->where('document_id', $documentId)
            ->max('revision_number')) + 1;
        $snapshot = [
            'document_id' => $documentId,
            'document_type' => $document->document_type,
            'source_format' => $document->source_format,
            'status' => $document->status,
            'supplier_name' => $document->supplier_name,
            'invoice_number' => $document->invoice_number,
            'invoice_date' => $document->invoice_date,
            'currency' => $document->currency,
            'subtotal' => $document->subtotal,
            'discount_total' => $document->discount_total,
            'tax_total' => $document->tax_total,
            'grand_total' => $document->grand_total,
            'line_items' => json_decode($document->line_items ?: '[]', true, 512, JSON_THROW_ON_ERROR),
            'extraction_payload' => json_decode($document->extraction_payload ?: '{}', true, 512, JSON_THROW_ON_ERROR),
            'validation_errors' => json_decode($document->validation_errors ?: '[]', true, 512, JSON_THROW_ON_ERROR),
            'review_version' => (int) $document->review_version,
            'rejection_reason' => $document->rejection_reason,
        ];

        DB::table('business_document_revisions')->insert([
            'id' => (string) Str::uuid(),
            'workspace_id' => $workspaceId,
            'business_id' => $businessId,
            'document_id' => $documentId,
            'revision_number' => $revisionNumber,
            'event_type' => $eventType,
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'actor_user_id' => $actorUserId,
            'created_at' => now(),
        ]);
    }

    private function authorizeBusiness(Request $request, string $workspaceId, string $businessId, WorkspaceBusinessAccess $access): void
    {
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($access->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)->where('id', $businessId)->exists(), 404);
    }

    private function decodeDocument(object $document): array
    {
        $data = (array) $document;
        foreach (['line_items', 'extraction_payload', 'validation_errors'] as $key) {
            $data[$key] = json_decode($data[$key] ?: ($key === 'line_items' || $key === 'validation_errors' ? '[]' : '{}'), true, 512, JSON_THROW_ON_ERROR);
        }

        return $data;
    }

    private function validateArithmetic(array $data): array
    {
        $errors = [];
        $lines = $data['line_items'] ?? [];
        $lineTotal = BigDecimal::zero();
        $lineTax = BigDecimal::zero();
        foreach ($lines as $index => $line) {
            $expected = BigDecimal::of((string) $line['quantity'])
                ->multipliedBy((string) $line['rate'])
                ->toScale(2, RoundingMode::HALF_UP);
            $actual = BigDecimal::of((string) $line['line_total'])->toScale(2, RoundingMode::HALF_UP);
            if (! $expected->isEqualTo($actual)) {
                $errors[] = ['code' => 'LINE_TOTAL_MISMATCH', 'line' => $index + 1];
            }
            $lineTotal = $lineTotal->plus($actual);
            $lineTax = $lineTax->plus(BigDecimal::of((string) ($line['tax_amount'] ?? '0'))->toScale(2, RoundingMode::HALF_UP));
        }
        if (isset($data['subtotal']) && $lines !== []) {
            $subtotal = BigDecimal::of((string) $data['subtotal'])->toScale(2, RoundingMode::HALF_UP);
            if (! $lineTotal->isEqualTo($subtotal)) {
                $errors[] = ['code' => 'SUBTOTAL_MISMATCH'];
            }
        }
        if (isset($data['tax_total']) && $lines !== []) {
            $taxTotal = BigDecimal::of((string) $data['tax_total'])->toScale(2, RoundingMode::HALF_UP);
            if (! $lineTax->isEqualTo($taxTotal)) {
                $errors[] = ['code' => 'TAX_TOTAL_MISMATCH'];
            }
        }
        if (isset($data['subtotal'], $data['discount_total'], $data['tax_total'], $data['grand_total'])) {
            $expectedGrand = BigDecimal::of((string) $data['subtotal'])
                ->minus((string) ($data['discount_total'] ?? '0'))
                ->plus((string) $data['tax_total'])
                ->toScale(2, RoundingMode::HALF_UP);
            $grandTotal = BigDecimal::of((string) $data['grand_total'])->toScale(2, RoundingMode::HALF_UP);
            if (! $expectedGrand->isEqualTo($grandTotal)) {
                $errors[] = ['code' => 'GRAND_TOTAL_MISMATCH'];
            }
        }

        return $errors;
    }
}
