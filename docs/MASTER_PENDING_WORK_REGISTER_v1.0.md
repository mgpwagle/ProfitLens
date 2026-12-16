# ProfitLens — Master Pending Work Register

**Version:** 1.0  
**Prepared:** 13 December 2026  
**Repository:** `mgpwagle/ProfitLens`  
**Purpose:** Consolidated register of remaining product, engineering, architecture, feature, billing and release work.

> **Status integrity note:** This is a consolidated planning register based on the project backlog and the latest project discussion. Older backlog rows may not reflect later code changes. Therefore, statuses below are provisional until each task is reconciled against current source code, migrations, tests and GitHub Actions evidence. Do not treat a task as complete merely because code or documentation exists.  
> **F9 is explicitly PARKED** and must not be resumed without the owner's instruction.

## 1. Status definitions

- **DONE** — implemented and supported by passing relevant tests/evidence.
- **IN PROGRESS** — implementation or validation has started but acceptance is not complete.
- **BLOCKED** — cannot proceed until a dependency or decision is resolved.
- **BACKLOG** — not yet started or not yet evidenced.
- **PARKED** — intentionally paused by the owner.

## 2. Owner-approved decisions — do not reopen without a reason

1. Web: React/Vite. Mobile: Flutter/Android.
2. Backend: Laravel API. Database: MySQL.
3. ProfitLens contains ten independently entitled intelligence features, F1–F10.
4. AI/model integrations must use one universal, provider-neutral AI Gateway.
5. Payment integrations must use one universal, provider-neutral Payment Gateway.
6. Provider, model, endpoint, routing and gateway configuration is centrally managed through database-backed configuration and privileged administration.
7. Credentials must be encrypted or held through a secret manager; secrets are write-only and never exposed to clients or logs.
8. Provider switching must not require changes to feature modules or subscription-domain logic when the required capability is already supported.
9. Internal plans, subscriptions, transactions and entitlements remain independent of the selected payment gateway.
10. Sample/synthetic business data and expected-result fixtures come before owner acceptance testing.
11. No autonomous purchases, payments, refunds, supplier/customer messages, staff actions, price changes or ledger postings.
12. F9 Smart Purchasing Assistant remains PARKED.

Canonical provider design: `docs/architecture/PROVIDER_ABSTRACTION_CONTRACT_v1.md`.

## 3. Product decisions and requirements

| Task | Pending work | Provisional status |
|---|---|---|
| PROD-T001 | Confirm first pilot vertical and target business profile | BACKLOG |
| PROD-T002 | Confirm supported document formats and sample documents | BACKLOG |
| PROD-T003 | Resolve opening-stock onboarding approach | BACKLOG |
| PROD-T004 | Decide tax-inclusive/exclusive display and landed-cost policy | BACKLOG |
| PROD-T005 | Confirm initial languages and localization scope | BACKLOG |
| PROD-T006 | Decide staff privacy, consent and role policy | BACKLOG |
| PROD-T007 | Decide complaint channels and retention policy | BACKLOG |
| PROD-T008 | Approve plan names, prices, quotas, grace and cancellation rules | BACKLOG |
| PROD-T010 | Maintain product decision log and change control | BACKLOG |

The AI vendor and payment gateway are deliberately not fixed decisions. The product must support multiple providers.

## 4. G1 — UX and product experience

Complete the remaining desktop and Android experience, including:

- Review desktop/mobile navigation and complete screen inventory.
- Onboarding, business setup checklist and save/resume.
- Upload wizard for camera, PDF and spreadsheets; preview, mapping and validation.
- Batch progress, resumable upload, extraction review, source preview and corrections.
- Product, supplier and customer master workflows.
- Purchase, sales, returns and Z-report reconciliation screens.
- Inventory ledger, stock count, ageing, slow-moving, expiry, damage and wastage workflows.
- Expense, payment, receipt, allocation, cashbook and bank-reconciliation screens.
- Employee, shift, task and complaint workflows.
- All ten feature workspaces and feature readiness/empty/partial-data states.
- Free Preview/Starter/Growth/Pro/Business access states, plan comparison and Plan & Billing.
- Notifications, approvals, reports, exports and audit history.
- AI evidence panel with source links, confidence, assumptions and insufficient-data response.
- Workspace/branch switcher, team invitations, role-aware navigation and approval states.
- Login, registration, forgot-password, personal profile and business settings.
- Accessibility: keyboard, focus, screen-reader labels, zoom/reflow, contrast and touch targets.
- Offline, poor-network, failure, retry, interrupted and restored-session messaging.
- Owner walkthrough, issue remediation and explicit G1 acceptance.

**Related backlog:** UX-T001–UX-T040 and UX-ACC-T001.  
**Provisional status:** IN PROGRESS / BACKLOG — reconcile each item against the current prototype and app.

## 5. G3 — Platform, authentication, security and operations

### Authentication and workspace
- Finish email verification and password recovery challenges.
- Harden session lifecycle, token expiry, refresh, logout and replay handling.
- Verify web and Flutter authentication flows.
- Complete person profile versus business/workspace profile separation.
- Complete workspace membership, switching and branch-scoped access.
- Complete invitations, role/permission matrix and approval limits.
- Complete profile, workspace, team, security, preferences and data-control settings.
- Complete sensitive-field minimization and privacy policy.

### Tenant and authorization
- Extend tenant isolation and authorization to all resources and asynchronous paths.
- Verify database, API, queue, cache, file storage, exports, search and analytics boundaries.
- Verify owner, manager, staff and support role access.
- Test cross-workspace and cross-business attempts, including jobs and background processing.

### Operations and security
- Complete backup/restore runbook and isolated restore drill.
- Decide and validate RPO/RTO targets.
- Implement operational observability: structured logs, metrics, traces and actionable alert routing.
- Complete production security configuration and independent review.
- Validate storage encryption, key management, rotation, signed access and retention.
- Validate malicious-file scanning/quarantine and secure upload handling.
- Complete privacy, consent, deletion and retention controls.
- Complete incident response, rollback and disaster-recovery runbooks.
- Complete real cloud deployment and production configuration when pilot release is approved.

**Related backlog:** AUTH-01, AUTH-02, TENANT-02, OPS-01, OPS-02, SEC-01 and associated AUTH/ARCH/QA tasks.  
**Provisional status:** IN PROGRESS / BACKLOG — not closed until security and operational evidence exists.

## 6. G4 — Document ingestion and business data foundation

### Document ingestion
- Complete upload API and file metadata lifecycle.
- Complete image/PDF/spreadsheet validation and safe parsing.
- Complete duplicate document fingerprinting and concurrent duplicate protection.
- Configure and validate OCR/extraction adapter.
- Complete extraction confidence and source-coordinate references.
- Complete deterministic totals, tax and arithmetic validation.
- Complete review/correction queue and approval workflow.
- Complete idempotent posting orchestration.
- Test multi-page, low-quality, duplicate, malformed and hostile documents.
- Verify resumability, retry, quarantine, content hashing and immutable audit events.

**Related backlog:** ING-T001–ING-T009.

### Business ledgers and canonical data
- Product catalogue, aliases, units and confirmed pack/unit conversions.
- Supplier master and supplier-product mapping.
- Customer master, identity resolution and reversible merge review.
- Purchase and purchase-line posting.
- Purchase returns, supplier returns and reversals.
- Itemized sales and sales-line posting.
- Sales returns and reversals.
- Inventory movement ledger and source provenance.
- Stock counts and controlled reason-coded adjustments.
- Weighted-average cost snapshots and COGS correctness.
- Expense records, categories and budgets.
- Daily Z-report aggregate reconciliation.
- Receipts, payments, bank transactions and cashbook imports.
- Payment allocation, partial/multiple allocation and reconciliation review.
- Employee, shift and task records with access control.
- Complaint/feedback intake, source preservation and resolution records.
- Ledger invariants, transaction boundaries, reversals, concurrency and reconciliation QA.

**Related backlog:** LED-T001–LED-T018 and ARCH-T074–ARCH-T087.  
**Provisional status:** IN PROGRESS / BACKLOG — reconcile implemented ledger paths and migrations before scheduling remaining work.

## 7. F1–F10 — Feature completion register

### F1 — AI Profit Leakage Detector
- Finalize leakage taxonomy and supported alert types.
- Define eligibility and data-coverage rules per alert.
- Implement margin deterioration, supplier cost increase and selling-price mismatch rules.
- Implement discount, returns, wastage and adjustment anomaly rules.
- Rank by impact, urgency and confidence.
- Build dashboard, filters and evidence drill-down.
- Implement acknowledge, assign, dismiss-with-reason and resolve workflows.
- Test false positives, missing cost and incomplete stock scenarios.

**Related backlog:** F1-T001–F1-T009 and follow-up F1-T006 lifecycle item.  
**Provisional status:** BACKLOG / NOT ACCEPTED.

### F2 — Supplier Price Intelligence
- Finalize comparable price basis: unit, pack, tax, discount, freight and landed cost.
- Complete supplier-product purchase price history.
- Implement normalized supplier comparison and price-change/outlier detection.
- Complete comparison dashboard and trend views.
- Complete supplier notes, review and follow-up workflow.
- Test pack-size, tax, discount and product-matching edge cases.

**Related backlog:** F2-T001–F2-T007.  
**Provisional status:** IN PROGRESS; validate current code and tests.

### F3 — Customer Retention Analysis
- Define active, new, repeat and lapsed customer metrics.
- Define stable identity and anonymous-sale treatment.
- Implement recency, frequency and repeat-purchase metrics.
- Implement cohort and retention trends.
- Build dashboard and authorized customer drill-down.
- Implement inactivity/change alerts.
- Add reviewed identity candidates and reversible merge.
- Test anonymous bills, duplicates, returns and sparse history.

**Related backlog:** F3-T001–F3-T007 and identity follow-up.  
**Provisional status:** BACKLOG / NOT ACCEPTED.

### F4 — Cash-Flow Analysis
- Define cash/bank account, movement and balance rules.
- Define receivable/payable ageing eligibility and completeness.
- Implement actual inflow/outflow from posted movements.
- Implement receivable/payable ageing.
- Implement short-term outlook with labelled assumptions.
- Build dashboard and reconciliation drill-down.
- Implement unmatched bank lines and partial/multiple allocation.
- Test invoice-only, partial payment, duplicate bank line and unmatched cases.

**Related backlog:** F4-T001–F4-T007 and reconciliation follow-up.  
**Provisional status:** BACKLOG / NOT ACCEPTED.

### F5 — Employee Productivity Analysis
- Define approved productivity measures by role/task.
- Finalize consent, access, retention and employee visibility policy.
- Implement normalized hours, attendance and task metrics.
- Implement attributed sales/service metrics only where reliable.
- Build team/role-first dashboard.
- Enforce owner/manager permissions and sensitive-data masking.
- Test missing shifts, unequal hours, role differences and attribution gaps.

**Related backlog:** F5-T001–F5-T007 and privacy follow-up.  
**Provisional status:** BACKLOG / NOT ACCEPTED.

### F6 — Product Profitability Analysis
- Reconcile existing implementation against source models, migrations and tests.
- Validate weighted-average cost, COGS, returns, discounts, taxes and wastage.
- Validate incomplete opening balances and missing-cost behavior.
- Validate tenant isolation, entitlements, API and web/mobile behavior.
- Close remaining regression and MySQL integration tests.

**Provisional status:** IMPLEMENTED / VALIDATION REQUIRED; do not assume fully accepted without evidence.

### F7 — Expense Leak Detector
- Reconcile current implementation and latest CI evidence.
- Validate duplicate-expense, spend-spike and recurring-expense-change scenarios.
- Validate dashboard evidence drill-down and acknowledge/dismiss/correction workflows.
- Validate tenant isolation, entitlements, false-positive controls and MySQL behavior.

**Provisional status:** IMPLEMENTED / VALIDATION REQUIRED; only mark accepted after current CI and regression checks.

### F8 — Customer Complaint Analysis
- Define complaint channels, categories, severity and resolution states.
- Implement/validate classification adapter and confidence thresholds.
- Implement recurring theme and trend analysis.
- Implement resolution-time and status metrics.
- Complete dashboard, case drill-down and resolution workflow.
- Enforce sensitive-text access, retention and low-sample safeguards.
- Test duplicates, sarcasm/ambiguity, missing source and low-confidence cases.

**Related backlog:** F8-T001–F8-T007 and complaint privacy follow-up.  
**Provisional status:** IN PROGRESS; validate current implementation and remaining acceptance tests.

### F9 — Smart Purchasing Assistant
**Status: PARKED — owner instruction.**
- Do not start, modify or resume F9 until explicitly instructed.
- Keep F10 independent of F9 outputs until F9 passes its own acceptance tests.

When authorized, remaining work includes demand/velocity observations, stock and inbound-supply calculations, reorder point/quantity, confirmed lead-time/MOQ/pack constraints, evidence-linked recommendations, owner approval workflow and edge-case testing.

### F10 — AI Business Decision Assistant
- Fix all existing PHP/API, web and Flutter validation failures.
- Expand grounded question coverage beyond F7 expense and F8 complaint data.
- Add supported sales/revenue, margins, cash flow, customer, supplier and product question families only when source data is reliable.
- Add permission-aware retrieval for approved business data.
- Ensure deterministic calculations remain authoritative.
- Provide source citations, formulas, date range, freshness, confidence, assumptions and coverage.
- Abstain on missing, stale, contradictory or unsupported information.
- Complete conversation persistence, follow-up and history on web and Android.
- Complete feedback and owner-confirmed action suggestions.
- Enforce Growth/Pro feature entitlement and monthly usage limits server-side.
- Complete role security, tenant isolation and prompt-injection/data-exfiltration tests.
- Keep F9 adapter excluded until F9 is independently accepted.
- Keep AI provider execution disabled until provider configuration and data-processing approvals are in place.
- Complete MySQL integration, API, web build, Flutter analysis/tests and end-to-end validation.

**Related backlog:** F10-T002–F10-T008 and the F10 implementation specification.  
**Provisional status:** IN PROGRESS — NOT COMPLETE.

## 8. Universal AI Gateway and model-provider abstraction

Canonical requirements: `docs/architecture/PROVIDER_ABSTRACTION_CONTRACT_v1.md`.

- **ARCH-T088:** Define canonical AI Gateway interface, request/response DTOs, capability declarations and normalized errors.
- **ARCH-T089:** Implement database-managed provider/model registry and routing profiles.
- **ARCH-T090:** Implement encrypted credentials or secret-manager references, rotation and redacted audit.
- **ARCH-T091:** Implement adapter contract suite, vendor adapters, capability-aware routing, approved fallback and resilience.
- **ARCH-T092:** Implement usage/cost telemetry, per-workspace quotas, health and operations controls.

Additional acceptance requirements:
- Common methods for chat/text, structured output, classification, summarization, extraction and embeddings where supported.
- Capability discovery; do not assume all models support the same functions.
- Primary/fallback selection from approved configuration only.
- Provider/model/endpoint switching without feature-module code edits where capabilities are compatible.
- Bounded timeout, retries, rate limits and circuit breakers.
- Provider-specific usage, latency, failure and available cost tracking.
- Configuration validation, privileged activation, audit and rollback.
- Data minimization, privacy/residency policy and vendor approval before production data is sent.
- Fake adapters and contract tests must exist before vendor-specific production activation.
- No direct vendor SDK/API calls from F1–F10.

**Provisional status:** BACKLOG — requirements documented; implementation not yet evidenced.

## 9. Universal Payment Gateway and subscription/billing

Canonical requirements: `docs/architecture/PROVIDER_ABSTRACTION_CONTRACT_v1.md`.

- **ARCH-T093:** Define canonical Payment Gateway interface and adapter contract suite.
- **ARCH-T094:** Implement database-managed gateway registry, secure credentials and privileged activation.
- **ARCH-T095:** Implement provider-independent subscription/payment ledger integration, signed idempotent webhook inbox and reconciliation.

Billing work:
- **BILL-T001:** Finalize feature-to-plan entitlement matrix.
- **BILL-T002:** Implement plan catalogue and versioned entitlement configuration.
- **BILL-T003:** Implement subscription lifecycle state machine.
- **BILL-T004:** Implement usage event metering and quota checks.
- **BILL-T005:** Implement Plan & Billing account UI.
- **BILL-T006:** Integrate gateway adapters behind the common interface.
- **BILL-T007:** Implement webhook signature verification and idempotency.
- **BILL-T008:** Implement downgrade, expiry, grace and data-preservation rules.
- **BILL-T009:** Implement audited support overrides.
- **BILL-T010:** Test upgrades, failed payments, cancellation, expiry and export.

Acceptance requirements:
- Common create/verify/refund/subscription/webhook/reconciliation operations where supported.
- Provider capability differences explicitly declared.
- Internal plans, subscriptions, payment attempts, invoices, transactions and entitlements remain canonical and gateway-independent.
- Signed, replay-safe, idempotent and out-of-order-safe webhook processing.
- Server-side amount/currency calculation and exact money arithmetic.
- No raw card data stored.
- Test/live credentials separated; no live activation before explicit approval.
- A gateway switch must preserve customer subscription and entitlement history.

**Provisional status:** BACKLOG — design documented; implementation not yet evidenced.

## 10. Quality assurance, security and release acceptance

- **QA-T001:** Test strategy and BRD-to-task-to-code-to-test traceability.
- **QA-T002:** Deterministic financial and inventory golden datasets.
- **QA-T003:** Tenant isolation and authorization test suite.
- **QA-T004:** Upload security, duplicate and parser test suite.
- **QA-T005:** API contract and backward-compatibility tests.
- **QA-T006:** Web responsive, accessibility and browser test suite.
- **QA-T007:** Flutter device, permissions and network test suite.
- **QA-T008:** Feature data-readiness and abstention test suite.
- **QA-T009:** AI evaluation and prompt-injection regression suite.
- **QA-T010:** Load, queue retry and concurrency test suite.
- **QA-T011:** Backup/restore and disaster-recovery drill.
- **QA-T012:** Independent security test before pilot.
- **QA-T013:** Release checklist, rollback plan and support runbook.
- **QA-T014:** Pilot readiness review.
- **QA-T015–T019:** U001–U100 traceability and domain golden tests.
- **QA-T020–T029:** Desktop/mobile browser, Android device, accessibility, persona, independent architecture, owner walkthrough and security reviews.
- **QA-T030:** Validate production capacity against the approved 100,000-user workload.

Additional release gates:
- PHP static analysis and API tests pass.
- MySQL migrations and integration tests pass on a clean database.
- Web typecheck/build/tests pass.
- Flutter analyze/tests/build pass.
- Tenant, role, entitlement and quota tests pass.
- End-to-end scenarios pass with synthetic business datasets.
- AI wrapper adapter contract tests pass.
- Payment webhook and reconciliation tests pass before billing activation.
- No unresolved critical/high security findings.
- Backup restore and rollback are demonstrated.
- Latest GitHub Actions run is green and linked as evidence.
- Pilot readiness is explicitly approved before production launch.

## 11. Recommended execution sequence

1. **Backlog reconciliation:** inspect current source, migrations, tests and latest CI; update every task status with evidence.
2. **Close G3 blockers:** authentication, tenant isolation, production security and operational controls.
3. **Complete G4 foundations:** ingestion, ledgers, data correctness and deterministic golden tests.
4. **Complete F1–F5:** build on trusted data foundation.
5. **Validate F6–F8:** close remaining implementation and regression gaps.
6. **Implement universal AI Gateway:** interfaces, configuration, secret protection, adapters and routing.
7. **Complete F10:** broaden grounded answers and close UI/security/entitlement/testing gates.
8. **F9:** remain parked unless owner authorizes resumption.
9. **Implement Payment Gateway and billing:** provider-independent subscriptions and payment correctness.
10. **Full QA and pilot readiness:** security, performance, recovery, accessibility and owner acceptance.

## 12. Immediate next action

Before starting more feature work, reconcile this register against the live repository:
1. Fetch current task backlog and implementation documents.
2. Inspect current code, database migrations and tests for each apparently completed feature.
3. Fetch the latest GitHub Actions runs and inspect failed jobs/logs.
4. Mark tasks DONE only with passing evidence; otherwise use IN PROGRESS, BLOCKED or BACKLOG.
5. Record commit SHA, test command/workflow run and evidence for every completed task.
6. Identify dependencies and execute the highest-priority unblocked work.


## 14. Full-codebase architect review — 13 December 2026 (first-pass findings)

**Review method:** structured review across five architecture lenses: platform/architecture, application security and tenancy, data/ledger integrity, web/Android integration, and CI/release engineering. The repository tree contained 264 tracked files. The review inspected the current main-branch tree, the API and client CI workflows, key Laravel controllers/middleware/services, representative migrations and feature tests, web/mobile manifests, API routes, architecture/security documents, and the latest available workflow jobs/logs. This is a first-pass review of the codebase, not a claim that every line in all 264 files has been independently audited. Findings below are evidence-led and remain open until fixed and revalidated.

### Critical — fix before further feature work

| ID | Finding | Evidence | Required action | Status |
|---|---|---|---|---|
| ARCH-REV-001 | API CI is failing at PHP syntax validation. | Workflow run `49073737709`, job `150953208951`: PHPStan passed, then syntax check failed at `services/api/database/migrations/2026_12_12_000041_add_f9_source_idempotency.php:3`; the `Illuminate\\Database...` imports contain doubled namespace separators. Formatting, PHPUnit, MySQL migrations/integration tests, container build, compose readiness and backup/restore steps were skipped. | Correct the migration imports; run PHP lint over every PHP file; rerun the complete G3 API workflow and inspect the MySQL stages. | BLOCKED |
| ARCH-REV-002 | Migration sequence contains two migrations with the same `000041` timestamp prefix. | `2026_12_12_000041_add_f9_source_idempotency.php` and `2026_12_12_000041_create_f9_recommendation_history.php`. | Give every migration a unique, strictly ordered timestamp; verify fresh install and rollback/reapply on MySQL 8. Do not change F9 feature scope while correcting migration ordering. | BACKLOG |

### High — architecture and dependency closure

| ID | Finding | Evidence | Required action | Status |
|---|---|---|---|---|
| ARCH-REV-003 | Composer dependency installation is not reproducible. | The inspected API tree has no `services/api/composer.lock`; CI explicitly falls back to `composer update` when the lock file is absent. | Generate and commit a reviewed lock file; make CI use `composer install` only; add dependency audit/update policy. | BACKLOG |
| ARCH-REV-004 | Exact decimal library is used by API controllers but is not declared as a direct API dependency. | `DocumentIntakeController.php` imports `Brick\\Math\\BigDecimal` and `RoundingMode`; inspected `services/api/composer.json` does not declare `brick/math`. | Declare the package directly, lock it, and test clean Composer installation plus exact-decimal financial cases. | BACKLOG |
| ARCH-REV-005 | The universal AI Gateway is requirements-only; document extraction currently calls a configured HTTP endpoint directly. | `DocumentExtractionService.php` reads endpoint/token config and issues an HTTP multipart request itself. The provider abstraction contract requires feature modules to use a central gateway. | Route extraction through the shared provider-neutral gateway/capability adapter; retain schema validation, secret protection, privacy approval and fake-adapter contract tests. No vendor production activation without owner approval. | BACKLOG |
| ARCH-REV-006 | F10 is still a limited evidence-availability / deterministic workflow, not the complete cross-business decision assistant. | `DecisionAssistantController.php` currently registers F6 product profitability, F7 expenses and F8 complaints as sources; provider generation is disabled. | Expand only to verified source domains (sales, cash flow, customer and supplier) after ledger/permission contracts are ready; provide deterministic answers, source-level evidence and abstention. | IN PROGRESS |
| ARCH-REV-007 | Role/permission policy is currently a small static role-to-grant map; full resource and action matrix is not yet evidenced. | `config/authorization.php` defines broad OWNER/ADMIN/MANAGER/ACCOUNTANT/INVENTORY_OPERATOR/VIEWER grants; middleware checks role grants. | Reconcile the full permission matrix with route policy coverage, business/branch scoping, sensitive data, approval limits and background jobs; add positive and negative tests for every role/action family. | IN PROGRESS |

### Release and test evidence

- Latest inspected G3 API workflow run: **FAILURE** (run `49073737709`); failure is confirmed above. Later API test, MySQL and container steps did not execute.
- Latest inspected G3 client run: **SUCCESS** (run `49073523049`, commit `677be8c...`), but it is not evidence for the current main HEAD. Re-run web and Android checks on the current HEAD after the next code change.
- Latest inspected G2 architecture validation run: **SUCCESS** (run `49086697032`), validating the documentation/index change only; it is not a full application acceptance run.
- Do not mark G3, G4, F6, F7, F8 or F10 fully accepted based on these results. MySQL integration, full regression, security and end-to-end evidence remain outstanding.

### Review scope follow-up still required

1. Complete file-by-file audit of all API controllers/services/models/middleware and every migration, including FK/index/tenant-scope invariants.
2. Complete route-to-permission-to-entitlement coverage audit, including branch scope and all asynchronous/queue/file/export paths.
3. Complete feature-by-feature review of F1–F8 code against its specification and golden datasets (F9 remains PARKED and is not to be advanced).
4. Complete web and Flutter screen/API parity, session expiry, upload/retry, history and accessibility review.
5. Complete infrastructure review of Docker, storage, queue, backups, observability, secrets, deployment and recovery runbooks.
6. Run clean-install Composer, MySQL 8 migration/rollback, API, web, Flutter, Android emulator, tenant/role/entitlement and end-to-end tests on the same current commit.
7. Record each confirmed finding with severity, exact file/line, fix commit and retest evidence; close only after evidence passes.

**Review conclusion:** the repository has meaningful platform, ledger, feature and client foundations, but the current evidence does not support calling the application production-ready or the pending register reconciled. The immediate blocker is the PHP migration syntax failure. F9 remains PARKED.

## 13. Completion policy

- A commit is not proof of completion.
- A passing isolated test is not proof of end-to-end completion.
- Documentation is not implementation.
- A feature is complete only when its acceptance criteria, security boundaries and regression tests pass.
- A project phase is complete only when its agreed exit criteria are evidenced.
- F9 remains PARKED until the owner explicitly changes that instruction.


---

## 15. Single-pick execution checklist — work one task at a time

**How to use this list**

- Select the first unchecked task in the sequence below. Work on that task only; do not start the next task until its acceptance checks pass.
- A task is **DONE** only after the code/documentation is committed and its stated verification evidence is recorded against the same commit. A commit alone is not proof.
- If a task fails verification, keep it open, fix it, and rerun the failed checks. Record blockers without silently skipping them.
- When a task is completed, record the commit SHA, test/workflow run and result in this file, then tick its checkbox.
- Subtasks may be split further during implementation, but do not mark the parent task DONE until all acceptance checks pass.
- F9 is excluded from this execution queue and remains **PARKED** unless the owner explicitly authorizes it.
- Provider production activation, live payments and production deployment require separate owner approval and credentials.

### Phase A — restore a reliable build and database baseline

- [x] **A01 — Fix the failing PHP migration syntax.** Correct malformed namespace imports in `services/api/database/migrations/2026_12_12_000041_add_f9_source_idempotency.php`. Verify PHP lint on the file and all API PHP files.  
  **Accept when:** full PHP syntax validation passes on the committed code.
- [x] **A02 — Resolve duplicate migration timestamps.** The two `2026_12_12_000041_` migrations now have unique ordered prefixes (`000041` and `000042`). MySQL 8 migration smoke on run `49120197217` passed fresh migration, rollback of the latest four migrations, and re-apply. The follow-up F9 demand-status compatibility migration is tracked separately under A05.  
  **Evidence:** run `49120197217`, commit `e4cddb58b1766cb3d6059210bb814af5823d4f63`.
  **Accept when:** fresh MySQL 8 migration, rollback where supported, and re-apply pass.
- [x] **A03 — Add and commit Composer dependency lock.** `services/api/composer.lock` is committed and CI uses deterministic `composer install` with no `composer update` fallback. Reproducible Composer installation passed in run `49120197217`.  
  **Evidence:** run `49120197217`; lock blob `9d4bc766db0ea0477af2ca6ef109ad2d9cce1b28`.
  **Accept when:** clean install succeeds from the committed lock file.
- [x] **A04 — Declare direct decimal dependency.** Declared `brick/math:^0.14` directly in `composer.json`; the committed lock contains `brick/math` 0.14.8. Exact-decimal unit coverage and the document-review rounding API test ran in the PHPUnit suite without individual failures; reproducible Composer install passed.  
  **Evidence:** run `49120197217`; `composer.json` blob `ea663763ef3044efae53bd89dc5b41bdf1a406ea`; lock blob `9d4bc766db0ea0477af2ca6ef109ad2d9cce1b28`.
  **Accept when:** refreshed lock is committed, clean dependency install and decimal unit/API tests pass.
- [x] **A05 — Run and fix the complete API CI pipeline.** Fixed the previously observed F7/F9/F10 regressions and completed the full validation pipeline on commit `c46df62497719c08aafb9e1b15fed571b4bc6c8e`.  
  **Evidence:** GitHub Actions run `49354751240` — API, web and Android jobs all succeeded. API steps passed PHPStan, PHP syntax, Pint formatting, feature tests, MySQL fresh/rollback/reapply migration smoke, MySQL feature/transactional integration tests, API Docker image build, Docker Compose API readiness, and encrypted MySQL backup plus isolated restore. Web API contract tests, type-check and production build passed. Flutter static analysis, widget tests, debug APK build and Docker Android emulator smoke test passed.  
  **Acceptance:** PASS for the checks listed in run `49354751240`; this does not by itself close the separate feature-specific or production-readiness tasks.
- [ ] **A06 — Establish a repeatable clean-checkout baseline.** Document and execute the supported local/CI setup from a clean checkout without relying on untracked files or generated local state.  
  **Accept when:** a clean environment can install dependencies and run the documented baseline checks.

### Phase B — close platform, identity and security foundations (G3)

- [~] **B01 — Complete authentication lifecycle (IN PROGRESS).** Existing API has registration/login, email verification and password recovery challenges, absolute/idle session expiry, logout and per-session revocation. Confirmed gaps: no refresh-token endpoint/rotation; login does not require verified email; current API tests do not yet prove refresh replay handling or concurrent refresh/session races; web/Flutter end-to-end lifecycle parity is not evidenced. Implement and test these gaps before acceptance.  
  **Accept when:** registration, verified/unverified login policy, recovery, expiry, refresh rotation/reuse revocation, logout, revocation and concurrent-session positive/negative tests pass on API plus web/Flutter clients.
- [~] **B02 — Workspace/business membership lifecycle (IN PROGRESS).** Existing workspace creation/listing and `X-Workspace-ID` membership resolution retained. Added invitation persistence with hashed one-time token, invited-identity matching, 7-day expiry, atomic single-use acceptance, invitation revocation, member listing, role changes, member revocation (including business/branch access cleanup and session revocation), and audit events. Existing business allow-list and branch allow-list grant/revoke endpoints remain in place. **Still open:** notification/email delivery for invitation tokens; branch create/list/select lifecycle and explicit branch-scoped route coverage; workspace switching/client parity; broader lifecycle and race-condition tests.  
  **Accept when:** API/client tests prove workspace/business/branch access is denied without an active authorized membership, invitation lifecycle is delivered securely and replay-safe, and switching/branch selection work end to end.
- [~] **B03 — Complete route/resource authorization matrix (IN PROGRESS).** Added an explicit deny-by-default SUPPORT role (no standing workspace permissions), a read-only generic STAFF role, and `docs/security/G3_B03_AUTHORIZATION_MATRIX.md` mapping canonical roles, permissions, business/branch/file/export/job rules and the support break-glass boundary. Added `AuthorizationRoleMatrixTest` for support denial and staff read-vs-write behavior. **Still open:** generated coverage across every registered API route and resource, positive/negative integration tests for all canonical roles, branch/export/file/job endpoint audit, and CI validation.  
  **Accept when:** generated route-to-permission coverage and positive/negative authorization tests pass.
- [ ] **B04 — Complete tenant isolation across execution paths.** Check database queries, API, jobs, queues, cache, files, search, reports and exports.  
  **Accept when:** cross-tenant and cross-business access tests pass for every implemented path; absent paths are recorded as not yet exposed.
- [ ] **B05 — Complete feature entitlement enforcement.** Verify each feature can be independently purchased/enabled and works without other paid features.  
  **Accept when:** API and client tests prove allowed/denied access and independent feature operation.
- [ ] **B06 — Harden file and storage security.** Validate MIME/content, size limits, malicious-file scanning/quarantine, private storage, signed access, encryption, retention and deletion.  
  **Accept when:** hostile-file and unauthorized-download tests pass.
- [ ] **B07 — Complete privacy and sensitive-data controls.** Define consent, employee visibility, data minimization, retention, export and deletion behavior.  
  **Accept when:** role/privacy tests and documented policy decisions are approved.
- [ ] **B08 — Complete audit and operational safety.** Ensure sensitive changes are attributable and immutable enough for audit; redact secrets and personal document content from logs.  
  **Accept when:** audit, redaction and access tests pass.
- [ ] **B09 — Finish backup and restore verification.** Execute an isolated MySQL restore drill; define retention, key handling and approved RPO/RTO.  
  **Accept when:** restored data is verified and the runbook records measured recovery evidence.
- [ ] **B10 — Finish observability and incident readiness.** Configure real log/metric destinations, actionable alerts, ownership, acknowledgement and incident/rollback drills.  
  **Accept when:** production-like alert delivery and incident drill pass.
- [ ] **B11 — Complete deployment and recovery controls.** Validate environment configuration, TLS/proxy/CORS, secrets, migrations, health checks, rollback and disaster recovery.  
  **Accept when:** repeatable staging deployment and recovery rehearsal pass.

### Phase C — complete ingestion and canonical business data (G4)

- [ ] **C01 — Complete source-file lifecycle and upload recovery.** Validate multipart uploads, size/type limits, resumability, retries, content hashes, immutable revisions and quarantine.  
  **Accept when:** interrupted, duplicate, malformed and hostile upload tests pass on web and Android.
- [ ] **C02 — Complete spreadsheet parsing.** Support validated CSV/XLS/XLSX parsing with bounded resource use, safe archive/XML handling and column mapping.  
  **Accept when:** representative and adversarial fixtures pass.
- [ ] **C03 — Implement OCR/document extraction through the shared AI Gateway.** Remove direct configured-endpoint calls from `DocumentExtractionService`; preserve provider-neutral routing and provenance.  
  **Accept when:** fake-adapter contract tests and extraction fixtures pass; no feature calls a vendor SDK/endpoint directly.
- [ ] **C04 — Complete extraction review and correction.** Provide confidence, source-page/coordinate evidence, deterministic totals/tax checks, human correction, approve/reject and audit history.  
  **Accept when:** low-quality, multi-page, conflicting and corrected-document fixtures pass.
- [ ] **C05 — Complete product/unit catalogue integrity.** Validate aliases, confirmed unit conversions, pack sizes, SKU uniqueness and tenant/business constraints.  
  **Accept when:** duplicate, conversion and cross-tenant tests pass.
- [ ] **C06 — Complete supplier and customer master workflows.** Add scoped associations, identity review, reversible merge and privacy-safe contact handling.  
  **Accept when:** identity, duplicate and authorization tests pass.
- [ ] **C07 — Complete purchase and supplier-return lifecycle.** Cover purchase, partial receipt, over/under receipt, supplier return and reversal.  
  **Accept when:** transactional MySQL tests prove quantities, idempotency and audit correctness.
- [ ] **C08 — Complete sales, fulfilment and customer-return lifecycle.** Cover partial fulfilment, stock-out, returns and compensating reversals.  
  **Accept when:** MySQL concurrency and stock-integrity tests pass.
- [ ] **C09 — Complete inventory movement and costing.** Validate immutable movements, stock counts, reason-coded adjustments, warehouse/branch scope, weighted-average cost and COGS.  
  **Accept when:** golden datasets and reconciliation tests match expected stock and cost.
- [ ] **C10 — Complete expense, payment and cashbook records.** Cover receipts, bank lines, partial/multiple allocations and unmatched reconciliation.  
  **Accept when:** exact-money, duplicate, reversal and reconciliation fixtures pass.
- [ ] **C11 — Complete employee, shift, task and complaint source records.** Enforce role access, consent and retention from the source layer.  
  **Accept when:** authorization and source-integrity tests pass.
- [ ] **C12 — Complete ledger reconciliation and concurrency suite.** Exercise transaction boundaries, idempotency, reversals, concurrent writes and reconciliation on MySQL 8 using multiple connections.  
  **Accept when:** no duplicate financial/stock effects or invariant violations occur.

### Phase D — complete and accept F1–F8 independently

For every feature below, verify its own API, database migrations, calculations, UI, entitlement, tenant/role security, empty/partial-data behavior and regression suite. A feature must remain usable when other paid features are disabled.

- [ ] **D01 — F1 Profit Leakage Detector.** Complete supported leakage rules, eligibility/data coverage, ranking, evidence drill-down and acknowledge/assign/dismiss/resolve lifecycle.  
  **Accept when:** golden scenarios and false-positive/missing-data tests pass.
- [ ] **D02 — F2 Supplier Price Intelligence.** Complete comparable landed-price basis, supplier-product history, normalized comparison, outlier/trend analysis and review workflow.  
  **Accept when:** unit/pack/tax/discount/freight and product-matching fixtures pass.
- [ ] **D03 — F3 Customer Retention Analysis.** Complete identity rules, anonymous-sale handling, new/repeat/lapsed metrics, cohorts, trends and reversible identity review.  
  **Accept when:** sparse history, duplicate identity, return and anonymous-sale fixtures pass.
- [ ] **D04 — F4 Cash-Flow Analysis.** Complete posted inflow/outflow, account balances, receivable/payable ageing, assumptions-labelled outlook and reconciliation drill-down.  
  **Accept when:** partial payment, invoice-only, unmatched and duplicate bank-line fixtures pass.
- [ ] **D05 — F5 Employee Productivity Analysis.** Complete approved role/task metrics, hours normalization, attribution safeguards and privacy/visibility controls.  
  **Accept when:** unequal hours, missing shifts, role differences and access tests pass.
- [ ] **D06 — F6 Product Profitability Analysis.** Reconcile current implementation; validate COGS, weighted-average cost, returns, discounts, tax, wastage, opening balances and missing-cost behavior.  
  **Accept when:** financial golden datasets, MySQL integration, entitlement and tenant tests pass.
- [ ] **D07 — F7 Expense Leak Detector.** Validate duplicate expense, spend spike and recurring expense change detection, evidence drill-down, correction and dismissal workflows.  
  **Accept when:** scenario, false-positive, entitlement, tenant and MySQL tests pass.
- [ ] **D08 — F8 Customer Complaint Analysis.** Complete channel/category/severity classification, trend/theme, resolution metrics, case workflow and sensitive-text controls.  
  **Accept when:** duplicate, ambiguous, low-confidence, missing-source and privacy tests pass.
- [ ] **D09 — F1–F8 cross-feature independence verification.** Disable other paid features one at a time and verify each feature remains functional and data-safe.  
  **Accept when:** automated entitlement matrix passes for all eight features.

### Phase E — universal AI Gateway and F10

- [ ] **E01 — Implement canonical AI Gateway contract (ARCH-T088).** Define internal interfaces, DTOs, capability declarations, normalized errors and fake-adapter contract tests.  
  **Accept when:** feature code depends only on the internal interface.
- [ ] **E02 — Implement provider/model registry and routing profiles (ARCH-T089).** Store provider, model, endpoint, capability, state and routing centrally with privileged administration.  
  **Accept when:** configuration can be validated, activated and rolled back without feature-code edits.
- [ ] **E03 — Implement credential and secret controls (ARCH-T090).** Add encrypted/secret-manager references, rotation and redacted audit.  
  **Accept when:** secrets are write-only and never appear in API responses, logs or client bundles.
- [ ] **E04 — Implement adapters, capability-aware routing and resilience (ARCH-T091).** Add sandbox adapters, approved fallback, timeouts, bounded retries, rate limits and circuit breakers.  
  **Accept when:** fake and provider-sandbox contract tests pass.
- [ ] **E05 — Implement usage, cost, quota and health telemetry (ARCH-T092).** Track usage, latency, failures and available cost without storing sensitive prompts unnecessarily.  
  **Accept when:** quotas, telemetry redaction and provider-health tests pass.
- [ ] **E06 — Route all AI-dependent services through the gateway.** Audit the full codebase for direct vendor SDK/endpoint calls, including document extraction and future feature adapters.  
  **Accept when:** no feature/service bypasses the gateway and the search/audit evidence is recorded.
- [ ] **E07 — Complete F10 grounded business-data coverage.** Add only verified source domains (sales/revenue, margins, cash flow, customer, supplier, inventory/product, expenses and complaints as available).  
  **Accept when:** each supported question has deterministic expected answers, source evidence, freshness/coverage and abstention tests.
- [ ] **E08 — Complete F10 security and interaction lifecycle.** Finish role-aware retrieval, prompt-injection/data-exfiltration defenses, web/Android history, feedback and owner-confirmed proposals.  
  **Accept when:** cross-tenant, role, quota and end-to-end tests pass; no operational action is executed automatically.
- [ ] **E09 — Complete F10 acceptance.** Run API/MySQL, web build, Flutter analysis/tests and end-to-end business scenarios on the same commit.  
  **Accept when:** all checks pass and owner-facing evidence is recorded. F10 remains IN PROGRESS until then.

### Phase F — universal Payment Gateway and billing

- [ ] **F01 — Define canonical Payment Gateway contract (ARCH-T093).** Define provider-neutral operations, DTOs, capabilities and fake-adapter tests.  
  **Accept when:** subscription/domain code has no vendor-specific dependency.
- [ ] **F02 — Implement gateway registry and secure activation (ARCH-T094).** Add database-backed gateway configuration, encrypted credentials, test/live separation and audited activation/rollback.  
  **Accept when:** secrets and environment separation tests pass.
- [ ] **F03 — Implement provider-independent subscription/payment ledger (ARCH-T095).** Add signed webhook inbox, idempotency, replay/out-of-order handling and reconciliation.  
  **Accept when:** duplicate/replayed/out-of-order events cannot duplicate or regress financial effects.
- [ ] **F04 — Finalize plans and independent feature entitlements (BILL-T001–002).** Define versioned plan catalogue, feature entitlements, quotas and upgrade/downgrade rules.  
  **Accept when:** server-side entitlement matrix tests pass.
- [ ] **F05 — Implement subscription lifecycle and usage metering (BILL-T003–004).** Cover trial, active, past due, grace, cancelled, expired and quota enforcement.  
  **Accept when:** lifecycle transition and usage tests pass.
- [ ] **F06 — Complete Plan & Billing UI (BILL-T005).** Display plan, enabled features, usage, payment/subscription status and permitted actions.  
  **Accept when:** web and Android states match server entitlements.
- [ ] **F07 — Integrate gateway adapters and billing events (BILL-T006–007).** Add sandbox checkout/status/refund where supported and secure webhook processing.  
  **Accept when:** sandbox end-to-end tests pass without storing raw card data.
- [ ] **F08 — Complete downgrade, grace, cancellation and support controls (BILL-T008–009).** Preserve customer data and audit all privileged overrides.  
  **Accept when:** lifecycle, access and audit tests pass.
- [ ] **F09 — Complete billing acceptance (BILL-T010).** Test successful/failed payments, retries, cancellation, expiry, refund, gateway switch and export.  
  **Accept when:** provider switch preserves internal subscriptions and entitlement history.

### Phase G — web, Android, scale and release acceptance

- [ ] **G01 — Complete web screen and workflow parity.** Finish onboarding, business setup, upload/review, masters, transactions, ledgers, feature workspaces, reports, settings, approvals and billing.  
  **Accept when:** responsive browser workflow tests pass for all released capabilities.
- [ ] **G02 — Complete Flutter/Android workflow parity.** Finish authentication, upload/recovery, review, masters, business workflows, feature screens, history, settings and billing.  
  **Accept when:** Android build, analyzer, widget and device/network tests pass.
- [ ] **G03 — Complete accessibility and failure-state coverage.** Test keyboard/focus, screen readers, contrast, touch targets, poor network, retries, interrupted sessions and restored state.  
  **Accept when:** agreed accessibility and failure-state checks pass on web and Android.
- [ ] **G04 — Run full end-to-end business journeys.** Exercise a new workspace from upload through reviewed posting, ledgers, each independently entitled feature, decision assistant and billing sandbox.  
  **Accept when:** expected outcomes reconcile to the golden datasets and no tenant/role/entitlement regression occurs.
- [ ] **G05 — Run performance and 100,000-user capacity validation.** Establish realistic workload assumptions; load-test API, database, queues, storage and reporting; tune bottlenecks.  
  **Accept when:** measured results meet owner-approved throughput/latency/error and cost targets. Do not claim 100k capacity without evidence.
- [ ] **G06 — Complete independent security and architecture review.** Review authentication, tenant isolation, authorization, uploads, secrets, AI data handling, payments, dependencies and deployment.  
  **Accept when:** critical/high findings are fixed or explicitly risk-accepted by the owner and retested.
- [ ] **G07 — Complete staging release rehearsal.** Deploy from a clean commit, run migrations, smoke tests, backup, restore, rollback and monitoring checks.  
  **Accept when:** release/rollback evidence is recorded for the same release candidate.
- [ ] **G08 — Obtain owner acceptance and production approval.** Present known limitations, operating cost, privacy/provider approvals, support/incident ownership and deployment plan.  
  **Accept when:** explicit approval is recorded. Do not activate live providers or production billing before this gate.

### Current starting point

A01 is verified complete on commit `c19d5ba558306464da57f209e87cf006a58d50f1`. A02 was explicitly skipped by the owner on 2026-12-13; its migration filename fix is committed, but its MySQL fresh/rollback/reapply acceptance remains unverified. Do not treat A02 as complete. Owner authorized proceeding to A03. Resume A02 later before declaring the database baseline complete.

**Execution log template (append one entry per completed task):**

| Task | Commit SHA | Verification run / command | Result | Date | Notes |
|---|---|---|---|---|---|
| A01 | `c19d5ba558306464da57f209e87cf006a58d50f1` | G3 API Foundation run `49092285849`, job `151011305723`, PHP static analysis + PHP syntax check | PASS — PHP syntax step succeeded on the tested commit; later feature tests were still running at the time of status check | 2026-12-13 | Corrected malformed migration imports; A01 acceptance met. Full API workflow completion is tracked separately under A05. |
