# G2 Remediation Closure Pack v4 — Round 3 findings

**Date:** 7 December 2026  
**Status:** DESIGN RECONCILIATION IN PROGRESS — NOT G2 APPROVAL  
**Scope:** R3-001 through R3-012 and cross-artifact contradictions.  
**Important:** This pack records design corrections and the remaining evidence/owner gates. It does not claim that a draft contract is implemented, parser-validated, security-tested, or independently approved.

## Executive disposition

| Finding | Disposition in this round | Evidence still required |
|---|---|---|
| R3-001 API lifecycle | Existing current OpenAPI already contains DELETE upload abort and PATCH goods-receipt draft edit; explicit lifecycle semantics are restated below. | OpenAPI 3.1 parser/linter, operation audit, generated client and API contract tests. |
| R3-002 physical schema | Complete missing-entity and typed-source catalogue defined in §3; base SQL remains incomplete. | Reconciled executable MySQL DDL, ERD, migrations, FK/CHECK/rollback tests. |
| R3-003 inventory policy | Canonical proposed policy aligned in ledger invariants: fulfilment triggers stock out; no negative-stock override. | Owner and accountant approval; golden tests. |
| R3-004 RBAC | Replaced coarse role notes with version 2 action/endpoint/resource/condition policy. | YAML parser, exact operationId coverage, Laravel policy tests, security sign-off and threshold configuration. |
| R3-005 payments | Transactional invariants and credit/refund/bank matching rules defined in §4. | DDL/service implementation and concurrency tests. |
| R3-006 privacy | Field/purpose/access/retention/vendor requirements consolidated in §5. | Counsel/DPO review, actual provider contracts and deletion/restore evidence. |
| R3-007 workload/SLO | Contradictory OCR/upload assumptions corrected as workload scenarios in §6. | Owner-approved envelope, cost ceiling and benchmark/DR evidence. |
| R3-008 outbox/inbox | Persisted envelope, lease, heartbeat, sequence and replay requirements added to contract. | SQL alignment and fault-injection integration tests. |
| R3-009 metrics | Full traceability contract and golden-fixture requirements in §7. | Complete BRD/API matrix, fixtures and reproducible test outputs. |
| R3-010 OCR | Evaluation protocol clarified; no thresholds are active absent calibrated corpus. | Permissioned corpus, adjudication, locked test report and privacy approval. |
| R3-011 Flutter | Offline/upload client state contract in §8. | Flutter implementation and Android interruption/background/network tests. |
| R3-012 workspace | Lifecycle and subscription cardinality proposal clarified in §9. | Owner decision on legal-entity cardinality, billing scope, owner recovery and closure. |

## 1. Canonical inventory decision proposed

The single proposed MVP rule is:

1. A posted sales document records demand and receivable; it does **not** decrement stock.
2. An authorized, confirmed and posted fulfilment is the only normal sales-side stock-out trigger. Partial fulfilment is supported and each fulfilment line is idempotent.
3. An aggregate Z report reconciles totals only; it never creates item-level movement.
4. Negative on-hand is prohibited in MVP with no override. Fulfilment locks the branch/product balance and rejects any quantity above available sellable stock.
5. A purchase invoice is not a goods receipt. Only accepted received quantities on a posted goods receipt increase sellable stock; damaged/rejected quantities are segregated.
6. No backdated posted movement in MVP. Late documents are reviewed and corrected by linked reversal/replacement.
7. A branch transfer uses source decrement, in-transit quantity/value, destination receipt and explicit transit loss/damage handling.
8. WAC is proposed at workspace/business/branch/product/base-unit/currency grain. Sale COGS snapshots are immutable. Returns reverse linked original cost snapshots where traceable.

The ledger invariants file has been updated to this wording. The older statement "sales deduct stock when posted under configured source policy" is superseded. These remain owner/accountant approval items; they are not approved accounting policy.

## 2. R3-001 API lifecycle reconciliation

The current OpenAPI draft contains:
- `DELETE /workspaces/{workspaceId}/uploads/{uploadId}` — aborts an uncompleted upload and schedules quarantined part deletion; returns 204, 404 or 409.
- `PATCH /workspaces/{workspaceId}/branches/{branchId}/goods-receipts/{receiptId}` — edits draft only, requires If-Match, creates no movement; returns 200/409/422.
- Receipt approve is distinct from receipt post. Approval alone creates no stock.
- Receipt post creates stock only for accepted received quantities.
- Upload part retries are checksum-bound and idempotent.

These operations are present in the fetched current OpenAPI file. This closes the *missing-path text finding* only. It does not validate the document. Every path still requires an operation audit for auth, request/response schema, error shape, idempotency, concurrency and tenant scope. The OpenAPI document must be parsed as OpenAPI 3.1 and generated-client compatibility tested before status can advance to validated.

## 3. R3-002 physical schema completion catalogue

The base `G2_MYSQL_SCHEMA_CONTRACT_v1.sql` is not a complete physical schema. The following tables/constraints are mandatory before implementation; this catalogue is the canonical gap list until the SQL and ERD are reconciled.

### Operational tables
- Fulfilments: `fulfilments`, `fulfilment_lines` (sales document/line reference, branch, requested/fulfilled quantity, state, confirmed actor/time, immutable cost snapshot).
- Inventory projection: `inventory_balances` (workspace, business, branch, product, base unit, quantity, value, WAC, version, updated_at); projection is rebuildable and ledger remains authoritative.
- Branch transfer: `branch_transfers`, `branch_transfer_lines` (source/destination, in-transit state, quantity, carrying value, receive/loss disposition).
- Stock count: `stock_counts`, `stock_count_lines` (snapshot quantity/version, counted quantity, variance, evidence, approval).
- Adjustments: `inventory_adjustments`, `inventory_adjustment_lines` (opening, damage, wastage, count variance, correction; reason/evidence/approval).
- Supplier returns: `supplier_returns`, `supplier_return_lines` linked to original receipt line where possible.
- Expenses: `expenses`, `expense_lines`, optional `expense_categories`; payment remains a separate event.
- Parties/catalogue: `suppliers`, `supplier_products`, `customers`, `customer_aliases`, `product_aliases`, `product_unit_conversions`.
- Documents: `document_extraction_runs`, `document_extraction_fields`, `document_review_revisions`, `document_occurrences` with immutable source provenance and versioning.
- Identity: `workspace_invitations`, `user_sessions`, `refresh_token_families`, `refresh_tokens`, `mfa_factors`, `mfa_recovery_codes`, password-reset and email-verification token tables.
- Subscription: `workspace_subscriptions`, `plans`, `plan_features`, `workspace_entitlements`, `usage_counters`, `billing_webhook_events` (provider event id unique/idempotent).
- Payments/finance: allocation/reversal linkage, credit-note allocation against receivable/payable, refund settlement and chargeback/dispute references, bank-match groups and reversals.

### Typed movement source rule
The current `inventory_movements` table has only receipt-line and sales-line source FKs. It must be extended with one typed FK per supported source type (fulfilment line, sales-return line, supplier-return line, stock-count adjustment line, inventory-adjustment line, transfer line, opening-stock line and reversal source), with a CHECK/transactional invariant that exactly one source is populated. Unique effect keys must prevent a source line from creating the same movement twice. Do not replace this with an unconstrained `source_type/source_id` polymorphic pair.

### Relational and deletion rules
- Every tenant-owned table has `workspace_id`; composite foreign keys bind child and parent to the same workspace. Business and branch keys are similarly composite where needed.
- Every business/branch-bound record must carry a consistent business and branch pair; enforce branch belongs to business in the same workspace.
- No cascade delete from workspace/business/branch to posted documents, movements, payments, audit or source evidence. Closure is state transition plus retention workflow.
- Draft child rows may be deleted only through parent draft lifecycle; posted rows are immutable and corrected by linked reversal.
- Session/token secrets are hashed/encrypted and never exported. Blob deletion removes object versions and derived copies subject to legal hold; backup tombstones replay after restore.
- Each table requires an explicit FK delete action, retention class, tenant index and uniqueness rule in the final schema catalogue.

The SQL draft has not yet been changed into a reconciled executable schema. Do not mark R3-002 closed until these entities are present in the ERD and SQL and the full DDL executes on MySQL 8.0.16+ with migration/rollback tests.

## 4. R3-005 financial invariants

All amounts are in one explicit currency per allocation; cross-currency allocation is rejected in MVP unless a separately approved FX transaction is modelled.

- Payment allocations must be positive, target exactly one receivable or payable, and satisfy: active allocations + active refunds/reservations <= settled payment amount; allocation <= current document outstanding. Lock payment and target rows in deterministic order inside one transaction.
- A concurrent allocation that would over-allocate must fail with conflict; no stale balance read is authoritative.
- Refund amount cannot exceed settled original payment less prior settled refunds, pending reservations and chargebacks. Refund state is REQUESTED → APPROVED → SETTLED/FAILED; reversal is linked and cannot erase settlement history.
- Credit note is not cash. On posting it reduces the linked receivable/payable outstanding via a separate credit allocation. Total active credit allocations cannot exceed credit-note amount or outstanding balance.
- Bank statement matches are proposals until confirmed. Confirmed match groups must reconcile to signed bank-line amount and payment amount; partial match is allowed only if group totals are bounded. Matching does not create a second payment or cash movement.
- Chargeback/dispute is a separate linked state and financial event, not a generic refund.
- Every financial command has idempotency, immutable audit, currency check, row locking and a reversal path. Service comments alone are not sufficient: constraints plus transactional tests are required.

## 5. R3-006 privacy and vendor evidence

The privacy inventory remains a proposal, not a legal conclusion. Before G2 closure, add a field-level register with columns: field/table, data subject, purpose, controller/processor role, legal basis/notice, sensitivity, access role, storage region, processor/subprocessor, retention trigger, deletion method, backup treatment, export behaviour and legal-hold exception.

Required gates:
- Qualified counsel/DPO confirms India DPDP applicability, notices, contracts, lawful purposes, cross-border transfers, employee/customer data requirements and retention.
- Maintain a provider register for hosting, object storage, OCR/AI, email, analytics and payments: legal entity, region, subprocessors, DPA, training use, prompt retention, deletion SLA, breach notice and audit evidence.
- No customer document or extracted text is used for shared-model training by default.
- No sensitive payloads, bank details, credentials or document text in logs/telemetry/crash reports.
- Data deletion must cover primary DB, object versions, OCR intermediates, caches, search indexes and provider copies; backup tombstones are replayed after restore.
- Seven-year business data and 35-day backup retention remain unapproved proposals, not legal requirements.
- Test export, correction, deletion, legal hold, restore/tombstone replay and tenant separation with evidence.

## 6. R3-007 workload and cost reconciliation

The earlier 20,000 uploaded documents/day vs 10,000 OCR jobs/day mismatch is resolved as an explicit planning scenario, not an assumption that every upload is OCR-eligible:
- 20,000 documents/day is a *stress scenario*, not baseline.
- 10,000 OCR jobs/day is a *provisional OCR capacity scenario* and implies up to 50% of uploaded documents are queued for OCR in that scenario; the product must either queue the remainder, reject/defer with clear status, or revise the envelope after owner/pilot data.
- Baseline, peak and stress cases must separately define uploads/day, eligible OCR fraction, pages/document, average/max bytes, report jobs, active users, peak concurrent users, tenant skew and retention.
- Capacity model must include API and worker CPU/memory, MySQL connection pool, storage growth, queue depth, OCR provider quota, network egress, cache and cost per tenant/document.
- Owner must set a monthly infrastructure + OCR/AI spend ceiling and quota/overage behaviour before vendor selection.
- SLO values (99.5%, p95 latency, RPO 15m, RTO 4h) are proposals only. No capacity, availability or recovery claim exists until load/soak/spike/failover/restore reports are attached.

## 7. R3-009 metric and test traceability

Each BRD requirement and API operation must map to: requirement ID/version, metric/command, source entities, entitlement, authorization action, test ID, fixture ID, expected output, tolerances, owner, automated test path, evidence artifact and gate.

Golden fixtures must be committed, synthetic or permissioned and deterministic. Minimum cases include:
- Sales with partial fulfilment and repeat command.
- Purchase invoice without receipt; receipt with accepted/damaged/rejected lines.
- Z-only reconciliation with zero SKU movements.
- Opening stock unknown cost; two receipts and WAC.
- Return resalable/damaged; supplier return; stock count and damage.
- Branch transfer in transit, receipt and loss.
- Partial/concurrent payments, credits, refunds, chargeback and bank matching.
- Currency mismatch, zero/negative revenue margin and missing-period coverage.
- Tenant-crossing IDs, role/branch boundary, export masking and legal hold.
- OCR ambiguous field and arithmetic mismatch.

No metric is DONE merely because it has a registry row. Expected numeric outputs and execution evidence must be checked in.

## 8. R3-011 Flutter offline/upload contract

The Android client must persist a resumable upload state machine: local job ID, workspace selector, source URI, content hash, byte size, MIME type, chunk size, accepted part map, server upload ID, retry schedule, cancellation state and last server state. Sensitive local metadata is encrypted at rest; authentication tokens use platform secure storage.

- Use Android WorkManager for deferrable background transfer; foreground transfer only where user-visible long-running work is required.
- Persist checksums and accepted part numbers; retry only missing/failed parts; verify server checksum before completion.
- Support pause/resume, cancellation/abort, network switching, process death, low storage, expired session, logout and app reinstall recovery.
- Do not queue a posting command offline. Offline upload can stage a document; server review/validation and posting remain online.
- Logout clears tokens and private cached business data according to policy; pending uploads require explicit discard or account re-authentication.
- Client shows upload accepted, queued, extracting, review required, failed/retryable and aborted states without claiming a document is posted.
- Validate on real Android devices and API 23+ target range chosen by product; test background limits, battery optimization and poor networks.

## 9. R3-012 workspace lifecycle and cardinality

Proposed MVP: one user may belong to multiple workspaces; one workspace is the tenant and subscription/entitlement boundary; workspace may contain multiple business profiles; each business owns branches; each membership has explicit business/branch allow-list. One workspace subscription covers all its businesses/branches subject to workspace quotas. Per-business subscriptions are deferred.

This is not approved until owner answers whether one workspace may contain multiple legal entities and whether each legal entity requires separate billing, tax identity, currency or data export. Do not conflate workspace with legal entity. Ownership transfer requires current owner and successor confirmation with recent MFA. Workspace closure blocks new writes and requires export, legal-hold check, pending-command/payment resolution and retention schedule; posted ledgers are not cascade-deleted.

## 10. R3-008 queue persistence reconciliation

The outbox/inbox contract now lists required persisted envelope, heartbeat, lease, failure, DLQ and sequence-gap fields. The current base SQL does not yet persist all of them. SQL must be expanded to match before implementation. Event payloads must be schema-versioned, classified, hashed, tenant-bound and free of raw source documents/secrets. Inbox effect and processed marker commit atomically. Sequence gaps are held and alerted, never silently skipped.

## 11. Release gate and outstanding approvals

G2 cannot pass until all of the following are evidenced:
1. OpenAPI 3.1 parser/linter passes; generated client and endpoint contract suite pass.
2. Full logical ERD and physical SQL align; MySQL 8 DDL, migrations, rollback and FK/CHECK tests pass.
3. Inventory policy and WAC examples approved by owner and qualified accountant.
4. RBAC policy parses, every operationId maps to explicit authorization, threshold and field-mask tests pass; security reviewer signs off.
5. Payment/credit/refund/bank-match concurrency tests pass.
6. Privacy counsel/DPO and vendor contract/data-region gates complete.
7. Owner approves workload, SLO, region and monthly cost ceiling; load/soak/spike and DR restore tests pass.
8. Outbox/inbox fault injection passes.
9. All metrics have golden fixtures and complete traceability.
10. OCR permissioned benchmark meets approved field thresholds and abstention policy.
11. Flutter interruption/offline/upload tests pass on supported Android devices.
12. Workspace/business/subscription cardinality and lifecycle decisions approved.
13. Independent human architecture, application security/privacy and accounting reviews are recorded.
14. Owner explicitly approves G2 and confirms G1 gate; only then can G3 production implementation begin.

## 12. Change log

- Reconciled R3-003 inventory trigger and no-negative-stock policy in the ledger invariant file.
- Replaced RBAC v1 coarse prose with v2 structured roles, action-to-endpoint map, conditions, field rules and fail-closed responses.
- Expanded outbox/inbox contract with persisted envelope and worker/consumer state requirements.
- Current OpenAPI contains upload abort and receipt draft edit routes; formal validation remains pending.
- R3-002, payment schema, privacy, workload, metrics, OCR, Flutter and workspace designs now have explicit closure criteria, but their implementation/evidence gates remain open.
