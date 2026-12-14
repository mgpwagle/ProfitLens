# ProfitLens — Codebase Review, Cleanup and Restart Plan

**Review date:** 14 December 2026  
**Repository:** `mgpwagle/ProfitLens`  
**Branch:** `main`  
**Reviewed HEAD:** `0f72ce4e2d4d11214f234dea3272e31c1a24c2a8`  
**Status:** Baseline inventory completed; detailed feature-by-feature review not yet completed.

## 1. Purpose and review rules

This document is the single working plan for restarting ProfitLens review in a controlled sequence. We will inspect the actual code, tests, migrations, API contracts and web/mobile implementation feature by feature. We will not treat a commit, a design document, or a passing syntax check as proof that a feature works.

For every review item:
1. Identify the user-visible requirement and acceptance criteria.
2. Trace the web/mobile screen → API route/controller → service/model → database/migration → entitlement/authorization → audit/queue/provider dependencies.
3. Inspect implementation and identify concrete defects, missing paths, unsafe assumptions and duplicated logic.
4. Inspect existing tests; add missing regression and negative tests.
5. Run focused tests, then the relevant complete suite and CI.
6. Record evidence: commit SHA, workflow/run, test counts, failures and acceptance status.
7. Fix the highest-priority root cause before moving to the next item.

**Status meanings:** PASS = acceptance evidenced; PARTIAL = some paths exist but acceptance incomplete; FAIL = reproducible defect; NOT REVIEWED = no line-by-line review yet; PARKED = intentionally frozen.

## 2. Baseline facts at review start

- Repository HEAD: `0f72ce4e2d4d11214f234dea3272e31c1a24c2a8`.
- Latest G3 API workflow: run [49205083972](https://github.com/mgpwagle/ProfitLens/actions/runs/49205083972), conclusion **failure**.
- API feature tests: **134 tests, 1,817 assertions, 3 failures**.
  - F7 `ExpenseLeakDetectorTest::test_duplicate_candidate_can_be_acknowledged_and_expense_corrected`: response amount was numeric `750`, while the test expects string `"750.00"`. This indicates a response-contract/serialization mismatch; inspect formatter and JSON contract before changing the assertion.
  - F9 `SmartPurchasingTest::test_f9_recommendation_is_deterministic_and_abstains_when_inputs_are_incomplete`: expected `READY`, actual `NEEDS_SETUP`.
  - F9 `SmartPurchasingTest::test_f9_recommendation_snapshots_and_owner_decisions_are_persisted`: expected `READY`, actual `NEEDS_SETUP`.
- PHP syntax and static analysis steps passed in that run.
- MySQL fresh migration, rollback of the last four migrations and re-application passed.
- MySQL feature/transactional tests, API image build, Docker Compose readiness and backup/restore steps were **skipped** because feature tests failed. They are not passed.
- F9 remains owner-directed **PARKED**. Its existing code/tests are frozen; do not expand or “fix” F9 feature behavior as part of this restart. If F9 failures block the shared CI gate, record the conflict and seek owner direction before changing F9-specific behavior.

## 3. Repository cleanup decision

The complete tracked Markdown inventory was scanned for filenames containing trading, trade, investing, stock, scanner or swing terms. **No trading-related Markdown files were found.** Therefore no trading Markdown file was deleted.

Do not delete project documentation merely because it is old or lengthy. The following are referenced/canonical or contain historical decisions/evidence and must be retained during this pass:
- BRD, implementation plan, master documentation index and master pending-work register.
- Architecture contracts, ADRs, API contracts, operational runbooks and feature specifications.
- G1/G2/G3 review records and execution status records.
- Project context and continuous execution logs until their facts are reconciled.

Potential consolidation candidates (not approved for deletion yet): older project-plan/backlog/status documents and long-running context/execution logs. First identify their unique information and inbound links; then merge required facts into the canonical review/register/index and only then remove superseded copies. **No other Markdown files are deleted in this baseline pass.** This avoids breaking links or losing decisions.

## 4. Feature-by-feature review register

This is a review queue, not a claim that the listed features have passed or failed. Existing source inventory suggests the following starting points; each still requires code-level verification.

| Order | Area | Starting source locations | Initial status | Review focus |
|---|---|---|---|---|
| 0 | CI and shared baseline | `.github/workflows/*`, API tests, Docker/infra | FAIL | Resolve 3 known failures; restore complete CI evidence |
| 1 | Identity, authentication, workspace and membership | `AuthController`, `WorkspaceController`, `WorkspaceMembershipController`, auth/session services | NOT REVIEWED | Registration/login/recovery/session lifecycle, invitation delivery/acceptance/revocation, business/branch switching, role matrix |
| 2 | Tenant isolation, entitlements and authorization | middleware, `WorkspaceBusinessAccess`, `FeatureEntitlementService`, route policy tests | PARTIAL | Cross-workspace/business/branch isolation across API, DB, files, queues, cache and clients |
| 3 | Document capture and extraction | `DocumentIntakeController`, extraction/parser services, document review UI | PARTIAL | File validation, parser safety, provenance, review/correction, duplicate/idempotency, no auto-posting |
| 4 | Shared catalogue and supplier price intelligence (F2) | `ProductController`, `BusinessPartyController`, `SupplierPriceController`, `UnitController` | PARTIAL / NOT REVIEWED | Product identity, unit conversions, comparable landed price, history, source links, tenant scope |
| 5 | F1 Profit Leakage Detector | Search for feature-specific API/service/UI and data dependencies | NOT REVIEWED | Determine whether a complete F1 implementation exists; validate stock/cost evidence and false-positive controls |
| 6 | F3 Customer Retention | Search for feature-specific API/service/UI | NOT REVIEWED | Determine implementation coverage; customer identity, privacy, repeat-purchase calculations and data sufficiency |
| 7 | F4 Cash-Flow Analysis | Payments, allocations, reconciliation and feature-specific outputs | NOT REVIEWED | Invoice/payment distinction, allocations, balances, reconciliation, cash/bank coverage |
| 8 | F5 Employee Productivity | Search for feature-specific API/service/UI | NOT REVIEWED | Determine implementation coverage; consent, role visibility, attribution and privacy |
| 9 | F6 Product Profitability | `ProductProfitabilityController`, `GoodsReceiptController`, `SalesFulfilmentController`, returns/ledger services, web panel | PARTIAL (reported implemented; acceptance pending) | Historical COGS, returns/reversals, decimal precision, period attribution, multi-currency, cost coverage and tenant access |
| 10 | F7 Expense Leak Detector | `ExpenseLeakDetectorController`, F7 migrations/service/tests, web panel | PARTIAL / CI FAIL | Expense lifecycle, duplicate/spike/recurring rules, correction contract, audit trail, alert false positives and amount serialization |
| 11 | F8 Customer Complaint Analysis | `ComplaintAnalysisController`, F8 migration/tests, web panel | PARTIAL / NOT REVIEWED | Complaint lifecycle, channels, privacy/retention, categorization, resolution metrics and evidence |
| 12 | F9 Smart Purchasing Assistant | Existing F9 code and tests | PARKED | Freeze. No feature expansion or behavior changes without explicit owner approval |
| 13 | F10 AI Business Decision Assistant | `DecisionAssistantController`, F10 migration/tests, web/mobile panels | PARTIAL | Read-only evidence retrieval, source entitlements, tenant scope, abstention, citations, quotas, prompt injection and provider-disabled behavior |
| 14 | Universal AI Gateway | Provider abstraction contract and current API/services | NOT REVIEWED | Confirm actual gateway implementation exists; provider/model routing, secrets, capability checks, retries, fallback, privacy and cost controls |
| 15 | Universal Payment Gateway and subscriptions | Payment/subscription code and provider contract | NOT REVIEWED | Confirm implementation vs design only; webhook signature/idempotency, provider-independent subscription state and entitlements |
| 16 | Web application | `apps/web/src` | NOT REVIEWED | Screen-to-API completeness, loading/error/empty states, access control, accessibility, responsive behavior and build |
| 17 | Flutter application | `apps/mobile/lib` | NOT REVIEWED | Screen-to-API parity, session handling, offline/error states, permissions, Android analysis/tests and smoke |
| 18 | Platform operations and release | Docker, CI, queues, storage, backup, observability, deployment | FAIL / PARTIAL | Image/Compose readiness, restore drill, private storage, scanning, secrets, alerts, rollback and release checklist |

## 5. Review order and gates

### Gate 0 — Stabilize the baseline
- [ ] Reproduce the F7 amount contract failure and correct the API contract/formatter (do not weaken the test just to pass).
- [ ] Preserve F9 PARKED status. Confirm whether its two failing tests are stale expectations or a deliberate readiness change; do not change F9 behavior without approval.
- [ ] Re-run all API feature tests.
- [ ] Run MySQL transactional integration tests.
- [ ] Build API Docker image.
- [ ] Start Docker Compose and verify readiness.
- [ ] Run encrypted backup and isolated restore drill.
- [ ] Run web build/tests and Flutter analyze/tests.
- [ ] Record all results against the exact HEAD.

### Gate 1 — Shared platform before feature acceptance
- [ ] Authentication and account recovery lifecycle.
- [ ] Workspace/business/branch membership lifecycle and client switching.
- [ ] Authorization matrix and route/resource coverage.
- [ ] Tenant isolation for all implemented access paths.
- [ ] Independent feature entitlements.
- [ ] File/storage security and private download authorization.
- [ ] Privacy, consent, retention and deletion decisions.
- [ ] Audit immutability and sensitive-data log redaction.
- [ ] Backup/restore, observability and deployment/recovery readiness.

### Gate 2 — Shared business records and ingestion
- [ ] Catalogue, parties, units and confirmed conversions.
- [ ] Purchase receipt, inventory ledger, sales fulfilment and returns.
- [ ] Payments, allocations and reconciliation.
- [ ] Document upload, parsing, review, correction and approved posting.
- [ ] Decimal/currency/date/time/idempotency invariants and source provenance.

### Gate 3 — Intelligence features
Review each in this order, one at a time: F1 → F2 → F3 → F4 → F5 → F6 → F7 → F8. F9 stays parked. F10 follows only after its source features and shared evidence/permission contracts are stable.
- [ ] Each feature has an explicit input/data-readiness contract.
- [ ] Calculations are deterministic and versioned where financial.
- [ ] Every material insight links to authorized source evidence.
- [ ] Insufficient or conflicting data causes qualification/abstention, not invented results.
- [ ] Entitlement, tenant isolation, role access, audit and negative tests pass.
- [ ] Web and Flutter flows are complete and consistent.
- [ ] Synthetic golden datasets cover normal, boundary, negative and adversarial cases.

### Gate 4 — Provider, billing and release
- [ ] Implement and test provider-neutral AI Gateway (do not infer implementation from the contract document).
- [ ] Implement and test provider-neutral Payment Gateway and subscription lifecycle.
- [ ] Verify provider switching does not require feature-module edits.
- [ ] Complete security/privacy/legal review and production configuration.
- [ ] Complete performance/load, backup/restore, incident and rollback rehearsals.
- [ ] Owner acceptance on representative synthetic and then approved real sample data.

## 6. Priority pending task list

| Priority | Task | Why it is first | Exit evidence |
|---|---|---|---|
| P0 | Resolve F7 response amount serialization mismatch | Current CI blocker; API response contract must be stable | Regression test asserts documented JSON type/value and passes |
| P0 | Decide F9 CI treatment without un-parking F9 | Two current CI failures conflict with explicit parked scope | Owner-approved test quarantine/expectation disposition or explicit authorization |
| P0 | Restore complete API CI pipeline | Docker, MySQL integration and backup/restore are currently skipped | Full workflow green with all steps executed |
| P0 | Reconcile B01–B11 against actual source and latest CI | Security/platform work cannot be presumed complete | Evidence-backed per-control status and tests |
| P1 | Finish workspace/branch lifecycle and authorization | Shared dependency for every feature | Web/API/Flutter lifecycle and cross-tenant tests |
| P1 | Complete ingestion and source-record workflow | Features depend on trustworthy source records | End-to-end upload → parse → review → approve → post tests |
| P1 | Review F1–F8 sequentially | Avoid further parallel feature churn | Per-feature code review, test matrix and acceptance result |
| P1 | Keep F9 frozen | Owner decision | No new F9 feature work without approval |
| P1 | Complete F10 only after source evidence contracts | Avoid cross-feature hallucination/access bypass | Evidence-grounded, read-only, permission-scoped acceptance tests |
| P2 | Implement AI and payment gateways from approved contracts | Vendor-neutral scalability requirement | Provider conformance, switching, secret and failure tests |
| P2 | Complete web/mobile parity and release readiness | Product must work beyond API CI | Browser/device tests and deployment/recovery evidence |

## 7. Required per-feature review record

For every feature, create/update one row in the master register and record:
- Feature scope and acceptance criteria.
- Actual files reviewed (API, services, models, migrations, web, mobile).
- Data inputs and dependencies.
- API routes and permission/entitlement checks.
- Tenant/business/branch scope proof.
- Business rules and calculations.
- Positive, negative, boundary, concurrency and security tests.
- CI run ID, commit SHA, test count and exact result.
- Findings classified Critical / High / Medium / Low.
- Fix commits and regression evidence.
- Final decision: PASS / PARTIAL / FAIL / PARKED.

## 8. Immediate next action

Start Gate 0 only. First inspect the F7 amount response path and test contract, then inspect the F9 readiness preconditions and test fixtures without changing F9 behavior. Do not start a new feature or mark any feature complete until Gate 0 has full evidence.

---
**Integrity note:** This is the restart plan and initial repository/CI inventory. It is not a completed independent code audit, security certification, or feature acceptance report.
