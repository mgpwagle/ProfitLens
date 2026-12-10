<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class DocumentExtractionService
{
    /**
     * Provider-neutral multipart contract. The configured endpoint must return
     * { "data": { ...invoice.v1 fields... } }; all output remains untrusted.
     *
     * @return array<string, mixed>
     */
    public function extract(string $contents, string $fileName, string $mimeType, string $sourceFormat): array
    {
        $endpoint = (string) config('document_extraction.endpoint', '');
        $token = (string) config('document_extraction.token', '');
        if (! config('document_extraction.enabled', false) || $endpoint === '' || $token === '') {
            throw new RuntimeException('Document extraction provider is not configured.');
        }
        if (app()->environment('production') && ! str_starts_with(strtolower($endpoint), 'https://')) {
            throw new RuntimeException('Document extraction endpoint must use HTTPS in production.');
        }

        try {
            $response = Http::acceptJson()
                ->withToken($token)
                ->timeout((int) config('document_extraction.timeout', 90))
                ->attach('file', $contents, $fileName, ['Content-Type' => $mimeType])
                ->post($endpoint, [
                    'schema_version' => 'profitlens.invoice.v1',
                    'source_format' => $sourceFormat,
                    'instructions' => 'Extract only visible values. Return null for uncertain fields. Never infer missing financial values. Include confidence from 0 to 1 and page/region references when available.',
                ]);
        } catch (\Throwable $exception) {
            throw new RuntimeException('Document extraction provider request failed.', 0, $exception);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Document extraction provider returned an unsuccessful response.');
        }

        $payload = $response->json('data');
        if (! is_array($payload)) {
            throw new RuntimeException('Document extraction provider response did not match the required schema.');
        }

        $validator = Validator::make($payload, [
            'document_type' => ['nullable', 'in:PURCHASE_INVOICE,SALES_INVOICE,EXPENSE_RECEIPT,OTHER'],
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
            'field_confidence' => ['nullable', 'array'],
            'field_confidence.*' => ['numeric', 'between:0,1'],
            'source_references' => ['nullable', 'array'],
        ]);
        if ($validator->fails()) {
            throw new RuntimeException('Document extraction provider returned invalid or unsafe field values.');
        }

        return $validator->validated();
    }
}
