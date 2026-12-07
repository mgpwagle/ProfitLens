# G2 Expert-Lens Re-review — Round 4

**Date:** 7 December 2026  
**Repository reviewed:** `mgpwagle/ProfitLens`, default branch `main`  
**Review scope:** G2 remediation closure pack v4, base MySQL schema contract, MySQL schema extension v2, OpenAPI 3.1 draft, ledger invariants, RBAC v2, outbox/inbox contract, privacy inventory, workload/SLO model, metric registry, OCR protocol, workspace lifecycle and execution status.

## Review method and independence disclosure

No separately deployed autonomous agent/subagent or external human specialist was available to execute this review. This is a fresh, role-based AI-assisted document review using ten specialist lenses. It is **not** ten independent agents, a human expert sign-off, a formal parser run, or an executed test suite. Findings are evidence-based static design review and must be confirmed by qualified independent reviewers before G2 approval.

## Scorecard

| Review lens | Result | Main concern |
|---|---|---|
| 1. Principal / enterprise architect | FAIL | Physical model remains split across base and extension drafts; unresolved cardinality and dependency rules. |
| 2. MySQL / data architect | FAIL | Cross-business branch references, incomplete movement source typing, partial-fulfilment uniqueness defect and incomplete operational tables. |
| 3. Inventory / accounting domain | FAIL | Fulfilment design is not connected to the authoritative movement model; WAC/transfer/return edge cases remain under-specified. |
| 4. API / backend architect | CONDITIONAL FAIL | OpenAPI paths exist but parser/client/operation audit absent; command semantics and endpoint-to-policy binding incomplete. |
| 5. Application security architect | FAIL | RBAC v2 uses wildcard route patterns and is not an exact operationId policy; tenant/business/branch authorization not proven. |
| 6. Privacy / data governance | CONDITIONAL FAIL | Register and provider evidence remain incomplete; legal basis, data region, processor terms and deletion evidence not approved. |
| 7. Flutter / client architect | CONDITIONAL FAIL | Upload contract is documented but no client state implementation or device interruption testing. |
| 8. AI / OCR architect | FAIL | No labelled permissioned corpus, calibrated thresholds or benchmark evidence. |
| 9. DevOps / SRE / scale architect | FAIL | No executable workload/cost model or load/DR evidence; 100k registered-user claim unproven. |
| 10. QA / reliability architect | FAIL | No executable schema/API/ledger fixtures, CI evidence or fault-injection suite. |

**Overall:** 0 PASS, 3 CONDITIONAL FAIL, 7 FAIL. **G2 remains NOT READY / NOT APPROVED. G3 remains BLOCKED.**

## Findings

### R4-001 — P0: Schema extension is not a safe executable migration
**Evidence:** `G2_MYSQL_SCHEMA_EXTENSION_v2.sql` is explicitly a separate design draft and ends with comments describing required ALTERs and missing tables. It is not a reconciled migration over the 32-table base schema. No MySQL parser/server execution or migration/rollback test is evidenced.

**Required:** Produce one dependency-ordered canonical schema/migration set, define migration versioning and rollback/forward-fix policy, execute from an empty MySQL 8.0.16+ database and from the prior schema, and attach FK/CHECK/index tests.

### R4-002 — P0: Branch/business integrity is not enforced in extension tables
**Evidence:** The extension separately references `(workspace_id,business_id)` and `(workspace_id,branch_id)` in fulfilments, balances, transfers, counts and adjustments. This proves each belongs to the workspace but does not prove that the selected branch belongs to the selected business. The transfer source/destination branch constraints likewise do not prove both branches belong to `business_id`.

**Risk:** A row can combine Business A with a Branch belonging to Business B in the same workspace, corrupting inventory scope and reporting.

**Required:** Add composite candidate keys and composite FKs such as branch `(workspace_id,business_id,id)`, then reference the complete tuple from every business+branch child. Add negative cross-business fixture tests.

### R4-003 — P0: Fulfilment line uniqueness prevents legitimate partial fulfilments
**Evidence:** `uq_fulfilment_sales_line_effect (workspace_id,fulfilment_id,sales_line_id)` allows only one line for a sales line within a fulfilment aggregate. More importantly, there is no enforced aggregate constraint preventing the sum of quantities across multiple fulfilments from exceeding the original sales-line quantity, nor an explicit partial fulfilment allocation/reservation model.

**Required:** Model multiple fulfilment effects per sales line with unique source-effect/idempotency key per command/line, and enforce cumulative fulfilled quantity <= eligible ordered quantity under a row lock. Add partial, concurrent and retry fixtures.

### R4-004 — P0: Fulfilment is not connected to inventory_movements
**Evidence:** Base `inventory_movements` only has typed source FKs for goods-receipt lines and sales lines. The extension creates `fulfilment_lines` but does not add the required typed `fulfilment_line_id` FK or exactly-one-source invariant. The existing `uq_sale_effect` also does not express fulfilment idempotency.

**Risk:** The proposed stock-out trigger cannot be represented as an authoritative, traceable ledger movement in the current schema.

**Required:** Add typed fulfilment source FK, exactly-one-source constraint/transactional guard, unique effect identity, linked reversal and immutable WAC/COGS snapshot. Remove or retire the ambiguous sales-line movement source for MVP.

### R4-005 — P0: Inventory projection and branch transfer semantics are incomplete
**Evidence:** `inventory_balances` is described as a projection but no rebuild watermark/version, replay cursor, reconciliation status or projection rebuild audit exists. Transfer lines have a single `disposition` value, which cannot robustly represent partial receipts mixed with loss and damage across multiple quantities. In-transit quantity/value is not a separate balance/ledger aggregate.

**Required:** Model transfer dispatch, partial receipts and loss/damage as quantity-specific events; add in-transit valuation and projection rebuild/version controls; prove ledger-to-projection reconciliation.

### R4-006 — P0: RBAC v2 is not yet an executable endpoint authorization matrix
**Evidence:** `G2_RBAC_PERMISSION_MATRIX_v1.yaml` contains wildcard endpoint entries such as `POST */approve`, `POST */post` and `POST */exports`; it does not enumerate the actual OpenAPI operationIds. It also has prose/configuration placeholders for amount thresholds and dual control.

**Risk:** New endpoints can ship without a matching authorization rule; wildcard matching may authorize unrelated command families.

**Required:** Generate a complete table with one row per OpenAPI operationId, exact HTTP method/path, action, resource scope, branch/business scope, field mask, required role/conditions, threshold and audit requirement. Fail CI if an operationId is unmapped or multiply mapped.

### R4-007 — P1: Outbox/inbox SQL does not implement the contract
**Evidence:** Base outbox lacks correlation/causation, producer, classification, retention, heartbeat, failure metadata, DLQ replay audit and publication timestamp. Inbox has only a primary key, workspace, aggregate sequence and non-null `processed_at`; it cannot represent received/pending/leased/retry/sequence-gap states or atomically track a consumer effect reference.

**Required:** Replace abbreviated DDL with contract-aligned columns and state transitions; enforce consumer+event uniqueness, tenant binding and aggregate sequence; test duplicate, out-of-order, lease expiry, poison message and replay.

### R4-008 — P1: Workspace/business/branch scoping is inconsistent across schema
**Evidence:** Several base tables use separate business and branch FKs, rather than a composite branch-to-business binding. The extension repeats this pattern. Workspace FK alone is insufficient to guarantee business/branch pair consistency.

**Required:** Define a canonical tenant/business/branch FK pattern and apply it to every branch-scoped document, receipt, sale, movement, return, payment and adjustment table. Add automated schema lint.

### R4-009 — P1: Financial invariants are prose-only
**Evidence:** Closure pack defines payment allocation/refund/credit-note/bank-match rules but base SQL does not demonstrate all balance caps, active reservation totals, credit-note allocation, chargeback state, or refund settlement/reversal constraints. No transactional service or concurrency test exists.

**Required:** Add canonical financial aggregates and transactional commands with row locking, idempotency and reversal; create competing transaction tests proving over-allocation/refund cannot occur.

### R4-010 — P1: Privacy and AI vendor governance remains an open gate
**Evidence:** Privacy inventory and closure pack are design-level; there is no completed field-level controller/processor/legal-basis register, signed DPA/provider-region evidence or deletion/backup restore test. OCR corpus is not yet permissioned or labelled.

**Required:** Counsel/DPO review, vendor register and contract evidence, approved retention schedule, data-subject workflow and deletion/tombstone replay test. Do not process real customer data through a provider until approved.

### R4-011 — P1: OCR evaluation has no empirical acceptance results
**Evidence:** Protocol describes proposed corpus size/splits and metrics but no dataset, labels, adjudication report, per-field/per-language calibration or locked test results exist.

**Required:** Create permissioned representative corpus, prevent supplier/template leakage, double-label/adjudicate, lock test set and approve field-specific thresholds and abstention capacity.

### R4-012 — P1: Capacity/SLO proposals are not measured or costed
**Evidence:** Workload model is planning-only; no measured active/concurrent user assumptions, tenant skew, provider quotas, DB pool budget, regional topology, monthly cost ceiling, load/soak/spike or restore report.

**Required:** Owner-approved workload and budget envelope, measured benchmark, queue/backpressure test, tenant hotspot test, failover and restore evidence. 100,000 registered users remains a target only.

### R4-013 — P1: Flutter upload recovery is not implemented or tested
**Evidence:** Client contract describes secure state persistence and WorkManager recovery, but there is no Flutter implementation or Android device evidence for process death, session expiry, network switching, low storage, logout/reinstall and abort.

**Required:** Implement resumable upload state machine and test on supported Android devices and poor-network conditions. Offline upload must never imply offline posting.

### R4-014 — P1: Metrics/requirements traceability remains partial
**Evidence:** Metric registry itself says expand to every BRD requirement and endpoint. Test IDs are references only; golden fixtures and expected outputs are not present as executable evidence.

**Required:** Complete requirement→operation→permission→metric→fixture→expected output→test path traceability and run it in CI.

## Cross-artifact concerns

1. The schema extension is separate from the base SQL and cannot currently be treated as one installable schema.
2. Business/branch consistency is weaker than the tenant model claims.
3. The fulfilment policy is stated in the documents but is not representable as a typed movement source in the current DDL.
4. RBAC v2 improves structure but does not map exact OpenAPI operationIds.
5. The outbox/inbox contract promises substantially more than the base SQL persists.
6. Workspace-level subscription/cardinality proposal is not fully represented in the schema.
7. All architecture and test status statements remain proposals unless supported by parser/test/approval artifacts.

## Required closure order

1. R4-002 and R4-008: enforce composite workspace/business/branch integrity.
2. R4-003 and R4-004: correct fulfilment partials and connect fulfilment to immutable inventory movement ledger.
3. R4-001 and R4-005: consolidate and validate canonical schema, transfer and projection semantics.
4. R4-006: generate exact operationId-level RBAC policy and automated coverage check.
5. R4-007 and R4-009: complete outbox/inbox and financial invariants.
6. R4-010 through R4-014: privacy, OCR, scale, Flutter and metric evidence.
7. Obtain independent human architect, application-security/privacy and qualified accounting sign-offs, then explicit owner approval.

## Decision

This round does **not** approve G2. The latest remediation improved documentation clarity but still leaves P0 data-integrity and authorization defects in the proposed physical design. Do not start G3 production implementation until these findings are resolved and independently reviewed.
