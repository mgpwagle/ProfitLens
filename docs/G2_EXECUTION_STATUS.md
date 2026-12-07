> **Current owner decision — 7 December 2026:** The product owner has explicitly approved G2 and authorized the project to start G3. Record this as **G2 OWNER-APPROVED / G3 AUTHORIZED**. This approval accepts the architecture baseline for controlled implementation; it does **not** mean all technical, legal, security, accounting or operational validation is complete. Open risks below are carried into G3 as tracked work and remain release gates where applicable.

# ProfitLens G2 Execution Status

Date: 7 December 2026
Status: DESIGN PACK PREPARED — CONDITIONAL REVIEW
Owner approval: G1 prototype direction accepted for transition; full G1 functional verification is not claimed. G2 design pack prepared for owner/specialist review.
Production coding: Not authorized.

## Completed G2 design deliverables
1. Architecture blueprint: system context, components, modular boundaries, upload-to-post and insight flows, API conventions, consistency and deployment.
2. Logical data model: identity, workspace, business, branches, documents, catalogue, transactions, ledgers, payments, audit and insight snapshots.
3. Ledger invariants: posting atomicity, idempotency, inventory, costing, returns, reconciliation, cash and integrity tests.
4. Security/tenancy design: threat controls, membership/roles, privacy, upload security, AI prompt-injection boundary and review gates.
5. Initial endpoint catalogue and detailed API payload/error/idempotency contract.
6. MySQL physical design notes: tenant composite constraints, uniqueness, indexes, precision, locking, backup and restore.
7. Upload, extraction, review, posting, reversal, payment-allocation and outbox state machines/sequences.
8. Capacity/deployment/operations plan with provisional 100k-user workload envelopes, SLO proposals, observability, backpressure, DR and performance-test plan.
9. Decision register and ADR-0001 modular monolith / ADR-0002 workspace tenancy.
10. Internal multi-lens document self-review and findings register.

## Source-level verification performed
- G2 documents created directly in GitHub main branch.
- Documentation consistency reviewed across architecture, data, ledger, API, security and operations artefacts.
- Internal self-review findings recorded with dispositions and remaining specialist review requirements.
- No Laravel code, database migrations, infrastructure, production authentication or CI implementation was created.
- No independent human architect, application-security professional or accounting-domain reviewer has signed off.
- No penetration test, browser/device test, load/soak/spike test, failover test or backup-restore drill has been run.
- The 100,000 registered-user target is not a verified capacity claim.

## Architecture baseline prepared for review
- React web + Flutter Android → Laravel REST API → MySQL 8/InnoDB.
- Modular monolith with explicit module ownership; independent worker pools and durable queue.
- Private object storage; immutable source files; quarantine before extraction.
- Workspace tenancy: person → many workspaces → one or more businesses/workspace → branches; membership and branch scope are authorization boundaries.
- Deterministic backend is the system of record. AI/OCR proposes data; reviewed/validated commands post.
- Purchase invoice is not goods receipt; invoice is not payment; aggregate Z reports reconcile totals only.
- Immutable inventory movements; corrections via linked reversals; retry-sensitive commands are idempotent.
- Weighted-average costing is a proposal only pending accounting/product approval.

## Remaining owner and specialist decisions
1. Confirm pilot vertical and representative real-world sample documents/workflows.
2. Confirm workspace/business cardinality and branch inventory/reporting policy for the pilot.
3. Approve opening-stock workflow, costing, tax, discounts, freight and landed-cost policy with accounting input.
4. Confirm currency/multi-currency, quantity precision, language and localization scope.
5. Select hosting provider/region, object storage, queue/cache approach and budget.
6. Approve privacy/retention/deletion policy and OCR/AI provider region, retention and training-use terms.
7. Approve actual workload profile and SLO/RPO/RTO targets.

## Independent review still required
- Software architect: module boundaries, ERD, transactions, API and deployment.
- Application security reviewer: authentication/session, tenant isolation, upload, AI/provider boundary and privacy.
- Accounting/domain reviewer: costing, tax, stock, returns, payment allocation and profit definitions.
- Product owner: pilot and unresolved decision register.
The internal self-review is not a substitute for these independent reviews.

## G2 exit decision
The architecture design work is prepared for conditional review, but G2 is NOT formally closed. Formal closure requires owner decisions, independent specialist findings resolved or explicitly accepted, and explicit owner approval of the G2 pack. G3 production foundation coding must not begin before that approval and the applicable G1 gate.

## Links
See [Architecture Pack](architecture/README.md), [G2 internal review](reviews/G2_ARCHITECTURE_SELF_REVIEW_v1.md), and [Master Task Backlog](TASK_BACKLOG_v1.0.md).
## Ten-role architecture review — 7 December 2026
Review report: [G2 Ten-Role Architecture Review](reviews/G2_TEN_ROLE_ARCHITECTURE_REVIEW_v1.md).
Review method: ten role-specific AI-assisted simulated reviewer lenses over the repository documents. They were not ten separately deployed agents or independent human reviewers.
Outcome: CONDITIONAL FAIL. Scorecard: 0 PASS, 5 CONDITIONAL FAIL, 5 FAIL. Critical blockers include accounting/ledger policy, implementable ERD and tenant constraints, duplicate document model, sale fulfilment semantics, RBAC/authorization matrix, authentication/session design, privacy/data lifecycle and precise API command contracts.
G2 remains IN PROGRESS. P0/P1 remediation is required; independent human architecture, security and accounting reviews remain necessary. G3 implementation remains blocked.

## G2 remediation round 1 — 7 December 2026

Created:
- docs/architecture/G2_REMEDIATION_AND_DESIGN_ADDENDUM_v2.md
- docs/architecture/openapi-v1.yaml

All 16 findings G2R-001–G2R-016 now have explicit design dispositions. The addendum defines the operational BI boundary, proposed WAC/COGS and worked examples, core relational data dictionary and tenant FK/deletion rules, canonical blob/document occurrence model, receipt/fulfilment trigger proposal, RBAC/scope matrix, authentication/session/upload controls, privacy/retention/deletion/vendor gate, server-owned posting policy and durable command semantics, payment/refund/bank matching, queue/outbox recovery, Flutter offline upload, metric registry, workload/SLO/DR/deploy design, test traceability, module ownership and OCR confidence calibration.

Status: DESIGN REMEDIATION DRAFTED; NOT VALIDATED OR APPROVED. The OpenAPI contract has not yet been run through an OpenAPI validator. No migrations, application code, automated tests, independent human reviews, penetration tests, OCR benchmark, load tests or restore drills have been performed. G2 remains IN PROGRESS. G3 remains blocked.

Critical owner/specialist approvals still required: pilot workflow; fulfilment trigger; WAC/tax/discount/returns policy; currency and workspace cardinality; retention/legal and AI vendor terms; hosting/provider/budget; SLO/RPO/RTO; MFA/recovery. Obtain independent accountant, security and architecture reviews before G2 closure.


## G2 remediation re-review — Round 2 (7 December 2026)

A second ten-lens AI-assisted documentation review was performed against the remediation addendum and OpenAPI draft. This was not ten independently deployed agents or external/human sign-off. Report: docs/reviews/G2_REMEDIATION_REREVIEW_ROUND2_v1.md.

Result: **FAIL — G2 remediation required; G3 remains blocked.** Score: 0 PASS, 4 CONDITIONAL FAIL, 6 FAIL.

Critical new issue: OpenAPI root-level security is inherited by /auth/login because login does not override with security: []. The contract therefore requires existing authentication to log in. Additional P0 gaps: incomplete authentication lifecycle contract; incomplete API responses/upload/receipt/fulfilment contract; abbreviated physical data dictionary and unconstrained polymorphic financial references; unresolved WAC cases; RBAC matrix too coarse for implementation. P1 gaps include privacy/legal inventory, measurable workload/SLO, queue fault semantics, metric catalogue/traceability, OCR calibration evidence, offline upload protocol and workspace/business lifecycle.

No OpenAPI validator was run; no DDL, migration, code, security, load, OCR, fault-injection or restore test was run. This is a document review, not proof of implementation correctness. Do not proceed to G3.


## G2 remediation execution — R2-001 and R2-002

- **R2-001 patch:** `POST /auth/login` now explicitly declares `security: []`; registration and email verification were rechecked and also explicitly public. Commit: `f16e626395e2d16728dfe83cdd4c77eb07aed415`.
- **R2-002 design patch:** OpenAPI now specifies password-reset request/completion; mobile refresh rotation and token-family reuse response; MFA login challenge, TOTP enrollment/confirmation/disable and one-time recovery codes; session listing/revocation; email-change request/confirmation; invitation acceptance/revocation; and distinct web-session/mobile-token login response schemas. Commit: `01d9cba4b5d5fb087e44c0475cf9e34a353ccb0d`. Follow-up contract cleanup consolidating the MFA path and requiring `client_type`: `f5c7d7357ca2704d7c1e035bc8b5c488315d3ba3`.
- **Verification boundary:** Files were re-fetched and targeted content checks performed. No OpenAPI 3.1 parser/validator, generated-client test, Laravel implementation, token/session integration test, MFA security test or human security review has run. These are specification patches, not implemented authentication.
- **Status:** R2-001 is patched but formal validator evidence is pending. R2-002 is DESIGN DRAFTED / SECURITY REVIEW AND IMPLEMENTATION PENDING. R2-003 and all other findings remain open. G2 remains FAIL / IN PROGRESS; G3 remains blocked.

## G2 remediation round 3 — consolidated all-file pass (7 December 2026)

The second-round findings R2-001–R2-014 have been addressed at design-artifact level across the architecture pack. New supporting artifacts:
- G2_REMEDIATION_EXECUTION_PACK_v3.md
- G2_MYSQL_SCHEMA_CONTRACT_v1.sql
- G2_RBAC_PERMISSION_MATRIX_v1.yaml
- G2_PRIVACY_DATA_INVENTORY_v1.md
- G2_WORKLOAD_SLO_MODEL_v1.md
- G2_OUTBOX_INBOX_CONTRACT_v1.md
- G2_METRIC_REGISTRY_AND_TRACEABILITY_v1.md
- G2_OCR_EVALUATION_PROTOCOL_v1.md
- G2_WORKSPACE_LIFECYCLE_v1.md

Existing API, physical data model, ledger invariants, security/tenancy, state machines, capacity/operations, decision register, logical ERD, API contracts and threat model have been updated to point to the new canonical artifacts.

OpenAPI cleanup: the prior draft contained duplicate top-level components sections, repeated path keys, duplicate operationIds and a truncated MFA enrollment schema. It has been rebuilt with one paths section, one components section, unique path keys and unique operationIds; the MFA enrollment schema was repaired. Login and public auth operations explicitly override root security. The API draft includes Laravel Sanctum CSRF bootstrap on the correct root path, session cookie naming, upload part/status/abort, goods-receipt draft/read/approve/post/cancel, fulfilment CommandAccepted response and shared default error responses for all 40 operations. Structural text checks found one paths section, one components section, 36 unique path keys, 40 unique operationIds and no unresolved component refs.

Source-level checks performed: fetched the updated OpenAPI from GitHub; counted one root components section, 36 unique path keys, no duplicate path keys and no duplicate operationIds. This is a structural text check only. No OpenAPI 3.1 parser/linter or generated-client validation tool was available in this workflow. Do not call the API contract formally validated.

Important limitations:
- SQL schema contract is a design draft; it has not been executed on MySQL 8. No migration, rollback, FK, CHECK, concurrency or query-plan test.
- WAC, no-negative-stock, no-backdating and branch-transfer rules are proposals requiring owner/accountant approval.
- RBAC thresholds and role-to-endpoint bindings require owner/security approval.
- Privacy roles, legal basis, retention, residency and AI vendor terms require counsel/DPO and provider evidence.
- Workload numbers are explicit hypotheses only; no load/soak/spike/failover/restore test.
- Outbox/inbox, metric traceability and OCR evaluation are design contracts only; no fault injection, golden fixtures or labelled corpus.
- Flutter resumable upload API is drafted; no mobile implementation/interruption testing.
- Workspace/business cardinality and lifecycle remain proposed pending owner confirmation.
- No independent human architecture, application-security, privacy or accounting review has been performed.

**Status: R2-001–R2-014 DESIGN REMEDIATION UPDATED — NOT PRODUCTION-CLOSED. G2 remains IN PROGRESS / REMEDIATION REQUIRED. G3 remains BLOCKED.**


## G2 remediation re-review Round 3 — 7 December 2026

Report: docs/reviews/G2_REMEDIATION_REREVIEW_ROUND3_v1.md

A fresh ten-role AI-assisted review was performed against current main-branch artifacts. These were simulated specialist review lenses in this session, not ten separately deployed agents, independent model instances or human sign-offs.

**Result: FAIL — 0 PASS, 3 CONDITIONAL FAIL, 7 FAIL. G2 remains REMEDIATION REQUIRED; G3 remains BLOCKED.**

Top blockers:
- R3-001 P0: OpenAPI still omits upload abort and goods-receipt draft edit; formal OpenAPI validation absent.
- R3-002 P0: 32-table schema draft is not a complete domain schema; fulfilment, WAC/balance, transfer, stock count/adjustment, expense, subscription, auth-session, invitation and extraction-version models are missing.
- R3-003 P0: inventory movement policy contradictions remain (posted sale vs fulfilment; default negative-stock override vs hard prohibition); typed movement sources and valuation projection incomplete.
- R3-004 P0: RBAC matrix is not executable endpoint/field/scope policy.
- R3-005..R3-012 P1: payment invariants, field-level privacy, workload evidence, outbox DDL parity, full metric traceability, OCR benchmark, Flutter offline recovery and workspace lifecycle persistence remain incomplete.

No OpenAPI validator, MySQL execution, migrations, implementation, human specialist review, security test, OCR benchmark, load/restore or device test was performed. G3 remains blocked.


## G2 remediation closure pack v4 — Round 3 findings (7 December 2026)

Created `docs/architecture/G2_REMEDIATION_CLOSURE_PACK_v4.md` covering R3-001–R3-012 and cross-artifact consistency. Updated:
- Ledger invariants to one canonical proposed rule: posted sales documents do not reduce stock; confirmed fulfilment does. MVP prohibits negative stock with no override.
- RBAC matrix to version 2 structured role grants, action/endpoint bindings, resource scopes, policy conditions, field restrictions, threshold requirements and fail-closed outcomes.
- Outbox/inbox contract to specify persisted event envelope, lease heartbeat, failure/DLQ, sequence-gap and replay fields.

API inspection of the current OpenAPI file confirms `DELETE /workspaces/{workspaceId}/uploads/{uploadId}` and `PATCH /workspaces/{workspaceId}/branches/{branchId}/goods-receipts/{receiptId}` are present. This closes the missing-path text issue only; no formal OpenAPI parser/linter or generated-client test has run.

Round 3 findings status:
- R3-001: route text present; formal validation PENDING.
- R3-003: design wording reconciled; owner/accountant approval PENDING.
- R3-004: RBAC v2 drafted; parser, operationId coverage, policy tests and security approval PENDING.
- R3-002, R3-005–R3-012: design closure criteria specified; physical schema alignment, implementation and evidence remain PENDING.

No MySQL DDL execution, migrations, Laravel implementation, integration/concurrency/fault tests, Flutter device tests, OCR benchmark, privacy/legal review, cost model, load/soak/failover/restore test or independent human sign-off was performed in this round. The 100,000 registered-user target remains unproven. G2 remains IN PROGRESS / NOT APPROVED. G3 remains BLOCKED.


### Additional schema design artifact — G2 MySQL extension v2

Created `G2_MYSQL_SCHEMA_EXTENSION_v2.sql` with draft DDL for fulfilments, fulfilment lines, inventory balance projection, branch transfers/in-transit lines, stock counts, inventory adjustments, suppliers/product aliases, extraction runs and workspace invitations. It explicitly records remaining SQL extensions for typed movement source FKs and outbox/inbox metadata, plus outstanding expenses, supplier returns, payment/credit allocation, authentication/session/MFA, subscription/entitlement and document review tables. This is a partial design extension only: it has not been merged into the base schema, parsed, executed on MySQL, migration-tested or FK/concurrency-tested. R3-002 remains OPEN.


## G2 expert-lens re-review round 4 — 7 December 2026

Report: [G2 Expert-Lens Re-review Round 4](reviews/G2_EXPERT_LENS_REREVIEW_ROUND4_v1.md).

Method disclosure: ten role-specific AI-assisted simulated reviewer lenses were used. No ten separately deployed autonomous agents, external experts or independent human reviewers were available. This is not formal parser validation or an executed test suite.

Outcome: **FAIL — 0 PASS, 3 CONDITIONAL FAIL, 7 FAIL.** Critical findings:
- R4-001 canonical schema is still split across base and extension draft; no MySQL execution/migration tests.
- R4-002/R4-008 business/branch composite integrity is not enforced.
- R4-003 partial fulfilment uniqueness/cumulative quantity rules are defective/incomplete.
- R4-004 fulfilment is not a typed source in authoritative inventory_movements.
- R4-006 RBAC does not map every OpenAPI operationId; wildcard route patterns remain.
- R4-007 outbox/inbox DDL does not meet its own contract.
- R4-009 financial invariants lack schema/service/concurrency evidence.
- R4-010–R4-014 privacy, OCR, scale, Flutter and traceability remain design-only or untested.

G2 remains NOT APPROVED. G3 remains BLOCKED. No production implementation, parser, MySQL, security, OCR, device, load or DR tests were executed during this review.


## G2 PDCA remediation execution — 7 December 2026

This is an implementation-oriented remediation pass, not another broad role review.

### DO — changes committed to GitHub main
- Base schema: added a unique branch key on (workspace_id,business_id,id) and composite business/branch foreign keys for documents, goods receipts, sales, inventory movements and sales returns.
- Extension schema: added the same-business branch constraints for fulfilments, inventory balances, stock counts, inventory adjustments and both ends of branch transfers.
- Inventory: added typed fulfilment, sales-return, adjustment and transfer source columns/FKs to inventory movements, per-source effect uniqueness and an exactly-one-source/reversal check.
- Fulfilment: documented the serialized cumulative partial-fulfilment transaction invariant (lock sales line, sum posted quantities, reject over-fulfilment, lock stock balance, then atomically post movement/projection/idempotency/audit/outbox).
- Outbox/inbox: expanded SQL with persisted event envelope, heartbeat, attempts, publish/failure/DLQ/replay metadata and inbox lease/retry/sequence-gap/effect state.
- RBAC: added an exact OpenAPI operation inventory to the policy file.
- Schema: created G2_MYSQL_CANONICAL_SCHEMA_DRAFT_v2.sql by dependency-order concatenation of base + extension.

### CHECK — source-level checks only
- OpenAPI operationIds: 40; RBAC operation inventory entries: 40; missing/extra IDs: 0; duplicate operationIds: 0.
- Canonical schema authoring scan: 45 CREATE TABLE statements; duplicate table names: 0.
- Composite branch key, typed fulfilment movement FK and outbox/inbox contract columns are present in the consolidated draft.
- These are text/structure checks only. No OpenAPI parser, YAML parser, SQL parser, MySQL 8 execution, migration/rollback, FK/CHECK, transaction/concurrency or fault-injection test was run.

### ACT — remaining work / honest status
- R4-002/R4-008: DESIGN PATCHED; MySQL FK validation and cross-business negative fixtures PENDING.
- R4-003: SERVICE INVARIANT SPECIFIED; implementation and concurrent partial-fulfilment tests PENDING.
- R4-004: TYPED SOURCE DDL DRAFTED; MySQL validation, posting/reversal tests PENDING.
- R4-001: CORE DDL CONSOLIDATED, but canonical schema is not complete or executable. Missing tables listed in the canonical schema file include expenses, customers, supplier returns, subscriptions/entitlements/usage, user sessions/refresh families/MFA, document review revisions/extraction fields, credit-note allocations and chargebacks.
- R4-005: projection rebuild/watermark/reconciliation and transfer in-transit disposition model still require completion.
- R4-006: 40/40 operation IDs are inventoried, but the role-to-action semantics, wildcard legacy entries, policy parser and authorization tests remain unresolved. No security sign-off.
- R4-007: SQL columns now cover the main contract fields; MySQL validation and duplicate/order/lease-expiry/poison/replay tests remain PENDING.
- R4-009: financial allocation/refund/credit/bank-match concurrency invariants and tests remain PENDING.
- R4-010–R4-014: privacy/legal/provider approvals, OCR benchmark, measured workload/cost/DR, Flutter device tests and executable metric fixtures remain PENDING.
- Independent human architecture, security/privacy and accounting reviews and explicit owner approvals remain required.

**Gate:** G2 NOT APPROVED. G3 remains BLOCKED. No production code or deployable migration is authorized by this design pass.


## G2 PDCA cycle — schema v3 and automated validation setup

### PLAN
Close missing schema entities, complete movement-source typing, make RBAC operation mapping machine-checkable, and add a repeatable MySQL 8/OpenAPI validation workflow.

### DO — committed
- Added schema extension v3 with customer/customer aliases; expense categories/expenses; supplier returns/lines; subscriptions/items/entitlements/usage; user sessions/refresh families/MFA recovery; password reset/email change; document review revisions/extraction fields; credit-note allocations/chargebacks; opening stock lines; inventory projection state; in-transit inventory and transfer dispositions.
- Consolidated base + extension v2 + extension v3 into the canonical schema draft. Current source scan: 69 CREATE TABLE statements, no duplicate table names.
- Replaced wildcard route patterns with exact OpenAPI operation bindings, each carrying method, path, action, role list, scope, conditions and DENY default.
- Added automated GitHub Actions workflow to execute canonical SQL on MySQL 8, run tenant branch-integrity smoke tests, validate OpenAPI 3.1 and check RBAC route coverage.
- Added transactional inventory/financial invariants and test IDs.
- Reconciled workload intake/OCR planning ratio and added field-level data minimization notes.

### CHECK
- Source inventory: 69 table definitions, no duplicate names.
- OpenAPI validator and MySQL 8 execution are now running in GitHub Actions; the latest run must be inspected before claiming PASS.
- Initial CI iterations exposed and fixed malformed OpenAPI YAML; earlier runs are expected to remain failed as historical evidence.
- No actual Laravel transaction tests, Flutter device tests, OCR corpus benchmark, load/DR/failover test, privacy/legal sign-off or independent human reviews have been completed.

### ACT
- Continue PDCA from actual latest CI failure logs; do not mark the schema/API/RBAC green until both latest workflow jobs pass.
- Remaining external/implementation gates are tracked separately. G2 is not approved and G3 remains blocked until evidence and required human/owner approvals exist.


## G2 PDCA CHECK — automated validation run passed

GitHub Actions run: https://github.com/mgpwagle/ProfitLens/actions/runs/47861507708  
Commit tested: `f8b80ab71698add3bcc2b0d16a500e83f6647426`  
MySQL service image reported by runner: MySQL Community Server 8.0.46.

**Passed in this run**
- Canonical 69-table schema imported into a clean MySQL 8 database.
- Schema table-count smoke assertion passed.
- Composite document business/branch FK exists.
- Inventory movement exactly-one-source CHECK exists.
- Deliberate cross-business branch reference was rejected by MySQL foreign-key enforcement.
- OpenAPI 3.1 validator passed.
- All 40 unique OpenAPI operationIds have exact method/path RBAC bindings; no duplicate/missing/extra IDs.
- RBAC reference evaluator passed role, active-membership, self-resource, branch-scope, cross-workspace and unknown-operation deny cases.

**What this does NOT prove**
- No Laravel production authorization middleware or financial command services exist yet; the RBAC evaluator is a test reference, not the deployed enforcement layer.
- No upgrade-from-previous-version, rollback, forward-fix or data migration test has run. This was a clean-database schema execution.
- No two-connection concurrency tests for fulfilment, WAC, payments, refunds, credits or bank matching.
- No outbox/inbox fault-injection test, projection rebuild/reconciliation test or transfer lifecycle integration test.
- No permissioned OCR corpus/benchmark, provider DPA/legal approval, hosting cost/load/DR test, Flutter app/device test or independent human architecture/security/accounting sign-off.

**ACT:** DDL execution and API/RBAC contract validation are now PASS at design/CI level. G2 remains NOT APPROVED until the remaining implementation, evidence and external sign-off gates are met. G3 remains BLOCKED.


## G2 owner approval and G3 authorization — 7 December 2026

**Decision:** G2 approved by the product owner. G3 is authorized to begin using the approved architecture baseline and the already-approved G1 prototype direction. This supersedes historical statements in earlier sections that G2 was awaiting owner approval or that G3 was blocked; those statements remain as historical records of earlier review rounds.

**Approval boundary:** This is owner approval of the design milestone, not independent specialist sign-off and not proof that production implementation or all G2 validation work is complete.

**Carry-forward G3 P0/P1 risks:**
1. Convert the 69-table validated design draft into versioned Laravel migrations; prove fresh install, upgrade, rollback/forward-fix and data migration paths. The clean MySQL 8 CI import is not a migration test.
2. Implement tenant-safe authentication, membership, role/permission enforcement and audit in Laravel; the RBAC reference evaluator is not production middleware.
3. Implement and concurrency-test fulfilment, inventory projection/WAC, transfers, payment allocation, refunds, credits and bank matching.
4. Implement outbox/inbox retry, lease, dead-letter, ordering and replay; add failure-injection tests.
5. Build OCR provider adapter only behind privacy/vendor approval; obtain labelled benchmark data and measure accuracy/abstention.
6. Complete privacy/legal/vendor, hosting-region, retention/deletion, cost, load/soak, backup/restore and DR evidence before pilot/production data.
7. Build and test Flutter Android upload/recovery later in the G3/G4 sequence; no production mobile client exists yet.
8. Obtain independent human architecture, security/privacy and accounting review before production/pilot release.

**G3 execution starts with:** Laravel API bootstrap and health endpoints, MySQL migration baseline, Docker local stack, CI quality gates, then authentication/tenant authorization/audit. No live billing, real customer data, or autonomous financial actions are in scope for the foundation slice.
