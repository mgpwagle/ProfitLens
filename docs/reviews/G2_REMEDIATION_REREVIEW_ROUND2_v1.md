# ProfitLens G2 — Remediation Re-review (Round 2)

Date: 7 December 2026  
Scope: review of `G2_REMEDIATION_AND_DESIGN_ADDENDUM_v2.md`, `openapi-v1.yaml`, and the updated G2 API/physical-design notes against the original G2R-001–G2R-016 findings.

## Review method and limitation
Ten separately scoped AI-assisted reviewer lenses were applied in this ChatGPT session. They are not ten independently deployed agents, external contractors, or human sign-offs. This is a documentation-level re-review. No OpenAPI parser/validator, MySQL DDL, migrations, application code, browser/device test, penetration test, load test, OCR benchmark, fault injection, or restore drill was run. Findings below are based on inspection of the current repository documents.

## Overall verdict
**FAIL — G2 is not ready for G3.**

The remediation materially improves the architecture: operational BI boundary is clearer; blob/document occurrence is separated; purchase receipt and sales fulfilment are distinguished; policy is server-owned; queue, privacy, offline upload, metrics and operations have more explicit treatment.

However, several original findings are only partially addressed, and the new API contract has a critical authentication security-contract defect. The addendum itself acknowledges that executable DDL, ERD, validation and tests remain outstanding.

### Reviewer scorecard

| Reviewer lens | Verdict | Main reason |
|---|---|---|
| 1. Principal / Enterprise Architect | CONDITIONAL FAIL | Module ownership improved, but lifecycle/cardinality and deployment decisions remain open |
| 2. Data / Database Architect | FAIL | Table dictionary is still abbreviated; complete columns, keys, cardinalities and executable constraints are absent |
| 3. Ledger / Accounting Domain Architect | FAIL | WAC proposal is clearer but negative stock, branch transfer costing, opening stock, rounding and complete worked cases remain unresolved |
| 4. API / Backend Architect | FAIL | OpenAPI has a critical login security inheritance error and incomplete lifecycle contracts |
| 5. Application Security Architect | FAIL | Auth contract incomplete; login is declared under global security and thus appears to require an existing session/token |
| 6. Privacy / Data Governance Architect | CONDITIONAL FAIL | Data classes and workflow are listed, but field-level inventory, legal basis, vendor schedule and deletion proof are not instantiated |
| 7. Mobile / Web Client Architect | CONDITIONAL FAIL | Offline upload states improved, but API recovery, refresh/revocation and conflict contracts are incomplete |
| 8. AI / Data Science Architect | CONDITIONAL FAIL | Calibration process described, but confidence thresholds remain unvalidated proposals and no labelled corpus exists |
| 9. DevOps / SRE / Scale Architect | FAIL | SLO/workload/DR are proposals without quantified approved workload or operational topology decisions |
| 10. QA / Reliability Architect | FAIL | No complete requirement-to-test matrix or executed validation evidence |

**Score: 0 PASS, 4 CONDITIONAL FAIL, 6 FAIL.**

## Critical and high findings

### R2-001 — P0: OpenAPI login inherits global authentication
The root OpenAPI document declares global `security: WebSession OR MobileBearer`. `/auth/login` does not override this with `security: []`, so the contract says login requires a valid session or bearer token before the user can log in. Registration and email verification correctly override the global rule; login does not. This is a contract-level blocker.

**Required:** set `security: []` for login and every other public auth endpoint; explicitly define security per endpoint. Validate with an OpenAPI 3.1 validator and generated-client/security review.

### R2-002 — P0: Authentication lifecycle remains incomplete
The API omits password-reset request/complete, refresh-token rotation/reuse detection, MFA enrollment/challenge/recovery, session/device listing and revocation, email change/verification, invitation acceptance/revocation and recovery endpoints. The document describes these controls conceptually, but clients cannot implement them from the contract.

**Required:** add complete request/response/error schemas, token/session lifetimes, replay behavior, rate limits, step-up requirements and state transitions. Separate web Sanctum cookie behavior from Flutter bearer/refresh behavior.

### R2-003 — P0: OpenAPI is not yet a complete or internally consistent contract
The server URL is a placeholder; multiple endpoints lack 401/403/404/409/413/415/429 and validation responses; login response does not define distinct web/mobile bodies; goods receipt returns a draft but no explicit approve/post lifecycle; fulfilment returns 202 without a command response schema; upload intent does not specify upload protocol, checksum headers, expiry and completion failure variants; no pagination/error envelope consistency; several schemas use unconstrained `{}`/additionalProperties. The cookie name also needs reconciliation with the actual Laravel Sanctum SPA cookie/CSRF contract.

**Required:** finish endpoint inventory, schemas, response/error catalogue and transport details. Keep web/mobile auth schemes distinct and test generated clients.

### R2-004 — P0: Data dictionary remains non-implementable
Many rows are entity summaries, not physical table definitions. Essential fields, PKs, FK columns, nullability, uniqueness, check constraints, indexes and cardinalities are not fully specified. Polymorphic references such as `payment_allocations.target_type/id`, `document_links.target_type/id`, `inventory_movements.source_type/id/line` and generic audit entity references cannot be protected by ordinary foreign keys as written. Composite tenant FK rules are stated generally, not enumerated relationship by relationship. `membership_role_assignments.role_key` is not clearly constrained to a workspace role row.

**Required:** deliver a complete relationship/cardinality ERD and per-table DDL specification; replace unsafe polymorphic financial references with typed nullable FKs or a rigorously constrained target model; enumerate tenant composite FK for every relation; define indexes, uniqueness, deletion and check constraints. Run MySQL 8 migration tests.

### R2-005 — P0: Inventory costing still has unclosed domain cases
WAC example covers one receipt and one sale, but policy does not define negative/insufficient stock, zero on-hand with residual valuation, late/backdated receipts, transfer between branches with different WAC, transfer in transit, opening stock evidence/valuation, unit conversion precision, rounding residuals, supplier returns, purchase price variance or stock count adjustments. The addendum says WAC per business + branch + product, but opening example and transfer semantics do not fully establish valuation ownership. Return example is limited to a linked resalable return.

**Required:** approve explicit policy and golden worked cases for each scenario; define whether negative stock is blocked or allowed, and how valuation is recovered; define transfer carrying cost and in-transit state; obtain accountant approval.

### R2-006 — P0: RBAC matrix still too coarse for implementation
Cells such as “all”, “approve”, “within limits”, “scoped”, “financial” and “limited” do not define resource/action/field permissions, limits, approval thresholds, dual control, branch inheritance, export scopes or conflict-of-interest rules. Owner/Admin/Manager combined permissions and support access need precise action-level semantics. The invite API allows role_key selection but does not express assignable-role ceiling or server-enforced branch scope constraints.

**Required:** publish a machine-readable permission catalogue and role assignment rules. Define action, resource, business/branch scope, conditions, thresholds, dual control, field visibility and audit event for every sensitive endpoint.

### R2-007 — P1: Financial event and allocation schema cannot enforce core invariants yet
The prose states allocations cannot exceed payment or outstanding balance, but the table dictionary does not specify target-specific outstanding balance model, locking scope, allocation reversal schema, credit-note line effects, refund state transitions, idempotency uniqueness, bank match cardinality or reconciliation rules. Polymorphic target IDs undermine referential integrity.

**Required:** define typed receivable/payable targets and transactional lock order; provide worked scenarios for partial allocation, overpayment, refund, chargeback, credit note, reversal and duplicate bank import.

### R2-008 — P1: Data retention schedule is only a proposal, not a privacy control design
Retention periods are placeholders, including the India eight-year evidence note. No field-level processing inventory, purpose/legal basis, controller/processor roles, data-subject request deadlines, data residency decision, subprocessors register, vendor-specific retention evidence or tested backup deletion mechanism is present.

**Required:** jurisdiction-specific legal/privacy review and completed data inventory; approve retention per data class and document provider contract/region/retention. Do not use real customer documents with a provider until approval.

### R2-009 — P1: Workload and SLO proposals lack measurable service model
100k registered users is correctly not claimed as achieved. But active/concurrent-user envelopes, tenant distribution, upload size distribution, OCR pages/day, peak RPS, queue throughput, database growth, report concurrency, retention and cost budget are not actually quantified. Proposed SLO/RPO/RTO are not owner-approved or tied to architecture sizing, alerting, on-call and recovery runbooks.

**Required:** owner-approved pilot/expected/peak workload model and budget; sizing and capacity tests; SLO/error budget, runbooks, failover and restore evidence.

### R2-010 — P1: Queue/outbox details need transaction and replay precision
Lease/outbox prose is improved but lacks exact event schema/version compatibility, claim SQL/isolation, lease timeout/heartbeat, max attempts and retention, consumer inbox uniqueness, per-aggregate sequence allocation, replay authorization, ordering behavior after poison event and reconciliation of missing events.

**Required:** define event envelope, inbox/consumer dedup schema, sequence allocation and failure/replay matrix; execute crash-at-each-boundary fault injection.

### R2-011 — P1: Metric registry and traceability remain conceptual
Metric fields are described, but no concrete metric catalogue with versioned formulas, sample inputs/outputs, null rules and golden fixtures is attached. Requirement-to-test traceability is a stated requirement, not an actual matrix mapping each BRD ID and G2 finding to API/table/permission/test/evidence.

**Required:** deliver first MVP metric registry and a traceability matrix with owners, test IDs, evidence and release status.

### R2-012 — P1: OCR thresholds are not evidence-based
Thresholds 0.98/0.80 and a 0.10 matching gap are proposed without calibration data. “Critical fields always reviewed” is conservative but needs explicit UI approval flow and field-specific risk. No labelled corpus, language coverage or benchmark is provided.

**Required:** assemble representative consented/redacted labelled corpus; calibrate by field/provider/language; measure precision, recall, ECE, abstention and error cost; retain abstention until approved.

### R2-013 — P1: Mobile offline and upload API mismatch
Flutter state machine describes resumable/chunked upload, but OpenAPI only returns a generic upload_url and does not define multipart/chunk protocol, offset/status query, chunk checksum, abort, retryable error codes or server-side resume semantics. Account switch/logout behavior and local encrypted queue key lifecycle are not testable from the API.

**Required:** specify upload protocol and status/abort endpoints, chunk semantics, device token revocation and offline queue recovery tests.

### R2-014 — P1: Workspace/business lifecycle decisions remain open
Workspace→business→branch hierarchy and ownership/transfer are described, but cardinality, branch inventory transfer, business closure, owner departure, membership removal, subscription scope and cross-business reporting remain unresolved owner decisions.

**Required:** approve pilot cardinality and lifecycle, and add state transitions and acceptance tests.

## Required remediation order
1. Fix R2-001 immediately; validate OpenAPI 3.1.
2. Complete authentication contract (R2-002) and API consistency (R2-003, R2-013).
3. Complete executable relational schema and ERD (R2-004), including typed financial relationships (R2-007).
4. Close costing/inventory cases with owner + accountant (R2-005).
5. Convert RBAC prose to enforceable permission catalogue (R2-006).
6. Complete privacy/vendor/legal decisions (R2-008) and workload/SRE evidence (R2-009).
7. Complete queue fault model, metric registry, traceability and OCR evaluation (R2-010–R2-012).
8. Resolve workspace/business lifecycle (R2-014).
9. Re-run the ten review lenses only after artifacts and validation evidence are updated.

## Gate decision
The remediation addendum is a useful design improvement but does not close all prior findings. Some P0 items remain open and R2-001 introduces a critical API authentication contract error. **G2 FAIL / REMEDIATION REQUIRED. G3 remains blocked.**

No production implementation or test evidence is claimed.
