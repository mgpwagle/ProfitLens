<?php

namespace App\Services;

use RuntimeException;

class CsvInvoiceParser
{
    /**
     * Deterministic invoice-row CSV mapper. It never evaluates formulas or executes
     * spreadsheet content; the resulting values remain unverified until approval.
     *
     * @return array<string, mixed>
     */
    public function extract(string $contents): array
    {
        if ($contents === '' || strlen($contents) > 20 * 1024 * 1024) {
            throw new RuntimeException('CSV source is empty or exceeds the parser size limit.');
        }

        $stream = fopen('php://temp', 'r+');
        if (! is_resource($stream)) {
            throw new RuntimeException('CSV parser could not allocate a temporary stream.');
        }

        try {
            fwrite($stream, $contents);
            rewind($stream);
            $header = fgetcsv($stream, null, ',', '"', '');
            if (! is_array($header) || $header === [null]) {
                throw new RuntimeException('CSV header row is missing.');
            }
            if (isset($header[0])) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]) ?? (string) $header[0];
            }

            $columns = [];
            foreach ($header as $index => $value) {
                $key = strtolower(trim((string) $value));
                $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? '';
                $key = trim($key, '_');
                if ($key === '' || in_array($key, $columns, true)) {
                    throw new RuntimeException('CSV headers must be non-empty and unique.');
                }
                $columns[$index] = $key;
            }
            if (count($columns) > 100) {
                throw new RuntimeException('CSV contains too many columns.');
            }

            $aliases = [
                'document_type' => ['document_type', 'bill_type', 'invoice_type', 'type'],
                'supplier_name' => ['supplier_name', 'supplier', 'vendor', 'vendor_name', 'seller', 'seller_name'],
                'invoice_number' => ['invoice_number', 'invoice_no', 'bill_no', 'bill_number', 'reference'],
                'invoice_date' => ['invoice_date', 'bill_date', 'date', 'document_date'],
                'currency' => ['currency', 'currency_code'],
                'subtotal' => ['subtotal', 'sub_total', 'taxable_value', 'taxable_amount'],
                'discount_total' => ['discount_total', 'discount', 'discount_amount'],
                'tax_total' => ['tax_total', 'total_tax', 'gst_total', 'vat_total'],
                'grand_total' => ['grand_total', 'invoice_total', 'bill_total', 'net_payable', 'total_amount'],
                'description' => ['description', 'item', 'item_name', 'product', 'product_name', 'particulars'],
                'quantity' => ['quantity', 'qty', 'units'],
                'unit' => ['unit', 'uom', 'unit_of_measure'],
                'rate' => ['rate', 'unit_rate', 'unit_price', 'price'],
                'tax_amount' => ['tax_amount', 'line_tax', 'gst_amount', 'vat_amount'],
                'line_total' => ['line_total', 'amount', 'line_amount', 'total'],
            ];
            $map = [];
            foreach ($aliases as $field => $names) {
                foreach ($columns as $index => $column) {
                    if (in_array($column, $names, true)) {
                        $map[$field] = $index;
                        break;
                    }
                }
            }
            foreach (['description', 'quantity', 'rate', 'line_total'] as $required) {
                if (! array_key_exists($required, $map)) {
                    throw new RuntimeException('CSV is missing a required invoice column: '.$required.'.');
                }
            }

            $lineItems = [];
            $lineSources = [];
            $headerValues = [];
            $rowNumber = 1;
            while (($values = fgetcsv($stream, null, ',', '"', '')) !== false) {
                $rowNumber++;
                if ($values === [null] || (count($values) === 1 && trim((string) $values[0]) === '')) {
                    continue;
                }
                if (count($lineItems) >= 500) {
                    throw new RuntimeException('CSV exceeds the 500 line-item extraction limit.');
                }
                if (count($values) > count($columns)) {
                    throw new RuntimeException('CSV row '.$rowNumber.' has more values than the header.');
                }
                $row = [];
                foreach ($columns as $index => $column) {
                    $row[$column] = trim((string) ($values[$index] ?? ''));
                }

                foreach (['document_type', 'supplier_name', 'invoice_number', 'invoice_date', 'currency', 'subtotal', 'discount_total', 'tax_total', 'grand_total'] as $field) {
                    if (isset($map[$field]) && ! isset($headerValues[$field]) && ($row[$columns[$map[$field]]] ?? '') !== '') {
                        $headerValues[$field] = $row[$columns[$map[$field]]];
                    }
                }

                $description = trim((string) ($values[$map['description']] ?? ''));
                if ($description === '') {
                    throw new RuntimeException('CSV row '.$rowNumber.' has no line-item description.');
                }
                $lineItems[] = [
                    'description' => mb_substr($description, 0, 200),
                    'quantity' => $this->decimal((string) ($values[$map['quantity']] ?? ''), $rowNumber, 'quantity', 4),
                    'unit' => isset($map['unit']) && ($values[$map['unit']] ?? '') !== '' ? mb_substr(trim((string) $values[$map['unit']]), 0, 32) : null,
                    'rate' => $this->decimal((string) ($values[$map['rate']] ?? ''), $rowNumber, 'rate', 4),
                    'tax_amount' => isset($map['tax_amount']) && trim((string) ($values[$map['tax_amount']] ?? '')) !== ''
                        ? $this->decimal((string) $values[$map['tax_amount']], $rowNumber, 'tax_amount', 2) : null,
                    'line_total' => $this->decimal((string) ($values[$map['line_total']] ?? ''), $rowNumber, 'line_total', 2),
                ];
                $lineSources[] = ['row' => $rowNumber];
            }
            if ($lineItems === []) {
                throw new RuntimeException('CSV does not contain any invoice line items.');
            }

            $date = $this->date($headerValues['invoice_date'] ?? null);
            $confidence = [];
            foreach (array_keys($headerValues) as $field) {
                $confidence[$field] = 1.0;
            }
            foreach (['description', 'quantity', 'rate', 'line_total'] as $field) {
                $confidence['line_items.'.$field] = 1.0;
            }

            return [
                'document_type' => $this->documentType($headerValues['document_type'] ?? null),
                'supplier_name' => isset($headerValues['supplier_name']) ? mb_substr($headerValues['supplier_name'], 0, 200) : null,
                'invoice_number' => isset($headerValues['invoice_number']) ? mb_substr($headerValues['invoice_number'], 0, 100) : null,
                'invoice_date' => $date,
                'currency' => isset($headerValues['currency']) ? strtoupper($headerValues['currency']) : null,
                'subtotal' => $this->optionalMoney($headerValues['subtotal'] ?? null, 'subtotal'),
                'discount_total' => $this->optionalMoney($headerValues['discount_total'] ?? null, 'discount_total') ?? '0.00',
                'tax_total' => $this->optionalMoney($headerValues['tax_total'] ?? null, 'tax_total'),
                'grand_total' => $this->optionalMoney($headerValues['grand_total'] ?? null, 'grand_total'),
                'line_items' => $lineItems,
                'field_confidence' => $confidence,
                'source_references' => [
                    'line_items' => $lineSources,
                ],
            ];
        } finally {
            fclose($stream);
        }
    }

    private function decimal(string $value, int $row, string $field, int $scale): string
    {
        $normalized = str_replace([',', ' ', '₹', '$', '€', '£'], '', trim($value));
        if (! preg_match('/^\d+(?:\.\d{1,'.$scale.'})?$/', $normalized)) {
            throw new RuntimeException('CSV row '.$row.' has an invalid '.$field.' value.');
        }

        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');
        $whole = ltrim($whole, '0');
        $whole = $whole === '' ? '0' : $whole;

        return $whole.'.'.str_pad($fraction, $scale, '0');
    }

    private function optionalMoney(?string $value, string $field): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return $this->decimal($value, 1, $field, 2);
    }

    private function date(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        foreach (['!Y-m-d', '!d/m/Y', '!d-m-Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, trim($value));
            if ($date && $date->format(substr($format, 1)) === trim($value)) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function documentType(?string $value): string
    {
        $normalized = strtolower(trim((string) $value));
        if (str_contains($normalized, 'sale') || str_contains($normalized, 'customer')) {
            return 'SALES_INVOICE';
        }
        if (str_contains($normalized, 'expense') || str_contains($normalized, 'receipt')) {
            return 'EXPENSE_RECEIPT';
        }
        if (str_contains($normalized, 'purchase') || str_contains($normalized, 'vendor') || str_contains($normalized, 'supplier')) {
            return 'PURCHASE_INVOICE';
        }

        return 'OTHER';
    }
}
