# Catalogue and Supplier Price API Contract v1

**Status:** Implemented foundation; latest combined API/client CI pending.  
**Scope:** Workspace units, business products and aliases, suppliers/customers, confirmed unit conversions, manual supplier price observations and CSV row provenance.  
**Not a production sign-off:** Purchase invoice extraction, goods receipt, inventory ledger, landed cost, FX, subscription entitlements and full F2 acceptance remain open.

## Security envelope

All endpoints are under `/api/v1`, require an authenticated API token and an active `X-Workspace-ID` context. Business routes require the explicit `business.read` or `business.manage` permission and validate the business belongs to the active workspace. All writes lock the active workspace and relevant business rows in a transaction and emit audit events.

## Workspace units

- `GET /workspace/units` — list active workspace unit master records.
- `POST /workspace/units` — create `unit_code`, `display_name`, and `dimension_key`.

Allowed dimensions: `COUNT`, `MASS`, `VOLUME`, `LENGTH`, `AREA`, `TIME`, `OTHER`. Unit codes are uppercase and unique per workspace.

## Products and aliases

- `GET /workspace/businesses/{businessId}/products`
- `POST /workspace/businesses/{businessId}/products` — optional SKU, product name and workspace unit as base unit.
- `POST /workspace/businesses/{businessId}/products/{productId}/aliases` — add a manually confirmed alternate bill/supplier name.

SKU uniqueness is scoped to business. Alias normalization collapses whitespace and lowercases; an alias cannot map to multiple products within a business. Ambiguous matches are not auto-merged.

## Supplier and customer masters

- `GET|POST /workspace/businesses/{businessId}/suppliers`
- `GET|POST /workspace/businesses/{businessId}/customers`

The first release stores business code and display name only. Customer/supplier personal contact fields are intentionally absent pending a privacy/data-retention decision.

## Confirmed unit conversions

- `GET /workspace/businesses/{businessId}/products/{productId}/unit-conversions`
- `POST /workspace/businesses/{businessId}/products/{productId}/unit-conversions`
- `POST /workspace/businesses/{businessId}/products/{productId}/unit-conversions/{conversionId}/revoke`

Request fields: `from_unit_id`, `to_unit_id`, `conversion_factor` (positive decimal string, maximum 8 fractional digits).

Meaning: **one source unit equals conversion_factor target units** (e.g. one case equals twelve each). Both units must be in the workspace and share the same measurement dimension. A confirmed pair cannot be overwritten. Revoke preserves the old record and permits an audited replacement. No AI inference or automatic conversion is permitted.

## Supplier price observations and history

- `POST /workspace/businesses/{businessId}/products/{productId}/supplier-prices`
- `GET /workspace/businesses/{businessId}/products/{productId}/supplier-prices`

Required fields:
- `supplier_id`, `unit_id`
- `quoted_price` — gross per-unit price as a positive decimal string, maximum 4 fractional digits
- `quantity` — optional positive decimal string (defaults to 1), retained as source context
- `discount_per_unit` — optional non-negative decimal string (defaults to 0); must be lower than gross quoted unit price
- `currency` — must equal workspace base currency; no FX conversion is applied
- `tax_inclusive` — explicit boolean; tax-inclusive and tax-exclusive observations are never mixed
- `observed_at` — date/time; server allows at most five minutes of client clock skew into the future

Optional source evidence:
- `source_file_id` — AVAILABLE CSV file in the same workspace and either the same business or a workspace-level file accessible to the owner/admin
- `source_row_number` — 1-based CSV row number, required whenever a source file is attached

A source file must be CSV and cannot be deleted while retained supplier-price observations reference it. Source file and row are manually selected provenance; the current implementation does not extract invoice lines automatically.

Price observations are append-only. An exact request fingerprint (including normalized decimal, observation timestamp, tax basis and optional source row) makes duplicate submissions idempotent.

### History response semantics

- `prices`: last 500 observations, newest first, including source file name/row when supplied.
- `normalization_state`: `NORMALIZED` when quote unit is product base unit or a confirmed conversion exists; otherwise `UNIT_CONVERSION_REQUIRED`.
- `normalized_unit_price`: (gross quoted unit price − per-unit discount) divided by confirmed number of base units in the quoted unit; null when conversion is missing.
- `lowest_by_tax_basis`: lowest **latest observation per supplier** for each tax basis, not the lowest historical price.
- `supplier_trends`: previous/latest normalized net price and percentage change per supplier/tax basis where at least two observations exist.
- `supplier_trends`: previous/latest normalized price and percentage change per supplier and tax basis where at least two observations exist.
- `outlier_flags`: median absolute deviation (3× MAD) flags, evaluated separately by tax basis only when at least five comparable suppliers exist in that basis. Otherwise `outlier_status=INSUFFICIENT_DATA`.
- `fx_conversion_applied=false`; no FX assumptions are hidden.

## Invariants and current limitations

- Tenant/business checks apply to list, create, history, source-file reference and delete-protection paths.
- Unit conversions require same measurement dimension and explicit confirmation.
- Financial values remain decimal strings at API boundaries; comparison SQL uses DECIMAL arithmetic.
- Manual price observations are not purchase invoices, goods receipts or stock movements.
- No quantity/pack-size purchase history, discounts, freight, landed-cost calculation, invoice-line extraction, supplier review notes/status, F2 feature entitlement or full F2 acceptance is implemented yet.
- The API is a foundation slice, not a claim of production readiness or measured 100k-user capacity.
