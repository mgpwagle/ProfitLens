# ProfitLens — Full Consolidated Defect & Release-Gap Register

**Review date:** 25 December 2026  
**Repository:** `mgpwagle/ProfitLens`  
**Branch/head:** `main` / `50e90ae7bd191395fca62ec45e33b6d1f9e8bad0`  
**Review lenses:** Architect, Security, QA, authorized Ethical Hacker (static review)  
**Purpose:** Consolidate confirmed code/CI defects, previously recorded architecture/security findings, and outstanding feature/platform acceptance gaps in one tracking document.

## How to read this register

- **Confirmed defect** means current source or the latest inspected CI log directly demonstrates it.
- **Open / needs retest** means a prior review found it, but current source/test evidence has not yet established closure.
- **Acceptance gap** means required functionality or proof is not yet evidenced; it is not necessarily a broken implementation.
- **Historical resolved** means the earlier specific defect no longer appears in the current tree or later CI passed that check. It still needs the relevant full acceptance evidence.
- This is a consolidated first-pass register, not a claim that every line of every tracked file has been audited. Do not close items from code presence alone.

## A. Immediate CI and code defects

| ID | Priority | Finding | Evidence / current status | Required fix and closure evidence |
|---|---|---|---|---|
| CI-001 | P1 | Domain BO architecture test fails | **Confirmed.** G3 API run #51728496430: BusinessPayment BO has Request, response generation and DB facade dependencies; DocumentIntake BO has Request, Controller inheritance/dependency, response generation and DB facade dependencies. | Move SQL/transactions/locks/tenant scoping into repositories; validation/auth/HTTP mapping into workflow handlers; BOs domain-only. Keep architecture test strict and pass it. |
| PAY-001 | P1 | BusinessPayment is not migrated to the required repository/workflow architecture | **Confirmed.** `BusinessPaymentBusinessObject.php` still contains Request, response(), abort/HTTP and DB persistence. Dedicated repository migration is not evidenced in current tree. | Complete dedicated repository, domain-only BO, workflow handler, thin controller. Preserve routes and response contracts. |
| DOC-001 | P1 | DocumentIntake is not migrated to the required repository/workflow architecture | **Confirmed.** `DocumentIntakeBusinessObject.php` still extends/depends on Controller and uses Request, HTTP responses and DB. No dedicated DocumentIntakeRepository is present in current tree. | Dedicated repository + workflow handler + domain-only BO + thin controller. Preserve extraction/review lifecycle and audit. |
| F2-001 | P1 | F2 intelligence repository contract test fails | **Confirmed.** G3 API run #51728496430, `F2BusinessObjectContractTest::test_f2_intelligence_bo_is_domain_only_and_uses_its_dedicated_repository`. Repository contract assertion fails. | Inspect all query paths; enforce explicit workspace and business predicates, correct lock/transaction ownership. Rerun F2 unit and tenant integration tests. |
| F3-001 | P1 | F3 cross-tenant drilldown returns 403 where test expects 404 | **Confirmed.** Same CI run, `F3CustomerRetentionTest::test_retention_segments_drilldown_and_reversible_identity_merge_are_tenant_scoped`, test line 103. | Trace route middleware → workspace/business authorization → workflow/repository. Restore anti-enumeration behavior for inaccessible tenant-owned resource without turning legitimate permission denials into 404. |
| FIN-001 | P2 | BusinessPayment idempotency comparison converts money to float | **Confirmed code smell from prior review; impact not yet reproduced.** `number_format((float) ...)` is used for amount comparison. | Use exact decimal normalization/comparison; test precision, maximum supported amount, currency and same-key/different-payload replay. |
| ARCH-001 | P2 | WorkspaceScope BO contains HTTP abort helpers | **Confirmed in prior source review; current recheck required.** `WorkspaceScopeBusinessObject` uses `abort_unless` in workspace/member/business/branch checks. | Raise domain exceptions/results; map them to HTTP status in workflow/controller. Add domain and API mapping tests. |
| SEC-001 | P2 | DocumentIntake parser dispatch relies on original filename extension | **Confirmed code path; exploitability not established.** Intake chooses parser format from filename extension. | Validate content signature/MIME and parser compatibility against stored bytes; enforce size/page limits, quarantine and fail-closed behavior. Test spoofed extension/MIME and malformed/hostile files. |
| ARCH-002 | P2 | Generic Table BO facade remains a persistence escape hatch | **Confirmed design exposure; complete call-site inventory outstanding.** `AbstractFeatureBusinessObject` exposes generic table operations via `TableBusinessObjectRegistry`. | Inventory feature BOs; migrate complex/financial verticals to dedicated repositories; keep generic CRUD only for simple tables. Add source architecture contracts. |
| F4-001 | P1 | F4 payment integration and end-to-end ledger correctness not fully verified | **Open / verification gap.** F4 repository/BO/workflow exists, but legacy BusinessPayment migration and allocation/posting/reversal integration remain open. | Test payment posting, account movements, allocations, reversals, idempotency, concurrent writes and rollback on MySQL. |
| F4-002 | P2 | F4 frontend integration incomplete | **Open.** Backend drilldowns and reconciliation endpoints exist; full web/Flutter workflow parity is not evidenced. | Complete account, cash movement, statement import, matching/reconciliation and drilldown screens on web/Android. |
| F4-003 | P1 | F4 MySQL migration lifecycle and full CI not green | **Open.** Migration smoke test passed in an earlier run, but fresh full CI and rollback/reapply proof are not established. | Run clean MySQL 8 install, rollback/reapply and transactional integration suite on same commit. |

## B. Platform, authentication, authorization and tenant isolation

| ID | Priority | Finding / gap | Status | Required closure evidence |
|---|---|---|---|---|
| AUTH-01 | P1 | Account verification and recovery end-to-end acceptance | Prior API CI passed; local Mailpit flow was deferred. | Test delivery, expiry, one-time use, replay, rate limits and recovery on a real test mail transport. |
| AUTH-02 | P1 | Session lifecycle not fully accepted | API CI implementation passed previously; web/Android integration, replay/concurrency tests and owner walkthrough remained pending. | Web and Flutter login/logout/expiry/revocation tests; refresh/replay/concurrency behavior; owner acceptance. |
| TENANT-02 | P1 | Tenant isolation across all execution paths incomplete | Prior review fixed OutboxService/InboxProcessor workspace validation, exception namespaces, route policy tests and cross-tenant file-delete protection; cache, exports, analytics and other async/file/business paths remain to be reconciled. | Enumerate every API route, query, queue job, cache key, file, export, search and analytics read/write; add cross-workspace/business/branch negative tests. |
| AUTHZ-01 | P1 | Route/resource/action permission matrix not fully executable | **Open.** Static role-to-grant map and authorization matrix exist; complete endpoint/resource coverage is not evidenced. | Route enumeration in CI; deny-by-default permission mapping; tests for Owner/Admin/Manager/Accountant/Inventory Operator/Viewer/Staff/Support and branch scope. |
| AUTHZ-02 | P1 | Business and branch access scope needs complete verification | **Open.** Policy requires explicit business assignment and branch allow-list; implementation coverage is incomplete. | Verify owner/admin branch restrictions, membership changes, invitations, role ceiling, branch switching and cross-branch isolation. |
| AUTHZ-03 | P1 | Export, background job and file-download authorization parity | **Open.** These paths must use same authorization rules as source APIs. | Cross-tenant/role tests for each export, queue job, file preview/download/delete and generated report. |
| AUTH-03 | P2 | Invitation, membership, owner transfer and high-risk approval controls | **Acceptance gap.** Owner-only transfer/recent MFA and configurable dual control are policy requirements; thresholds remain unresolved. | Approve thresholds and test inviter role ceiling, active branch membership, owner transfer and audited high-risk operations. |
| SEC-02 | P1 | File and object-storage security baseline not fully proven | **Acceptance gap.** Private storage, quarantine, malware scanning, signed access, encryption, retention and deletion require evidence. | Upload threat tests, scanner fail-closed tests, authorized short-lived URL tests, object ownership checks, key/retention tests. |
| SEC-03 | P1 | Privacy, consent, retention, export and deletion controls incomplete | **Acceptance gap.** Data classes and legal retention policy not fully approved/implemented. | Data inventory, consent and employee visibility rules, retention/deletion workflow, legal-hold safeguards and audit evidence. |
| SEC-04 | P2 | Sensitive-data and secret redaction across logs/audit not fully verified | **Acceptance gap.** | Prove no credentials, raw invoice images, payment secrets or sensitive prompt/document contents leak into logs; audit access and privileged changes. |
| SEC-05 | P2 | Dependency and supply-chain security review incomplete | **Acceptance gap.** | Dependency audit, patch policy, lockfile reproducibility and SBOM/security scanning. |
| SEC-06 | P2 | Prompt injection and untrusted document content controls need full verification | **Acceptance gap.** | Treat OCR/document text as untrusted data; tests for prompt injection, tool/action escalation and cross-tenant data exfiltration. |

## C. Database, migration, ledger and ingestion gaps

| ID | Priority | Finding / gap | Status | Required closure evidence |
|---|---|---|---|---|
| DB-01 | P1 | Full MySQL 8 migration install/rollback/reapply not proven on current main | **Open.** Latest inspected CI had migration smoke pass but skipped broader MySQL integration after PHPUnit failed. | Clean database install, rollback/reapply, FK/index checks and full migration suite. |
| DB-02 | P1 | Multi-connection transaction/concurrency coverage incomplete | **Open.** | Test simultaneous stock/payment allocations, locks, duplicate posting, reversals and deadlock/retry behavior on MySQL 8. |
| LED-01 | P1 | Canonical purchase/receipt/return ledger lifecycle not fully accepted | **Acceptance gap.** | Purchase vs goods receipt separation; partial/over/under receipt; supplier returns and reversals; immutable movement history. |
| LED-02 | P1 | Sales/fulfilment/return ledger lifecycle not fully accepted | **Acceptance gap.** | Itemized sale, partial fulfilment, stock-out, sales returns and compensating reversals; no duplicate stock decrement. |
| LED-03 | P1 | Inventory movement and costing invariants need full golden-data validation | **Acceptance gap.** | Branch-scoped immutable movements, opening stock provenance, stock count/adjustment, weighted-average cost, COGS and sale-line cost snapshots. |
| LED-04 | P1 | Expense/payment/cashbook reconciliation lifecycle incomplete | **Acceptance gap.** | Receipts, bank lines, partial/multiple allocations, unmatched items, reversals and idempotency. |
| ING-01 | P1 | Upload lifecycle and recovery incomplete | **Acceptance gap.** | Multipart/resumable upload, retry, content hash, immutable original/revisions, duplicate/concurrent duplicate protection and quarantine. |
| ING-02 | P1 | CSV/XLS/XLSX parser safety and completeness not fully accepted | **Acceptance gap.** | Column mapping, bounded memory/time, safe archive/XML handling, malformed workbook and hostile-file tests. |
| ING-03 | P1 | OCR/document extraction bypasses universal AI Gateway | **Prior review confirmed direct configured HTTP endpoint in DocumentExtractionService; current recheck needed.** | Provider-neutral gateway, capability routing, fake adapter contract tests, privacy approval, secret handling. |
| ING-04 | P1 | Extraction review/correction and source provenance not fully accepted | **Acceptance gap.** | Confidence, source page/coordinates, deterministic totals/tax validation, human correction, approve/reject and immutable audit. |
| ING-05 | P1 | Idempotent posting from reviewed documents not fully proven | **Acceptance gap.** | Duplicate/replay/concurrency tests proving no duplicate ledger effects; rollback after partial failure. |
| DATA-01 | P2 | Product/unit catalogue and supplier/customer master integrity | **Acceptance gap.** | Tenant/business-scoped SKU uniqueness, aliases, confirmed unit/pack conversions, supplier-product mapping and customer identity review/reversible merge. |
| DATA-02 | P2 | Employee/shift/task/complaint source records and privacy rules | **Acceptance gap.** | Source-level access controls, consent/visibility, retention and attribution integrity. |

## D. Feature completion and validation gaps

These entries describe feature acceptance gaps, not a claim that every listed capability is entirely absent. Reconcile each against current migrations, API, BO/repository, web, Flutter and tests before implementation.

| ID | Priority | Feature | Known outstanding acceptance work |
|---|---|---|---|
| F1-ACC | P1 | Profit Leakage Detector | Reconcile taxonomy and eligibility; margin deterioration, supplier cost/sell-price mismatch, discount/returns/wastage/adjustment alerts; ranking/confidence; evidence drilldown; assign/acknowledge/dismiss-with-reason/resolve; false-positive and missing-cost tests. Earlier review found persistence/settings/history using generic Table BOs and BO coordinating persistence/transactions; confirm whether dedicated repository migration is complete. |
| F2-ACC | P1 | Supplier Price Intelligence | Normalize unit/pack size, tax-inclusive/exclusive, discount/freight/landed cost; supplier-product history; comparison/outlier/trend dashboard; follow-up workflow; pack-size and product-match edge tests. Current CI contract failure F2-001 is a blocker. |
| F3-ACC | P1 | Customer Retention | Define new/repeat/lapsed and anonymous-sale behavior; cohort/retention metrics; privacy-safe drilldown; reversible identity merge; cross-tenant 403/404 behavior. Current CI failure F3-001 is a blocker. |
| F4-ACC | P1 | Cash Flow | Validate posted actual inflow/outflow, balances, receivable/payable ageing, forecast assumptions, account/statement/reconciliation drilldown, unmatched bank lines and partial/multiple allocations; frontend and MySQL integration gaps above. |
| F5-ACC | P1 | Employee Productivity | Approved role/task measures, hours normalization, sales/service attribution only where reliable, owner/manager permissions, sensitive data masking, consent and retention. |
| F6-ACC | P2 | Product Profitability | Validate WAC/COGS, returns, discounts, tax, wastage, opening balances and missing-cost behavior against deterministic golden datasets; verify API/web/mobile/entitlements and MySQL. |
| F7-ACC | P2 | Expense Leak Detector | Validate duplicate expense, spend spike, recurring expense change, evidence drilldown, acknowledge/dismiss/correction and tenant/entitlement controls. |
| F8-ACC | P2 | Customer Complaint Analysis | Validate channels/categories/severity, confidence, trends/themes, resolution-time metrics, case workflow, sensitive-text access, retention and low-sample safeguards. |
| F9-STATUS | PARKED | Smart Purchasing Assistant | **Do not resume or modify** until owner explicitly authorizes. |
| F10-ACC | P1 | AI Business Decision Assistant | Current scope was limited to F6/F7/F8 sources with provider generation disabled. Expand only to verified sales, margin, cash-flow, customer and supplier sources; source citations, formulas, freshness, confidence, assumptions and abstention; web/Android history and feedback; role/tenant/prompt-injection controls; server-side entitlements/quotas. |

## E. Shared provider, billing and subscription gaps

| ID | Priority | Finding / gap | Status / closure evidence |
|---|---|---|---|
| AI-01 | P1 | Universal AI Gateway not evidenced as implemented | Canonical interface, DTOs, capability declarations, normalized errors and fake adapter tests required. |
| AI-02 | P1 | Provider/model registry and routing configuration | Database-managed provider/model/endpoint/capability/routing profiles with privileged admin and audit required. |
| AI-03 | P1 | AI credential and secret lifecycle | Encrypted credentials or secret-manager references, rotation, redaction and no client exposure required. |
| AI-04 | P1 | AI adapters/resilience/telemetry | Capability-aware adapters, approved fallback, bounded retries/timeouts, rate limits, circuit breakers, usage/cost/health/quota telemetry required. |
| AI-05 | P1 | Direct AI provider bypasses | Codebase audit; remove direct vendor SDK/endpoint calls from feature modules and document extraction. |
| BILL-01 | P1 | Universal Payment Gateway not evidenced as implemented | Provider-neutral interface, DTOs, capability declaration and fake-adapter tests required. |
| BILL-02 | P1 | Database-managed gateway registry and secure activation | Encrypted credentials, test/live separation, privileged activation, audit and rollback required. |
| BILL-03 | P1 | Provider-independent subscription/payment ledger | Signed webhook inbox, idempotency, replay/out-of-order handling and reconciliation required. |
| BILL-04 | P1 | Plan catalogue and independent feature entitlements | Versioned plan/feature matrix, independent feature enablement, server-side checks and bundle discounts required. |
| BILL-05 | P1 | Subscription lifecycle and usage metering | Trial/active/past-due/grace/cancelled/expired states, quotas and server-side usage enforcement required. |
| BILL-06 | P2 | Plan & Billing web/Android UI | Plan, enabled features, usage, payment status, upgrades/downgrades and permitted actions parity required. |
| BILL-07 | P1 | Payment webhook security and financial correctness | Signature verification, replay/idempotency, exact amount/currency calculation, no raw card storage and sandbox E2E tests required. |
| BILL-08 | P2 | Downgrade/cancel/grace/support override lifecycle | Preserve user data; audited privileged overrides; gateway switch must preserve internal subscription/entitlement history. |

## F. Web, Flutter, operations, scale and release readiness

| ID | Priority | Finding / gap | Status / closure evidence |
|---|---|---|---|
| UX-01 | P2 | Complete responsive web screen/workflow parity | Onboarding, setup, upload/review, masters, transactions, ledgers, features, reports, settings, approvals and billing. |
| MOB-01 | P2 | Complete Flutter/Android workflow parity | Auth, upload/recovery, review, masters, business workflows, feature screens, history, settings and billing. |
| UX-02 | P2 | Accessibility and failure-state coverage | Keyboard/focus, screen readers, contrast, zoom/reflow, touch targets, poor network, retry, interrupted/restored sessions. |
| E2E-01 | P1 | Full end-to-end business journeys not proven | New workspace through upload → review → posting → ledgers → independently entitled features → decision assistant → billing sandbox using golden datasets. |
| OPS-01 | P1 | Backup/restore and disaster recovery not verified | Isolated encrypted MySQL restore drill, key access/rotation, retention, RPO/RTO and rollback evidence. |
| OPS-02 | P1 | Observability and incident readiness incomplete | Structured redacted logs, metrics/traces, actionable alerts, ownership, incident/rollback drills. |
| OPS-03 | P1 | Deployment/recovery controls incomplete | Real deployment config, TLS/proxy/CORS, secrets, health checks, migration/rollback and disaster-recovery runbooks. |
| SCALE-01 | P1 | 100,000-user capacity target unverified | Define realistic workload envelope and cost target; load-test API, MySQL, queues, storage and reporting; record latency/error/throughput. |
| SEC-07 | P1 | Independent security review/penetration test not completed | Review auth, tenant isolation, RBAC, uploads, secrets, AI data handling, payment/webhooks, dependencies and deployment; fix or owner-risk-accept critical/high findings. |
| REL-01 | P1 | Same-commit release evidence missing | API + MySQL, web, Flutter/Android, auth/tenant/entitlement, end-to-end, Docker/Compose, backup/restore and security checks all green on same release candidate. |
| PROD-01 | P1 | Pilot and commercial/legal decisions remain open | Pilot vertical, sample documents, opening stock, tax/landed-cost, languages, staff privacy/consent, complaint retention, plan names/prices/quotas/grace/cancellation, hosting region, privacy/legal basis and RPO/RTO/budget approvals. |

## G. Historical architecture findings — status reconciliation

| Historical ID | Earlier finding | Current reconciliation |
|---|---|---|
| ARCH-REV-001 | PHP syntax failure in F9 migration imports | **Appears resolved in later CI:** current inspected run passed PHP syntax. Keep closed only for that syntax issue; full migration acceptance remains DB-01. |
| ARCH-REV-002 | Duplicate migration timestamp prefix for two F9 migrations | **Appears resolved in current tree:** only `2026_12_12_000041_add_f9_source_idempotency.php` remains. Keep closed for duplicate-prefix issue; do not resume F9. |
| ARCH-REV-003 | Missing Composer lockfile / CI composer update fallback | **Appears resolved in current tree:** `services/api/composer.lock` now exists. Still verify CI uses deterministic `composer install` and clean-checkout install. |
| ARCH-REV-004 | brick/math used but not declared directly | **Needs current dependency-file verification** and clean install. |
| ARCH-REV-005 | DocumentExtractionService bypasses universal AI Gateway | Retained as AI-05 / ING-03 pending current source recheck. |
| ARCH-REV-006 | F10 limited source coverage/provider generation disabled | Retained as F10-ACC. |
| ARCH-REV-007 | Static role grants lack full route/resource matrix | Retained as AUTHZ-01. |
| AUTH-01 | Verification/recovery API checks passed | Not fully closed: test-mail delivery walkthrough remains pending. |
| AUTH-02 | Session API implementation checks passed | Not fully closed: web/Flutter integration and replay/concurrency evidence remain pending. |
| TENANT-02 | Several queue/route/file tenant fixes landed | Not fully closed: cache, exports, analytics and full resource-path coverage remain pending. |

## H. CI evidence snapshot

Latest inspected API workflow:
- Run: [G3 API Foundation #51728496430](https://github.com/mgpwagle/ProfitLens/actions/runs/51728496430)
- Tested application commit: `7e6e84ce0a9af02cafd3e4405ee26fee3f48a6fb`
- Result: **FAILURE**
- PHPStan: PASS
- PHP syntax: PASS
- Pint formatting: PASS
- PHPUnit: **182 tests, 3,243 assertions, 3 failures**
  1. F3 tenant drilldown expected 404, got 403.
  2. BusinessObjectArchitectureTest detected 7 forbidden dependencies across BusinessPayment and DocumentIntake BOs.
  3. F2 dedicated repository contract assertion failed.
- MySQL migration smoke test: PASS.
- MySQL feature/transaction integration, container build, Compose readiness and encrypted backup/restore: **skipped** after feature tests failed.
- The latest documentation-only commit does not repair application defects; rerun full CI after code fixes.

## I. Recommended execution order

1. **Restore green API test baseline:** fix F3, F2, BusinessPayment and DocumentIntake architecture failures; do not weaken tests.
2. **Complete BusinessPayment repository migration** and payment financial regression tests.
3. **Complete DocumentIntake repository migration** and file/parser security tests.
4. **Close F2 repository scoping/locking contract.**
5. **Close F3 anti-enumeration and tenant behavior.**
6. **Finish F4 payment integration, MySQL lifecycle and frontend parity.**
7. **Complete tenant/RBAC/branch/export/queue/cache/file authorization audit.**
8. **Finish ingestion, canonical ledger and concurrency acceptance.**
9. **Complete F1–F8 independently; keep F9 PARKED; finish F10 only with grounded sources.**
10. **Implement universal AI Gateway and Payment Gateway/billing.**
11. **Complete web/Flutter parity, operations, restore, security and 100k capacity validation.**
12. **Run all release gates on the same commit and obtain owner acceptance.**

## Closure policy

Every item must have: exact files changed, direct-main commit SHA, targeted tests, tenant/security regression evidence where applicable, MySQL migration/integration evidence where applicable, and full CI result. A defect is not closed merely because code was changed or a single unit test passed. No PRs; changes go directly to `main` per owner preference.
