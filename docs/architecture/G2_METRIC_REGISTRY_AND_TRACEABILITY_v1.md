# G2 Metric Registry and QA Traceability v1

Status: metric definitions and test IDs are proposed; implementation and golden-data execution pending.

## Metric registry
| Key | Definition | Required inputs | Coverage rule | Fixture |
|---|---|---|---|---|
| sales_gross | Sum posted sales line net amounts before returns, per currency | Posted itemised sales | Recorded; Z-only totals separate | MET-SALES-001 |
| sales_net | Gross sales less linked posted returns/credits | Sales + return links | Partial if return coverage incomplete | MET-SALES-002 |
| purchase_recorded | Sum posted purchase line totals | Validated purchase docs | Not cash outflow | MET-PUR-001 |
| inventory_on_hand | Opening + accepted receipts + transfers in - fulfilled sales - returns out +/- approved adjustments | Complete movement ledger | Unavailable if opening/movement coverage unknown | MET-INV-001 |
| inventory_value | Sum on-hand quantity x approved WAC | Complete cost projection | Suppress negative/unknown valuation | MET-INV-002 |
| cogs_operational | Snapshot COGS on fulfilled sales less linked returned COGS | Fulfilment + WAC snapshots + returns | Estimated/partial if policy or opening cost missing | MET-COGS-001 |
| gross_margin_value | Net sales - operational COGS | Sales, returns, COGS | Suppress if either unavailable | MET-MARGIN-001 |
| gross_margin_pct | gross_margin_value / net_sales x 100 | Same | Null when net sales <= 0; expose denominator | MET-MARGIN-002 |
| cash_inflow | Explicit receipts and confirmed bank/cashbook inflows | Payment/bank events | Never infer from invoices | MET-CASH-001 |
| cash_outflow | Explicit disbursements and confirmed bank/cashbook outflows | Payment/bank events | Never infer from invoices | MET-CASH-002 |
| expense_recorded | Posted expenses by category/date | Expense records | Coverage shows missing periods | MET-EXP-001 |

Every metric response carries metric_key, metric_version, currency, period, business_timezone, calculated_at, coverage, source_ids, assumptions, quality_flags and value_status (RECORDED/CALCULATED/ESTIMATED/UNAVAILABLE). Formula changes require a new version and regression comparison.

## Traceability starter matrix
| Requirement | Module/API | Test ID | Evidence | Gate |
|---|---|---|---|---|
| Invoice alone does not add stock | Purchasing/receipt | INV-001 | No movement after invoice only | P0 |
| Accepted receipt quantity adds stock | Receipt post | INV-002 | Movement matches accepted qty | P0 |
| Z report creates no SKU movements | Sales reconciliation | SALE-003 | No product movement | P0 |
| Fulfilment decrements stock once | Sales fulfilment | SALE-004 | Retry creates one movement set | P0 |
| Cross-tenant resource denied | Identity/every API | SEC-TENANT-001 | No data leak | P0 |
| Changed payload with same idempotency key rejected | Command framework | IDEM-002 | Conflict/no second effect | P0 |
| WAC/returns preserve snapshot cost | Inventory ledger | COST-001..008 | Golden calculations | P0 |
| Allocation cannot over-allocate | Payments | PAY-001..006 | Concurrent allocation test | P1 |
| Upload part retry safe | Document intake | UP-001..006 | Checksum/interruption test | P1 |
| Outbox duplicate/out-of-order safe | Event platform | EVT-001..012 | Fault injection report | P1 |
| Export/deletion/legal hold safe | Data rights | PRIV-001..008 | Export/delete/restore evidence | P1 |
| Insight reproducible | Insights | MET-001..012 | Golden output/version metadata | P1 |

Expand to every BRD requirement and endpoint, with test owner, automation location, expected evidence, release threshold and requirement version before G2 approval. A listed test ID is not proof it ran.
