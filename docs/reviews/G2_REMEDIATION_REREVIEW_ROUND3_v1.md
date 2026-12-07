# ProfitLens G2 Remediation Re-review — Round 3

Date: 7 December 2026
Scope: current main branch after the all-file remediation pass. Reviewed the v3 remediation pack, OpenAPI draft, MySQL schema contract, RBAC matrix, privacy inventory, workload/SLO model, outbox/inbox contract, metric registry, OCR protocol, workspace lifecycle, ledger invariants and state machines.

## Review method and honesty note
This was a fresh ten-role AI-assisted review in this session using current GitHub artifacts. The roles are review lenses, not ten separately deployed autonomous agents, independent model instances, or human specialist sign-offs. Documentation review only: no OpenAPI parser/linter, MySQL server, migration execution, generated-client test, Laravel/Flutter implementation, penetration test, OCR benchmark, load test, fault injection, backup restore or device test was run.

## Overall verdict: FAIL — G2 is not ready for G3
Score: 0 PASS, 3 CONDITIONAL FAIL, 7 FAIL.
G3 remains BLOCKED.

## Ten role reviews

| # | Reviewer lens | Result | Main reason |
|---|---|---|---|
| 1 | Principal / Enterprise Architect | CONDITIONAL FAIL | Stronger structure, but core domain scope and owner decisions remain; no complete module/data ownership and lifecycle closure. |
| 2 | Data / Database Architect | FAIL | 32-table SQL draft is not a complete implementable schema; key operational tables and lifecycle relationships are absent; not executed on MySQL 8. |
| 3 | Ledger / Accounting Domain Architect | FAIL | Inventory event model cannot represent all proposed movements with typed references; WAC/transfer/return rules conflict across documents; no accountant approval or golden fixtures. |
| 4 | API / Backend Architect | FAIL | API is structurally cleaner, but upload abort and goods-receipt draft edit operations are absent; endpoint response/request completeness and validator evidence remain missing. |
| 5 | Application Security Architect | FAIL | RBAC is not yet executable endpoint/field policy; auth/security contract lacks implementation evidence; tenant and session threat tests not run. |
| 6 | Privacy / Data Governance Architect | CONDITIONAL FAIL | Inventory is useful but category-level; legal basis, actual processors/subprocessors, jurisdictional schedule and deletion evidence are incomplete. |
| 7 | Mobile / Web Client Architect | CONDITIONAL FAIL | Resumable upload API is partial; no full Flutter offline queue, device recovery, secure local state, conflict handling or client contract test. |
| 8 | AI / Data Science Architect | FAIL | OCR evaluation protocol has no labelled corpus, calibrated thresholds, language evidence or measured review workload. |
| 9 | DevOps / SRE / Scale Architect | FAIL | Workload values are hypotheses, not derived or tested; queue schema omits operational fields promised by its contract; no cost, failover or restore evidence. |
| 10 | QA / Reliability Architect | FAIL | Traceability is a starter subset; no executable golden fixtures, automation map or release evidence; formal API/schema validation absent. |

## Findings and required fixes

### R3-001 — P0 — OpenAPI lifecycle is still incomplete
Evidence:
- Current path inventory has 36 paths and 40 operationIds, but /workspaces/{workspaceId}/uploads/{uploadId} exposes GET only; no DELETE abort operation is defined.
- Goods receipt has create/get/approve/post/cancel operations, but no PATCH draft-edit operation, despite the state/design describing draft editing.
- Upload contract/state machine describe abort/expiry and a complete resumable flow; the API surface does not provide abort.
- API has not been run through an OpenAPI 3.1 parser/linter; text-level reference scans are not formal validation.
Required:
- Add upload abort route with idempotent semantics and explicit response/error codes.
- Add draft receipt update route with ETag/version precondition and draft-only server validation.
- Audit every operation for complete request/response schemas, security overrides, error codes, pagination and command semantics.
- Run OpenAPI 3.1 parser/linter and generated-client generation/compilation.
Status: OPEN — P0.

### R3-002 — P0 — SQL schema is not a complete implementable domain model
Evidence:
- SQL currently defines 32 tables. Missing dedicated fulfilments/fulfilment-lines, inventory balance/WAC projection, branch transfer/in-transit, stock counts/count lines, inventory adjustments, supplier returns, expenses, subscriptions/entitlements, invitations, sessions/refresh-token families/MFA, document extraction versions/review revisions, and customer/supplier catalogue/aliases.
- inventory_movements has typed source FKs only for goods receipt lines and sales lines. It cannot enforce source linkage for return, transfer, count, damage/wastage, opening stock or supplier-return movements.
- outbox_events/inbox_events are minimal relative to the event contract; no complete lease/heartbeat/failure/DLQ metadata or consumer sequence guard.
- No explicit deletion actions/retention strategy per table; no complete per-table relationship/cardinality/deletion catalogue.
Required:
- Reconcile every BRD workflow/state machine to tables, typed source keys and transaction boundaries.
- Add missing tables and constraints; produce complete ERD and data dictionary.
- Execute create/rollback/upgrade migrations on MySQL 8.0.16+ and test FK/CHECK/unique/index behavior, tenant composite constraints and concurrent operations.
Status: OPEN — P0.

### R3-003 — P0 — Inventory ledger policy remains contradictory and under-modelled
Evidence:
- G2_LEDGER_INVARIANTS says itemised sales deduct stock when posted under configured source policy; remediation pack says sales invoice is not fulfilment and stock decreases only on confirmed fulfilment.
- State machine says negative stock is blocked by default but permits an explicit override; remediation pack says negative stock is prohibited in MVP.
- SQL movement table has no typed source references for transfers, customer/supplier returns, stock counts, adjustments or opening stock.
- WAC projection, in-transit value, cost snapshot ownership and zero-on-hand residual exception are not physically modelled.
Required:
- Choose one owner-approved sales stock event and make all docs/API/DDL consistent.
- Remove negative-stock override from MVP if no-negative is approved.
- Model typed source tables for every movement class and inventory balance/valuation projections with rebuild/reconciliation strategy.
- Accountant approves WAC, taxes, landed cost, discounts, returns, supplier variance and opening stock; add executed golden fixtures.
Status: OPEN — P0.

### R3-004 — P0 — Authorization matrix is not executable
Evidence:
- Role capabilities include vague labels such as approve_limited, post_limited and financial_by_config; conditions are prose strings rather than a machine-evaluable policy schema.
- Exact endpoint/action/resource/field mapping, branch inheritance, amount/quantity thresholds, export row/field scopes and dual-control enforcement remain unresolved.
- Owner threshold defaults are null; fail-closed behavior is described but not encoded as per-operation decisions.
Required:
- Define normalized permission/action/resource/scope/condition/decision fields, map every OpenAPI operation and background job, define field filters/export scopes, and add deny-by-default policy tests for every role/branch combination.
Status: OPEN — P0.

### R3-005 — P1 — Payment, credit, refund and bank matching invariants are incomplete
Evidence:
- SQL has payment/refund/credit-note/bank-match tables, but refund caps, active allocation totals, credit-note balance effects and bank-line/payment match totals are service comments only.
- Credit notes are not allocated against receivable/payable balances in the current typed allocation design.
- No chargeback/dispute workflow, refund reversal linkage or currency mismatch/FX decision.
Required:
- Add typed credit allocation and refund/reversal/chargeback lifecycle; define currency and lock ordering; enforce aggregate sums transactionally; test concurrent over-allocation, over-refund and bank reconciliation.
Status: OPEN — P1.

### R3-006 — P1 — Privacy register is not a field-level processing inventory
Evidence:
- Data categories are useful, but individual fields, exact purpose/legal basis, controller/processor role, region, provider/subprocessor, deletion method and retention trigger are not mapped per system field.
- Proposed seven-year business-record and 35-day backup schedules are not approved and must not be treated as legal requirements.
- No actual provider DPAs, residency or deletion/restore evidence.
Required:
- Produce field-level data map and processor register; obtain qualified jurisdiction-specific legal/privacy review; approve retention/legal-hold schedules; test export, deletion, backup tombstone replay and vendor deletion.
Status: OPEN — P1.

### R3-007 — P1 — Workload/SLO model is not evidence-based
Evidence:
- Workload numbers are hypotheses. Volume assumptions need reconciliation (20,000 uploaded documents/day vs 10,000 OCR jobs/day; concurrency and retention/cost envelope are not derived).
- No monthly cost ceiling, regional topology, DB connection budget, per-tenant skew profile, RTO test or restore result.
Required:
- Derive workload from pilot/business assumptions, reconcile volume conversion and retention, approve cost budget and SLO/RPO/RTO; execute staged load/soak/spike, tenant skew, queue burst, failover and restore.
Status: OPEN — P1.

### R3-008 — P1 — Outbox/inbox implementation contract and schema diverge
Evidence:
- Contract promises event fields including correlation/causation, producer, payload classification, aggregate version, heartbeat, failure class and DLQ details.
- SQL tables do not persist most of those fields; no explicit lease heartbeat, last-error/failure metadata, replay audit, inbox sequence-gap state or consumer-side transactional effect schema.
Required:
- Align SQL DDL and event contract; specify claim/lease SQL, stale lease handling, sequence-gap policy and replay audit; fault-inject publish-before-ack, duplicates, out-of-order, worker death, poison payload and tenant tampering.
Status: OPEN — P1.

### R3-009 — P1 — Metrics and requirement traceability are starter material
Evidence:
- Metric registry has 11 metrics and 12 grouped test rows; it does not map the complete BRD, all API operations, data-quality states and feature entitlements.
- Fixture names are referenced but no golden datasets or expected results exist.
Required:
- Map every requirement/API operation/data table to test ID, owner, automation path, evidence artifact and release gate; create golden datasets and execute formula-version regression tests.
Status: OPEN — P1.

### R3-010 — P1 — OCR protocol has no empirical evidence
Evidence:
- Protocol describes corpus and split targets, but no permissioned labelled corpus, adjudication record, language-specific report, calibration results or thresholds exist.
Required:
- Collect/de-identify representative documents under approved legal/vendor controls; report field accuracy, calibration and abstention by document type/language; prove review capacity and provider failure behavior.
Status: OPEN — P1.

### R3-011 — P1 — Flutter offline/resumable upload is only a server-side outline
Evidence:
- API describes 8 MiB parts and status/complete, but no abort endpoint currently exists.
- State machine says client stores upload_id and local source pointer but does not define secure local storage, encrypted queue, OS background transfer, checksum persistence, retries, cancellation, storage pressure, network switch, app reinstall or logout cleanup.
Required:
- Define Flutter client state machine and encrypted local metadata, secure source retention, retry/backoff, resume/abort semantics and tests across supported Android versions.
Status: OPEN — P1.

### R3-012 — P1 — Workspace lifecycle and billing/ownership model need owner decision
Evidence:
- Workspace/business cardinality and subscription scope are proposals. SQL does not contain subscriptions, entitlements, invitation, ownership transfer, closure requests or legal hold workflow tables.
- Global unique user email may be valid, but invitation/account merge and owner recovery behavior are not specified in database/API contracts.
Required:
- Owner approves workspace/legal-entity cardinality, billing scope, owner transfer/recovery and closure/retention. Add lifecycle persistence and transaction constraints.
Status: OPEN — P1.

## Cross-artifact contradictions
1. Ledger sales decrement: posted sales vs confirmed fulfilment.
2. Negative stock: default-block with override vs hard prohibition.
3. Receipt draft edit described but missing API operation.
4. Upload abort described but missing API operation.
5. Outbox event metadata promised but absent in DDL.
6. WAC branch/product scope and business currency ownership are not fully aligned with SQL columns.
7. Default error response coverage is a design declaration only until formal parser and endpoint response audit pass.

## Required closure order
1. Fix R3-001 API lifecycle gaps and validate OpenAPI.
2. Resolve R3-003 owner/accountant inventory policy and align every artifact.
3. Complete R3-002 schema/ERD, including typed movement sources and missing operational tables.
4. Complete R3-004 executable RBAC and endpoint mapping.
5. Resolve R3-005 financial invariants and R3-008 queue DDL/contract.
6. Complete privacy, workload, metric traceability, OCR benchmark, Flutter offline and workspace lifecycle evidence.
7. Re-run review and obtain independent human architecture, security/privacy and accounting sign-offs.

## Final gate
G2 remains FAIL / REMEDIATION REQUIRED. Do not start G3 production implementation. Documents are materially improved design proposals, not validated architecture, executable schema or implementation evidence.
