# ProfitLens G2 Remediation Execution Pack v3

Date: 7 December 2026
Status: UPDATED DESIGN DRAFT — VALIDATION / OWNER APPROVAL / INDEPENDENT REVIEW PENDING
Scope: second-round findings R2-001 through R2-014. This pack consolidates the follow-up design artifacts. It does not mean the findings are production-closed.

## R2 finding disposition

| Finding | Updated artifact / disposition | Remaining closure evidence |
|---|---|---|
| R2-001 public login inherited root security | OpenAPI explicitly declares public login and public auth operations with security empty | Run OpenAPI 3.1 validator and generated-client/security tests |
| R2-002 authentication lifecycle incomplete | OpenAPI auth lifecycle draft includes reset, refresh rotation/reuse, MFA, sessions, email change and invitation lifecycle | Laravel Sanctum/mobile implementation, token replay tests, independent security review |
| R2-003 API, errors, uploads, receipt and fulfilment incomplete | OpenAPI now includes Sanctum CSRF bootstrap on its correct root path, Laravel session cookie name, upload status/abort/part routes, receipt get/edit/approve/post/cancel, CommandAccepted for fulfilment and a shared default error response on all 40 operations | YAML/OpenAPI validator, full endpoint response audit, multipart integration and generated-client tests |
| R2-004 physical data model incomplete | G2_MYSQL_SCHEMA_CONTRACT_v1.sql supplies concrete MySQL table/column/PK/FK/unique/check/index definitions for identity, tenancy, documents, purchase/sales, receipts, returns, credit notes, refunds, bank matching, inventory, typed payment targets, idempotency, outbox/inbox and typed audit subjects | Reconcile every BRD entity; MySQL 8 parser/migration/upgrade/rollback/FK tests; final ERD; review deletion/index/cardinality |
| R2-005 WAC edge cases | Proposed conservative MVP: prohibit negative stock; no backdated posted events; branch transfers carry source WAC through in-transit; return reverses original sale cost; zero-on-hand residual value is quarantined for reconciliation; precision and rounding rules are explicit in ledger addendum | Owner and independent accountant must approve costing/tax/landed-cost/opening stock and golden fixtures |
| R2-006 RBAC too coarse | G2_RBAC_PERMISSION_MATRIX_v1.yaml provides deny-by-default role capabilities, assignable-role ceiling, branch scope, dual-control and audit rules | Map every endpoint/action/field; owner approval of monetary thresholds; independent security review and automated policy tests |
| R2-007 polymorphic financial references | SQL schema uses typed receivable_id/payable_id allocation FKs, exact-one-target CHECK, composite workspace FKs, and typed receipt/sale movement source FKs | Credit-note/refund/bank-line/match tables are now in the SQL draft; chargeback lifecycle, transactional balance invariants and concurrent allocation/reversal tests remain |
| R2-008 privacy inventory incomplete | G2_PRIVACY_DATA_INVENTORY_v1.md defines data classes, purposes, access, proposed retention, provider/legal evidence and deletion/backup treatment | Qualified counsel/DPO review, provider DPAs/subprocessor register, legal basis, residency and tested deletion evidence |
| R2-009 workload/SLO not quantified | G2_WORKLOAD_SLO_MODEL_v1.md supplies explicit sizing hypotheses, definitions and load/DR test plan | Owner approves assumptions/budget/SLO/RPO/RTO; run load/soak/spike/failover/restore tests |
| R2-010 queue fault model incomplete | G2_OUTBOX_INBOX_CONTRACT_v1.md specifies event envelope, transaction boundary, leases, SKIP LOCKED claim, inbox dedup, aggregate ordering, retries and DLQ | Implement and fault-inject; verify SQL isolation and no duplicate ledger effects |
| R2-011 metrics/traceability conceptual | G2_METRIC_REGISTRY_AND_TRACEABILITY_v1.md provides first metric definitions and requirement-to-test IDs | Expand to full BRD/API traceability; create golden fixtures and execute CI tests |
| R2-012 OCR thresholds unvalidated | G2_OCR_EVALUATION_PROTOCOL_v1.md defines corpus split, field metrics, calibration, abstention and human review | Collect permissioned labelled corpus; validate thresholds; approve language/provider scope |
| R2-013 mobile resumable upload incomplete | OpenAPI adds part upload, status, abort and completion; 8 MiB part proposal and checksum idempotency | Flutter offline queue/resume implementation and interruption/network-switch/device-restart tests |
| R2-014 workspace/business lifecycle unresolved | G2_WORKSPACE_LIFECYCLE_v1.md defines proposed cardinality, states, closure, owner transfer, branch transfer and subscription scope | Owner confirms legal-entity/workspace/branch/subscription cardinality and recovery rules |

## Cross-artifact rules that supersede conflicting drafts
1. Workspace is the security tenant. Business and branch are explicit scopes. Client IDs never prove authorization.
2. Financial references are typed; do not add polymorphic target_type/target_id fields for receivable/payable or stock source effects.
3. Stored binary blob and business document occurrence are separate. Same bytes may be linked to multiple document occurrences inside one workspace; no cross-workspace deduplication.
4. Purchase invoice is not receipt. Only posted accepted goods-receipt quantities create positive inventory movements.
5. Sales invoice is not fulfilment. Proposed MVP stock decrement trigger is confirmed fulfilment; owner approval remains required.
6. MVP inventory policy proposal: no negative stock; fulfilment is rejected if available branch quantity is insufficient. Do not silently create negative valuation.
7. Posted events are not backdated in MVP. Corrections use linked reversal and replacement at current effective time, with audit; backdated import is a controlled migration-only workflow.
8. Branch transfer is paired source and destination movement at source carrying WAC, with in-transit state; no direct branch reassignment.
9. Web uses Laravel Sanctum SPA cookie/CSRF contract. Draft names Laravel default laravel_session and XSRF-TOKEN / X-XSRF-TOKEN; deployment must verify actual SESSION_COOKIE and stateful-domain configuration. Mobile uses short-lived bearer plus rotating opaque refresh token.
10. Asynchronous command acceptance is a durable receipt with command_id/status_url/request_id; status endpoint is authoritative. Idempotency key plus immutable request hash is required for retry-sensitive writes.
11. No raw secrets or unredacted documents in logs/events. AI/OCR extraction is a proposal only; deterministic validation and human review gate posting.
12. Metric outputs carry value status, coverage, formula version, source evidence and assumptions. Missing data is null/unavailable, not zero.

## Explicit owner/accountant decisions still open
- Pilot vertical and representative real source documents.
- Whether a workspace can contain multiple legal entities; subscription scope.
- Approval of no-negative-stock and fulfilment stock trigger.
- WAC policy, opening stock evidence, landed cost, discounts, tax treatment, supplier returns, purchase variance, rounding and quantity precision.
- Supported currency, languages and tax regimes.
- Role assignment, field masking, dual-control monetary thresholds and break-glass policy.
- Hosting region/provider, queue/cache/object storage, budget, workload and SLO/RPO/RTO.
- Privacy legal basis, retention, deletion, legal hold, cross-border transfer and AI/OCR provider terms.

## Validation / implementation boundary
The OpenAPI file has been rebuilt and structurally inspected: one root paths section, one components section, 36 unique path keys, 40 unique operationIds, 40 default error responses and no unresolved component references in a text-level reference scan. It has not been parsed by an OpenAPI 3.1 validator. The SQL file is a schema contract draft and has not been executed against MySQL 8. No migrations, Laravel endpoints, Flutter upload client, RBAC middleware, queue workers, OCR benchmark, load tests, penetration tests, browser/device tests, restore drills or human specialist reviews have been completed.

G2 remains IN PROGRESS / REMEDIATION REQUIRED. G3 production implementation remains BLOCKED until owner decisions, formal validation, executable database tests, independent architecture/security/accounting reviews and explicit owner approval.
