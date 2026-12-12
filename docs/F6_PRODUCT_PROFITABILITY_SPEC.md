# F6 — Product Profitability Analysis

**Feature key:** `product_profitability_analysis`  
**Status:** Specification started; calculation/API/UI are not complete.  
**Purpose:** Show an owner which products and categories generate gross profit, with every number traceable to posted source records.

## 1. Metric definitions

All monetary calculations use database decimal arithmetic (never binary floating point). Calculations are grouped by business currency; currencies are never silently mixed or converted.

- **Gross sales before discounts:** sum of posted sales line amounts before line/document discounts, excluding tax collected on behalf of authorities.
- **Discounts:** posted line and allocated document discounts, counted once.
- **Net sales:** gross sales before discounts minus discounts minus posted sales returns/credit adjustments, excluding tax.
- **COGS:** cost of the quantities actually fulfilled/sold, using the approved inventory valuation snapshots and the cost attached to the original fulfilment. Invoice approval alone is not a sale for COGS; confirmed fulfilment is.
- **Gross profit:** net sales minus COGS.
- **Gross margin %:** gross profit / net sales × 100. If net sales are zero, margin is unavailable (not zero).
- **Contribution share:** product gross profit / total gross profit for the same selected period and business currency. If the denominator is zero or negative, show unavailable rather than a misleading ranking.

## 2. Returns, reversals and corrections

- Posted sales returns reduce net sales and reverse the corresponding original COGS using the original fulfilment cost; do not use today's replacement cost.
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

- Receipt posting now stores a verified base-unit cost snapshot from the purchase line, excluding tax and allocating document discount proportionally.
- Sales fulfilment records weighted-average COGS only when every contributing stock movement has a verified cost snapshot. Opening balances and legacy/unpriced movements cause an explicit abstention.
- Sales returns restore COGS at the original fulfilment cost; inventory reversal movements preserve and offset the original cost snapshot.
- A tenant-scoped, entitlement-protected API and an initial web dashboard are implemented. The dashboard reports sales, discounts, returns, COGS, gross profit, margin and cost coverage.
- Profitability is suppressed for any product below the configured 95% cost-coverage threshold; mixed currencies are rejected.
- Reporting is based on fulfilment-date cohorts. Return treatment is limited to returns linked to fulfilments included in the selected period.
- Remaining acceptance work: test the full receipt → fulfilment → return → reversal calculation on MySQL; add source drill-down and category grouping; validate discount/tax edge cases; confirm CI and web build.
