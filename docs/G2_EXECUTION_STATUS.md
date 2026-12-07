# ProfitLens G2 Execution Status

Date: 7 December 2026
Status: IN PROGRESS
Owner approval: G1 prototype direction accepted for transition; G2 architecture not yet approved.
Production coding: Not authorized by this architecture draft.

## Deliverables created
1. G2 architecture blueprint — system context, modules, data flows, API conventions, transaction model, deployment topology and scale assumptions.
2. Logical data model — identity, workspace, business, branches, documents, catalogue, transactions, ledgers, payments, audit and insight snapshots.
3. Ledger invariants — inventory, costing, posting, idempotency, returns, reconciliation, cash and required integrity tests.
4. Security/tenant design — threat controls, membership/roles, privacy, upload security, AI document trust boundaries and review gates.
5. Initial API contracts — identity/workspace, upload/review/posting, operational resources, insights and entitlements.
6. ADR-0001 modular monolith and ADR-0002 workspace tenancy.

## Initial source-level checks
- All six G2 design files and index were created in GitHub.
- These are documentation deliverables only; no migrations, APIs, authentication or infrastructure were implemented.
- No independent architect/security review has been conducted.
- No load test or 100,000-user capacity test has been run.
- No production browser/device testing or application implementation is claimed.

## Blocking decisions
- First pilot vertical and representative workflows/documents.
- Workspace-to-business cardinality and branch stock ownership.
- Opening stock and goods-receipt policy.
- Tax-inclusive/exclusive, discounts, freight and landed-cost treatment.
- Money/quantity precision and multi-currency scope.
- Hosting provider/region, object storage and queue backend.
- Active/concurrent-user and upload workload assumptions for scale design.
- OCR/AI provider data retention, training use and processing region.
- Privacy/retention policy, languages, SLO/RPO/RTO and commercial billing decisions.

## Next G2 sequence
1. Resolve product/data decisions that affect schema and ledgers.
2. Expand ERD with indexes, constraints and lifecycle state diagrams.
3. Complete API request/response schemas and error/idempotency contracts.
4. Complete upload state machine, transactional outbox and posting/reversal sequence diagrams.
5. Produce threat model and tenant-isolation test matrix.
6. Define workload model and infrastructure cost/capacity options.
7. Obtain independent human architect and security review; close findings.
8. Obtain owner approval of G2 architecture pack before G3 foundation coding.

## Links
- Architecture index: docs/architecture/README.md
- Blueprint: docs/architecture/G2_ARCHITECTURE_BLUEPRINT_v1.md
- Data model: docs/architecture/G2_DATA_MODEL_ERD_v1.md
- Ledger invariants: docs/architecture/G2_LEDGER_INVARIANTS_v1.md
- Security: docs/architecture/G2_SECURITY_TENANCY_v1.md
- API contracts: docs/architecture/G2_API_CONTRACTS_v1.md
