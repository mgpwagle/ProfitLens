# ProfitLens — Implementation Plan
**Version:** 1.1  
**Status:** Proposed delivery sequence; design-first gate is mandatory  
**Aligned BRD:** `docs/BRD_v1.1.md`

## 1. Delivery strategy
Build ProfitLens as a low-cost modular monolith. Deliver the shared data foundation first, then the ten intelligence features in dependency order. All ten features must be represented in the approved prototype before production coding. Feature modules may be released progressively; a feature must show a clear readiness state when its source data is unavailable.

**Technology:** Flutter Android, React web, PHP 8.3+ Laravel REST API, MySQL 8, Laravel queues, replaceable OCR/AI adapters, Docker.

## 2. Non-negotiable delivery gates
- **Gate A — Scope:** BRD v1.1 and implementation plan reviewed.
- **Gate B — UX:** complete clickable desktop/mobile prototype covers all operational workflows and all ten feature modules, including empty/partial states. Owner approval required.
- **Gate C — Architecture:** data model, API contracts, tenant/security design, ledger invariants and migration plan reviewed.
- **Gate D — Foundation QA:** tenant isolation, upload security, audit, idempotency and deterministic calculations pass tests.
- **Gate E — Feature QA:** each feature passes its acceptance criteria and data-readiness/abstention tests.
- **Gate F — Pilot readiness:** backup/restore, monitoring, privacy, performance, support and export/deletion verified.

Do not begin production implementation before Gate B approval.

## 3. Phase-by-phase plan

### P0 — Product scope and requirements
**Scope:** BRD v1.1, ten feature definitions, shared workflows, source-data dependencies, risks and acceptance criteria.
**Deliverables:** approved BRD, glossary, decision log, prioritized MVP backlog.
**Exit:** owner confirms scope and pilot vertical.

### P1 — Complete clickable UX prototype (design-only)
**Scope:** responsive web and mobile prototype using labelled sample data.
**Required screens/workflows:**
1. Onboarding/business profile and setup checklist.
2. Overview dashboard with data coverage and alerts.
3. Upload centre, batch progress and document detail.
4. OCR extraction review, side-by-side source and correction queue.
5. Product catalogue, aliases, units and pack-size confirmation.
6. Supplier/customer master and identity review.
7. Purchases, purchase returns and supplier price history.
8. Itemised sales, sales returns and daily Z-report reconciliation.
9. Inventory ledger, stock count and adjustments.
10. Expenses, categories and budgets.
11. Cash/bank transactions, receipts, payments and allocation review.
12. Employee, shifts and task records with privacy-aware access.
13. Complaint/feedback case intake and analysis.
14. Ten dedicated intelligence workspaces:
   - AI Profit Leakage Detector
   - Supplier Price Intelligence
   - Customer Retention Analysis
   - Cash-Flow Analysis
   - Employee Productivity Analysis
   - Product Profitability Analysis
   - Expense Leak Detector
   - Customer Complaint Analysis
   - Smart Purchasing Assistant
   - AI Business Decision Assistant
15. Notifications/approval centre, reports/export, audit, team/access, privacy/settings.
**For every feature:** overview, filters, KPI definitions, evidence drill-down, alert/action lifecycle, data-readiness badge, no-data/partial-data state, assumptions and mobile layout.
**Exit:** clickable end-to-end flows reviewed and explicitly approved. No production code before approval.

### P2 — Architecture and data contracts
**Scope:** modular boundaries, ERD, MySQL schema, REST API contract, upload/object-storage strategy, queue design, OCR/AI provider interface, auth/tenant model and audit design.
**Core modules:** Identity & Workspace; Documents; Catalogue; Purchasing; Sales; Inventory; Expenses; Cash & Payments; Customers; Workforce; Complaints; Insights; Recommendations; Reporting.
**Exit:** schema/API/security review passed; migration and backup strategy documented.

### P3 — Platform foundation
**Build:** Laravel project, Docker local environment, MySQL migrations, authentication, workspace membership/roles, tenant-scoped authorization, audit events, secure object storage abstraction, upload quotas and API conventions.
**QA:** cross-tenant access tests, auth/role tests, file validation, malware/unsafe-file handling strategy, audit tests.
**Exit:** secure skeleton usable from React and Flutter clients.

### P4 — Document ingestion and review
**Build:** upload centre, image/PDF/XLS/XLSX/CSV handling, document fingerprinting, background processing, OCR/AI extraction adapter, field confidence, arithmetic validation, source preview, review/correction queue and idempotent posting controls.
**QA:** low-quality images, multi-page documents, duplicate uploads, retries, malformed sheets, incorrect totals and human correction.
**Exit:** validated documents can be approved without creating ledger records twice.

### P5 — Trusted operational ledgers
**Build in order:**
1. Product/unit catalogue, aliases and confirmed conversions.
2. Supplier and customer master with explicit identity resolution.
3. Purchases, purchase lines and purchase returns.
4. Itemised sales, sales lines and sales returns.
5. Inventory movement ledger, stock counts, adjustments and weighted-average cost snapshots.
6. Expenses, categories and budgets.
7. Daily Z-report reconciliation (aggregate-only; no item-level stock movement).
8. Explicit receipts, payments, bank/cashbook transactions and allocations.
9. Optional employee, shift and task records.
10. Complaint/feedback case records.
**QA:** ledger invariants, returns, unit conversions, cost calculations, idempotency, reconciliation, payment allocation and audit reversals.
**Exit:** source records are trustworthy and traceable. Intelligence features must not calculate from unposted drafts.

### P6 — Core intelligence and financial visibility
**Feature delivery:**
- F6 Product Profitability Analysis — first, because it depends on posted sales, COGS and returns.
- F2 Supplier Price Intelligence — normalized product/unit and supplier purchase history.
- F7 Expense Leak Detector — expense categories, duplicate candidates and trend baselines.
- F1 AI Profit Leakage Detector — combines product margin, discounts, purchase cost, returns and stock adjustments.
- F4 Cash-Flow Analysis — only after explicit payment/receipt/bank records and allocations.
**Common build pattern:** deterministic metric service → anomaly/rule engine → evidence records → UI drill-down → optional AI explanation.
**QA:** golden datasets, edge cases, missing data, time windows, tax treatment and reproducibility.
**Exit:** numeric outputs reconcile to ledger data and all alerts show evidence and confidence.

### P7 — Customer, workforce and service intelligence
**Feature delivery:**
- F3 Customer Retention Analysis — stable customer IDs, transaction history and returns.
- F5 Employee Productivity Analysis — explicit staff attribution, shifts/hours and role-aware permissions.
- F8 Customer Complaint Analysis — complaint records, tagging/classification, trends and resolution tracking.
**QA:** anonymous customer data, ambiguous identities, missing shifts, role restrictions, personal-data masking, low-confidence complaint classification and traceability.
**Exit:** no identity or attribution is inferred; sensitive views are permission-tested.

### P8 — Purchasing recommendations and decision assistant
**Feature delivery:**
- F9 Smart Purchasing Assistant — reliable stock ledger, itemised sales velocity, inbound quantities, lead times, MOQ/pack constraints and safety stock.
- F10 AI Business Decision Assistant — grounded access to approved outputs from F1–F9.
**Build:** recommendation ranking, explanation, evidence references, confidence, data gaps, owner approve/edit/defer/dismiss workflow, retrieval grounding and abstention.
**QA:** recommendation reproducibility, stale data, conflicting signals, missing data, unauthorized queries and prompt-injection/data-leakage tests.
**Exit:** no external action or ledger posting occurs without explicit owner action; assistant abstains when evidence is insufficient.

### P9 — Reports, integrations and operational hardening
**Build:** consolidated dashboards, exports, notification preferences, data import templates, retention/deletion, backup/restore, monitoring, queue retry/dead-letter handling, cost telemetry and admin support tools.
**QA:** performance under agreed pilot volume, recovery drills, security review, accessibility and device/browser coverage.
**Exit:** pilot readiness checklist signed off.

### P10 — Controlled pilot and iteration
**Scope:** onboard a small number of businesses in the selected vertical; use consented sample/business data; measure data coverage and usefulness.
**Activities:** guided setup, document-format calibration, weekly feedback, issue triage, feature adoption and cost monitoring.
**Exit:** pilot success metrics reviewed; prioritize fixes before broad launch.

## 4. Feature-to-data dependency matrix

| Feature | Minimum reliable inputs | Hard dependency / guardrail | Planned phase |
|---|---|---|---|
| F1 AI Profit Leakage Detector | Posted sales, cost, discounts/returns; stock adjustments where stock leakage is assessed | Anomaly is not proof of fraud; suppress unsupported impact | P6 |
| F2 Supplier Price Intelligence | Posted purchase lines, supplier, confirmed product and normalized unit | No comparison across unconfirmed pack sizes/tax basis | P6 |
| F3 Customer Retention Analysis | Itemised sales and stable customer IDs | Anonymous bills excluded from customer-level metrics | P7 |
| F4 Cash-Flow Analysis | Explicit receipts/payments/bank lines and allocations | Invoice is not payment evidence | P6 |
| F5 Employee Productivity Analysis | Staff IDs, shifts/hours, roles and attributable tasks/sales | No inferred staff attribution; role-based privacy | P7 |
| F6 Product Profitability Analysis | Itemised sales, returns and reliable COGS | Distinguish gross from net profit; show cost coverage | P6 |
| F7 Expense Leak Detector | Posted expense records, categories, vendor/date/amount | Duplicate/anomaly flags require human review | P6 |
| F8 Customer Complaint Analysis | Imported/entered complaint and feedback records | Every theme traceable to original case | P7 |
| F9 Smart Purchasing Assistant | Stock ledger, itemised sales velocity, inbound stock, lead time and safety stock | Aggregate Z report cannot produce item-level velocity | P8 |
| F10 AI Business Decision Assistant | Authorized, current, evidence-linked outputs and source records | Must abstain on missing evidence; no autonomous action | P8 |

## 5. Cross-feature engineering standards
- **Single source of truth:** posted ledgers; never calculate financial metrics from unapproved OCR drafts.
- **Traceability:** every extracted field, metric and alert links to source document/record and calculation version.
- **Deterministic core:** money, tax, quantities, unit conversion, COGS, stock and payment allocation are backend calculations with tests.
- **AI boundary:** OCR/classification/explanation only through adapters; model output is schema-validated and reviewed where needed.
- **Data readiness:** Available / Partial data / Needs setup / Not enough data.
- **No-data UX:** explain missing inputs and offer a clear upload/setup action.
- **Idempotency:** safe retries for uploads, extraction, posting, imports and background jobs.
- **Tenant safety:** tenant scope applied at query, API, file, queue and analytics layers.
- **Audit:** record corrections, approvals, postings, reversals, permissions and exports.
- **Cost control:** batch work, compress files, page limits, selective AI calls, caching and per-tenant usage tracking.

## 6. Suggested release cuts
- **Internal Alpha:** P0–P5; trusted ingestion and ledgers.
- **Insights Alpha:** P6; product/supplier/expense/profit leakage/cash insights on supported datasets.
- **Business Intelligence Beta:** P7; customer, employee and complaint modules enabled only when data exists.
- **Recommendation Beta:** P8; smart purchasing and grounded decision assistant.
- **Pilot:** P9–P10; hardening, real workflows and measured customer feedback.

## 7. Definition of done for every feature
A feature is not complete until:
1. Inputs and exclusions are documented.
2. Data readiness and empty/partial states are implemented.
3. Calculations/rules are deterministic and unit-tested where numerical.
4. Results link to source records and show period, freshness and assumptions.
5. Permissions and tenant isolation are tested.
6. Review/acknowledge/dismiss/resolve flows work where relevant.
7. Error, retry and audit paths are covered.
8. UX matches approved prototype and passes acceptance tests.
9. No unsupported inference or fabricated metric is emitted.

## 8. Project tracking template
Track each backlog item with: ID, feature, user story, priority (P0/P1/P2), dependency, UI screen, API endpoint, database entities, acceptance criteria, test cases, status, owner and evidence/PR link.

**Initial priority convention:** P0 = release blocker/data integrity/security; P1 = required for first usable release; P2 = later enhancement. Phase number (P0–P10) is delivery sequence, not backlog priority.


## 9. Cross-cutting provider abstraction workstream
The provider-neutral architecture is a required shared platform capability, not a feature-specific implementation. Follow `docs/architecture/PROVIDER_ABSTRACTION_CONTRACT_v1.md`.

Delivery order:
1. Define AI Gateway and Payment Gateway interfaces, normalized DTOs/errors, capability declarations and adapter contracts.
2. Implement fake adapters and contract tests before connecting real vendors.
3. Implement database-backed provider/model/gateway registries, routing profiles, encrypted secret references, privileged administration and audit/rollback.
4. Implement AI usage/cost metering, capability-aware routing, approved fallback, timeouts, bounded retries, rate limits and circuit breakers.
5. Implement payment webhook verification, idempotent inbox processing, provider-independent subscription/transaction state and reconciliation.
6. Add vendor adapters incrementally. Provider selection and endpoint/model changes should be configuration-only when the required capability already exists.
7. Keep production provider activation disabled until credentials, vendor data-processing/security review, monitoring and rollback are approved.

**Acceptance:** F1–F10 and subscription modules contain no direct vendor SDK/API calls; adapter contract suites pass; active provider changes do not require feature/domain code changes; secrets are never returned/logged; payment webhook replay cannot duplicate effects; internal entitlements survive gateway changes; failure/fallback behavior is bounded and auditable. This workstream must be represented in the shared platform backlog and release gates.
