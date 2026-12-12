# F6 — Product Profitability Analysis

**Feature key:** `product_profitability_analysis`  
**Status:** Implementation complete; automated API/MySQL/web/Android CI verified. Owner-local browser and business-data acceptance remains pending.  
**Purpose:** Show an owner which products and categories generate gross profit, with every number traceable to posted source records.

## 1. Metric definitions

All monetary calculations use database decimal arithmetic (never binary floating point). Calculations are grouped by business currency; currencies are never silently mixed or converted.

- **Gross sales before discounts:** sum of posted sales line amounts before line/document discounts, excluding tax collected on behalf of authorities. The canonical transaction model stores line totals and subtotal pre-tax; tax is stored separately and added only to the invoice grand total. Source documents that cannot be normalized to this pre-tax representation remain in review and must not be treated as posted financial facts.
- **Discounts:** posted line and allocated document discounts, counted once.
- **Net sales:** gross sales before discounts minus discounts minus posted sales returns/credit adjustments, excluding tax.
- **COGS:** cost of the quantities actually fulfilled/sold, using the approved inventory valuation snapshots and the cost attached to the original fulfilment. Invoice approval alone is not a sale for COGS; confirmed fulfilment is.
- **Gross profit:** net sales minus COGS.
- **Gross margin %:** gross profit / net sales × 100. If net sales are zero, margin is unavailable (not zero).
- **Contribution share:** product gross profit / total gross profit for the same selected period and business currency. If the denominator is zero or negative, show unavailable rather than a misleading ranking.

## 2. Returns, reversals and corrections

- Posted sales returns reduce net sales and reverse the corresponding original COGS using the original fulfilment cost; do not use today's replacement cost. Returns are attributed to the original fulfilment-date cohort, including returns posted after the selected reporting end date. Reversed returns are excluded.
- Reversed sales/fulfilment/return records are excluded from active totals; compensating ledger entries must reconcile to the original event.
- Discounts are allocated to product lines using a deterministic, documented allocation method; rounding residuals are assigned deterministically so line totals equal the source document total.
- Tax-inclusive source documents must be normalized using the business-approved tax policy. Until `PROD-T004` is decided and encoded, affected tax-sensitive metrics are labelled partial/unavailable rather than guessed.

## 3. Data-readiness and abstention

The feature must never infer profit from sales revenue alone.

- **Available:** itemised posted sales and returns reconcile; cost snapshots cover the eligible fulfilled quantity at or above the approved threshold; tax/discount treatment is known.
- **Partial:** some products/periods have reliable costs but coverage is below the threshold, or some source records are missing. Show covered totals and coverage separately; suppress business-wide profit rankings if coverage is insufficient.
- **Needs setup:** products lack confirmed base units, cost policy, or required tax/discount configuration.
- **Not enough data:** no eligible posted fulfilment exists in the selected period.

Every dashboard result must show selected period, currency, last-calculated time, eligible/covered quantities and value coverage, and source drill-down links.

## 4. Required source records

- Posted itemised SALE transaction lines.
- Confirmed sales fulfilments and their inventory movement references.
- Posted sales returns and their original fulfilment/cost references.
- Purchase receipts and inventory movements required to calculate weighted-average cost.
- Confirmed product unit conversions where source and base units differ.
- Reversal/audit records and business tax/discount policy.

## 5. Implementation sequence

1. Finalize the weighted-average cost and return/reversal policy (ARCH-T057).
2. Implement immutable cost snapshots and reproducible COGS per fulfilment (LED-T011).
3. Implement deterministic net-sales/discount/return calculations and coverage rules (F6-T001/T002).
4. Build tenant-scoped product/category profitability query and API (F6-T003/T006).
5. Add period trends, contribution ranking and source drill-down (F6-T004/T005).
6. Add golden-data tests for discounts, tax, returns, reversals, zero/negative margin and cost changes (F6-T007).

## 6. Explicit exclusions and safety

- Gross profit is not net profit; operating expenses, payroll, rent, fees and tax liabilities are not subtracted here.
- No LLM performs financial arithmetic. AI may explain verified metrics only.
- No autonomous price changes, purchasing, payments or inventory adjustments.
- No estimated cost is presented as actual COGS. Any future estimate must be separately labelled and excluded from verified-profit totals.
- No claim of readiness until migration, MySQL integration, tenant-isolation, reconciliation and client tests pass.


## 7. Implementation notes — 12 December 2026

- Receipt posting stores verified base-unit cost snapshots from pre-tax purchase-line values, with purchase-document discounts allocated proportionally. Sales fulfilment stores a reproducible weighted-average COGS snapshot based only on inventory movements available on the fulfilment date.
- Cost coverage is quantity-based. Unpriced opening/legacy stock and incomplete source evidence are not estimated; the API exposes coverage and withholds profit when the configured 95% threshold is not met.
- Partial sales returns reverse the original fulfilment COGS, with the final partial return receiving any rounding residual so the total reversal exactly reconciles to the original COGS. Return inventory movements and compensating reversals carry matching signed cost snapshots.
- Returns are attributed to their original fulfilment-date cohort, including returns posted after the selected reporting end date. Reversed fulfilments and returns are excluded from active profitability.
- A tenant-scoped, entitlement-protected API and web dashboard provide product and category totals, gross sales, discounts, returned sales, net sales, COGS, gross profit, margin, contribution share, monthly trends, quantity coverage, calculation timestamp and fulfilment/transaction source references. Category assignment is business-scoped and audited.
- Mixed currencies are rejected rather than silently combined. Gross profit remains distinct from net business profit; operating expenses, payroll, rent and financing costs are excluded.
- Tax treatment follows the canonical transaction contract: line totals/subtotal are pre-tax and tax is separately recorded. The document arithmetic/review workflow must normalize a source invoice to that representation before it can be approved; ambiguous/unreconciled documents remain in review and are not eligible for posting.
- Golden integration coverage exercises a verified receipt → fulfilment → return posted after the report period and verifies net sales, COGS, gross profit, category grouping, contribution share and monthly trend. A second cost-change scenario verifies zero margin at the first fulfilment date and negative margin after a later receipt changes cost. The sales scenario verifies document discount allocation and that separately recorded tax is excluded from net sales. Category uniqueness, entitlement, readiness, period bounds and tenant scope are covered.
- Verified CI: API run #502 (48926335542, commit d751c432) passed PHPStan, PHP syntax/Pint, all 88 feature tests, MySQL migration smoke, MySQL feature/transactional integration, API container build, Docker Compose readiness and encrypted backup/isolated restore. Web/Android run #165 (48924367508, commit 43911862) passed web API contract tests, TypeScript/Vite production build, Flutter static analysis, widget tests, Android debug APK build and Docker-emulator smoke.
- Remaining: owner-local end-to-end acceptance with real business records and browser/device feedback. Automated CI does not establish production deployment, independent security review or 100k-user capacity.
