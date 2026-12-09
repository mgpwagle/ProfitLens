# G2 Logical Data Model

Status: Draft logical model, not final migrations.

## Entity relationships
- User belongs to many Workspaces through WorkspaceMembership; each membership has role and status.
- Workspace owns one or more Business profiles (cardinality requires owner confirmation); Business owns Branches.
- Workspace owns Subscription, Documents, AuditEvents, IdempotencyRecords and InsightSnapshots.
- Document has immutable DocumentVersions; each version has ExtractionFields with confidence and source page/line/bounding-box provenance. ReviewDecisions refer to the exact version reviewed.
- Business owns Products, ProductAliases, Units/UnitConversions, Suppliers and Customers.
- Document may support Purchase, Sale or Expense records. Purchase has PurchaseLines; Sale has SaleLines.
- Product and Branch have InventoryMovements. Each movement refers to a source line, count, transfer, return or approved adjustment.
- Payments/Receipts have many PaymentAllocations. BankLines are matched to payment records through reviewed matches.
- AuditEvents and OutboxEvents record state transitions and reliable asynchronous dispatch.

## Core entities and required fields
| Entity | Key fields / constraints |
|---|---|
| User | id, normalized unique email, password hash, status, verified_at |
| Workspace | id, display name, status |
| WorkspaceMembership | workspace_id, user_id, role_id, status; unique workspace/user |
| Business | workspace_id, trading/legal names, type, industry, country, currency, timezone, financial-year start |
| Branch | business_id, code, name, address, status; unique business/code |
| Document | workspace_id, branch_id nullable, type, storage key, verified MIME, bytes, SHA-256, status, uploader |
| DocumentVersion | document_id, version, extractor/provider, schema version, state |
| ExtractionField | version_id, field, proposed/normalized value, confidence, source locator, validation state |
| ReviewDecision | document/version, actor, decision, corrections, reason, timestamp |
| Product | business_id, SKU, canonical name, category, base unit, active |
| ProductAlias | product, normalized alias, optional supplier scope |
| UnitConversion | source unit, target unit, confirmed factor, confirmer and timestamp |
| Purchase/Sale | source document, counterparty, date, currency, status |
| PurchaseLine/SaleLine | product, quantity, unit, unit price, tax, discount, source locator |
| InventoryMovement | workspace/business/branch/product, signed quantity, unit, type, effective date, source, reversal reference, actor |
| StockCountSession/Line | branch, status, system snapshot, physical count, variance, approval and movement link |
| Payment/Receipt | direction, amount minor units, currency, date, account, method, evidence |
| PaymentAllocation | payment, target document, amount; transactional outstanding-balance constraint |
| BankLine | account, statement source, date, amount, reference, match state |
| Expense | category, amount, tax, date, source; paid only if linked to payment |
| AuditEvent | workspace, actor, action, entity, safe before/after diff, correlation id, timestamp |
| IdempotencyRecord | workspace, actor, key, operation, request hash, result; unique scoped key |
| OutboxEvent | event id, aggregate, payload version, published status, attempts |
| InsightSnapshot | workspace/branch scope, feature, period, metric version, coverage, evidence refs |

## Database constraints
- Tenant-owned records carry workspace_id directly or derive through a non-ambiguous parent. Use composite constraints to prevent cross-workspace references.
- Money uses BIGINT minor units plus ISO currency; never FLOAT/DOUBLE. Quantities and unit costs use DECIMAL with precision selected from real examples.
- Store timestamps UTC; use business timezone for grouping.
- Posted source records and movements are immutable; drafts/extraction proposals are versioned.
- Index workspace + branch + date + status access patterns; validate query plans under representative volume.
- Soft delete alone is not a retention/deletion policy.

## Lifecycle
Original file → immutable metadata/hash → extraction version → deterministic validation → human review → posted business record → ledger movements → insight snapshot/evidence. Reprocessing creates a new extraction version and cannot silently mutate posted records.

## Decisions required
Confirm workspace/business cardinality, multi-currency MVP, branch stock policy, decimal precision, tax/landed-cost policy, retention/legal holds, customer/staff PII and optional batch/lot/expiry scope.


## G2 remediation — physical schema companion
G2_MYSQL_SCHEMA_CONTRACT_v1.sql is the companion relational contract for the core identity, workspace/business/branch, document/blob, purchase/sales, goods receipt, inventory movement, receivable/payable, payment allocation, idempotency, outbox/inbox and audit entities. It replaces unsafe polymorphic allocation and stock-source references with typed foreign keys and workspace composite constraints. The SQL is not executable evidence until run on MySQL 8 and reconciled with every logical entity, relationship, deletion policy and index.


## G2 schema v3 additions
The consolidated MySQL draft now includes customers and aliases, expenses/categories, supplier returns/lines, subscriptions/items, entitlements, usage events, user sessions, refresh-token families, MFA secrets/recovery codes, password reset/email change requests, document review revisions/extraction fields, credit-note allocations, chargebacks, opening stock lines, inventory projection state, in-transit inventory and transfer disposition rows. These tables are design DDL in the canonical file; the MySQL CI workflow is the execution gate. Service-level aggregate invariants still require Laravel integration/concurrency tests.


## Implemented catalogue and supplier-price slice (9 December 2026)
The following API-backed tables now exist in migration `2026_12_09_000010_create_catalogue_core_tables.php`:
- `units`: workspace-scoped measurement codes and dimensions.
- `products`: business-scoped product identity, optional SKU and base unit.
- `product_aliases`: manually confirmed business-scoped alternate bill/supplier names.
- `product_unit_conversions`: explicitly confirmed source-to-target factors, with audited revocation/replacement history.
- `suppliers` and `customers`: business-scoped code/name masters only; contact PII is intentionally not collected in this slice.
- `supplier_product_prices`: immutable manual price observations with currency, tax basis, source unit, confirmer and idempotency fingerprint.

Composite foreign keys constrain products, aliases, conversions, suppliers, customers and price observations to the same workspace/business. Unit conversions require equal measurement dimensions. A conversion factor means **one source unit equals the stated number of target units**. Supplier-price normalization to product base unit occurs only when a matching confirmed conversion exists. Tax-inclusive and tax-exclusive observations are compared separately; currency must equal workspace base currency and no FX conversion is applied.

This slice does **not** yet implement purchase invoices, goods receipts, returns, sales fulfilment, inventory movements, stock balances, source-invoice linkage, freight/discount/tax calculation policy or complete F2 analytics. The migration is the implementation source of truth; this logical model remains a living design reference.


### Supplier price evidence extension
`supplier_product_prices` may reference an AVAILABLE CSV `workspace_files` record and a 1-based source row. The relationship is enforced with a composite `workspace_id, source_file_id` foreign key. Referenced source files cannot be deleted while the price observation is retained. This is manual source-row provenance, not automatic OCR extraction or invoice-line posting.


Supplier price observation records also retain `quantity` and `discount_per_unit` as DECIMAL(20,4). Comparable net price is computed as gross unit price minus per-unit discount, then divided by the confirmed source-to-base conversion factor. Quantity is contextual evidence; it is not multiplied into the per-unit comparison.
