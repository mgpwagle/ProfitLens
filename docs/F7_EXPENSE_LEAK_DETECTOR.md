# F7 — Expense Leak Detector: implementation contract

**Status:** IN PROGRESS — foundation and source-ledger dependency discovery  
**Feature key:** `expense_leak_detector` (canonical key from `services/api/config/features.php`)  
**Independence:** F7 is a separately installable/entitled product module. It must not require F1–F6 or any other paid feature to be purchased, enabled or used. It owns its expense workflow and reads only shared platform primitives plus its own canonical expense records.  
**Target plans:** Starter = basic duplicate/category insights; Growth = advanced spend-spike and recurring-change insights.

## Safety and accounting boundaries

- Insights are advisory review candidates, never fraud determinations.
- Never delete, merge, edit, or reverse a source expense automatically.
- Every alert must include the exact source expense IDs, period, calculation inputs and reason.
- Use decimal database values / decimal-safe arithmetic; never binary floating point for money.
- Scope every query by authenticated workspace AND business. Verify business access before reading or writing.
- Only posted/approved expense records are eligible. Draft, rejected, voided or reversed records must not inflate totals.
- No alert where currency differs, comparison history is insufficient, or source evidence is incomplete.
- Duplicate candidates require owner confirmation; acknowledgement is not a source-ledger mutation.

## Existing-repository discovery (2026-12-12)

The current repository has invoice/document intake, transaction headers/lines, payments and inventory movements. The transaction header currently supports purchase/sales transaction types and does not expose a posted expense ledger with expense-specific category/vendor/status semantics. The document approval flow explicitly creates a source-document snapshot, not an expense posting. Therefore F7 must not infer that every purchase is an expense or run analytics against unposted document snapshots.

Before F7 detection can be considered live, implement the canonical posted-expense source ledger and its posting/reversal lifecycle as part of F7's own scope. F7 may use shared identity, workspace/business, audit, file and entitlement infrastructure, but it must not depend on another feature's ledger, screens, entitlement or calculations. Invoice intake may be an optional input adapter; manual expense entry/import must remain available so F7 works when ingestion or other modules are not purchased.

## Category taxonomy and correction workflow (F7-T001)

Initial suggested categories (business owner may rename/add categories):
- Rent & premises
- Utilities
- Payroll & staff
- Transport & delivery
- Repairs & maintenance
- Marketing & advertising
- Software & subscriptions
- Professional fees
- Bank & payment charges
- Office & administration
- Packaging & consumables
- Insurance & licences
- Taxes & statutory fees
- Other / unclassified

Category correction must be an audited classification change linked to the source expense. Preserve original extracted category, corrected category, actor and timestamp. Category corrections must never alter source amount, tax, vendor, invoice or posting status.

## Detection rules

### Possible duplicate expense (Starter)
Candidate matching uses same business, normalized vendor, currency and amount, with invoice/reference match OR a conservative date window (default ±3 calendar days). Exact source IDs are retained. Similar amount/vendor alone is insufficient for a high-confidence duplicate; label lower-confidence pairs as "review possible duplicate". Exclude reversed/voided records. Repeated legitimate recurring bills must be suppressible by owner dismissal/confirmation, not deleted.

### Spend spikes (Growth)
Compare a completed period with the immediately preceding equal-length completed period, grouped by vendor/category and currency. Require at least 3 eligible expense records in each period and non-zero baseline. Flag only when both absolute and relative thresholds are met (default increase >= 25% AND >= business-currency 500, configurable). Show totals, delta, percentage, record counts and source IDs. Do not compare partial periods or different currencies. Seasonal comparisons are a later enhancement; until then clearly label the comparison as period-over-period and avoid claiming seasonality-adjusted anomalies.

### Recurring expense changes (Growth)
Infer a recurring series only with at least 3 prior observations from the same normalized vendor/category and comparable cadence. Show expected cadence, observed dates, prior median amount and latest amount. Suppress when history is insufficient or cadence is ambiguous. No automatic cancellation or payment action.

## API/UI contract

- Read endpoint returns readiness, coverage, period, currency groups and alerts with source references.
- Owner actions: correct category, acknowledge alert, dismiss candidate with reason, mark duplicate confirmed. These actions update only F7 review metadata, never source financial records.
- All mutations require records.create/business.manage permission as appropriate, audit actor/time and tenant/business isolation.
- Server-side feature entitlement is mandatory on every F7 route. Starter receives duplicate/category workflow; Growth receives spend-spike and recurring analysis. UI hiding alone is not entitlement enforcement.
- Drill-down must resolve only source records accessible to the current workspace/business.

## Required acceptance tests

1. Same invoice/reference and exact amount duplicate; near-match false positive remains review-only.
2. Legitimate monthly rent bills are not automatically deleted or merged.
3. Cross-workspace and cross-business records never appear in alerts or drill-down.
4. Reversed/voided expenses excluded; drafts/unposted documents excluded.
5. Spend spike requires sufficient records, complete equal periods, same currency, non-zero baseline and both thresholds.
6. Seasonal/partial-period and missing-history cases produce no unsupported anomaly claim.
7. Category correction records actor/audit and leaves monetary/source fields unchanged.
8. Recurring change requires >=3 observations and cadence evidence.
9. Starter cannot call Growth-only analysis endpoints even by direct API request.
10. Alert acknowledgement/dismissal is idempotent and does not mutate ledger rows.

## Implementation sequence

1. Implement F7-owned posted-expense records and lifecycle (manual entry and file/import entry paths); do not repurpose purchase transactions or require another paid feature.
2. Category taxonomy, mapping and audited correction workflow.
3. Duplicate candidate engine + owner review actions.
4. Comparable-period vendor/category spike engine.
5. Recurring expense change engine.
6. API, web dashboard and evidence drill-down.
7. Entitlement enforcement, tenant isolation and edge-case CI.

## Standalone feature rule

F7 must be usable with only the shared ProfitLens platform and the F7 entitlement. It must not call another paid feature's API or require another feature's tables, entitlement, dashboard or processing job. Optional integrations (such as importing reviewed invoice data) must degrade gracefully; F7 retains its own manual entry/import path. Shared platform services are permitted dependencies, not feature dependencies.
