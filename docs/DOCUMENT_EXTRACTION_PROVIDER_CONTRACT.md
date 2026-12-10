# ProfitLens document extraction provider contract

Status: adapter implemented; no provider is selected or enabled by default.

## Security and approval boundary

- The adapter is disabled unless `DOCUMENT_EXTRACTION_ENABLED=true` and an endpoint plus token are supplied through the API environment.
- Production endpoints must use HTTPS. Provider credentials are server-side only and must never be sent to web or Android clients.
- Enabling the adapter sends the original uploaded document to the configured provider. The business owner/operator must approve the provider, region, retention, subprocessors and data-processing terms before enabling it for real customer data.
- Provider output is untrusted. It is schema-validated, stored as an unverified extraction, and always remains in `NEEDS_REVIEW`.
- Low confidence, arithmetic errors and duplicate candidates must be visible to the reviewer. No extraction result can approve a document or post financial/inventory records.
- Provider request/response bodies and source document contents are not written to application logs.

## HTTP request

The API sends a multipart POST to the configured endpoint with:
- `file`: original document bytes
- `schema_version`: `profitlens.invoice.v1`
- `source_format`: IMAGE, PDF, CSV, XLS or XLSX

The API uses a bearer token configured in `DOCUMENT_EXTRACTION_TOKEN` and the timeout configured in `DOCUMENT_EXTRACTION_TIMEOUT`.

## Required response

Return HTTP 2xx and JSON shaped as:

```json
{
  "data": {
    "document_type": "PURCHASE_INVOICE",
    "supplier_name": "Supplier name",
    "invoice_number": "INV-100",
    "invoice_date": "2026-12-10",
    "currency": "INR",
    "subtotal": "100.00",
    "discount_total": "0.00",
    "tax_total": "18.00",
    "grand_total": "118.00",
    "line_items": [
      {
        "description": "Item",
        "quantity": "2.0000",
        "unit": "EA",
        "rate": "50.0000",
        "tax_amount": "18.00",
        "line_total": "100.00"
      }
    ],
    "field_confidence": {
      "supplier_name": 0.98,
      "invoice_number": 0.95
    },
    "source_references": {
      "supplier_name": {
        "page": 1,
        "region": [0.1, 0.2, 0.3, 0.1]
      }
    }
  }
}
```

Use null for unreadable or uncertain values; do not invent totals, dates, supplier identities or line items. Confidence values must be between 0 and 1. Source references should identify page and region where the provider supports it.

## Current limitation

This is a provider-neutral HTTP contract, not a working OCR subscription. The endpoint, credentials and representative sample bills are still required. CSV/XLS/XLSX deterministic parsing and native PDF/image preview remain separate ingestion tasks.
