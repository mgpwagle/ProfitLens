# ProfitLens Architecture Pack

G2 status: DESIGN PACK PREPARED — CONDITIONAL REVIEW. Owner approval and independent human specialist reviews remain outstanding. No production code or migrations are authorized.

## Core architecture
- [Architecture blueprint](./G2_ARCHITECTURE_BLUEPRINT_v1.md)
- [Logical data model](./G2_DATA_MODEL_ERD_v1.md)
- [MySQL physical design and constraints](./G2_DATABASE_PHYSICAL_DESIGN_v1.md)
- [Ledger and data integrity invariants](./G2_LEDGER_INVARIANTS_v1.md)
- [Upload, posting and payment state machines](./G2_STATE_MACHINES_AND_SEQUENCES_v1.md)
- [REST API endpoint overview](./G2_API_CONTRACTS_v1.md)
- [Detailed API payload and error schemas](./G2_API_SCHEMAS_v1.md)
- [Threat model and tenant security test matrix](./G2_THREAT_MODEL_AND_TEST_MATRIX_v1.md)
- [Capacity, deployment and operations model](./G2_CAPACITY_AND_OPERATIONS_v1.md)
- [Architecture decision register](./G2_DECISION_REGISTER_v1.md)

## Architecture decisions
- [ADR-0001 Modular monolith](../decisions/ADR-0001-modular-monolith.md)
- [ADR-0002 Workspace tenancy](../decisions/ADR-0002-tenant-model.md)

## Review record
- [G2 internal multi-lens self-review](../reviews/G2_ARCHITECTURE_SELF_REVIEW_v1.md)

## Current boundary
The proposed tenant direction is: one person may belong to multiple workspaces; a workspace may contain one or more business profiles; each business contains branches. Branch inventory is branch-scoped. This direction is recorded for owner review and pilot validation.

The pack includes design-level controls for idempotent posting, immutable movements, explicit receipt/payment events, OCR/AI trust boundaries, tenant isolation across API/jobs/cache/storage/evidence, workload envelopes and recovery tests.

Open owner/specialist decisions include pilot vertical and sample documents; accounting approval of costing/tax/landed-cost/opening stock; currency/precision/language scope; hosting and data region; queue/object-storage providers; privacy/retention and OCR/AI vendor terms; actual workload, SLO/RPO/RTO and budget.

The 100,000 registered-user figure is a target, not proven capacity. No independent human architect/security/accounting review, production browser/device test, migration, penetration test, load test, failover or restore drill has been performed. G3 production implementation remains gated on G1/G2 approvals and review evidence.

## Remediation and canonical API contract
- [Consolidated G2 remediation addendum v2](./G2_REMEDIATION_AND_DESIGN_ADDENDUM_v2.md) — disposition for G2R-001 through G2R-016, proposed policies, table dictionary, RBAC, privacy, lifecycle, operations and release gates.
- [OpenAPI 3.1 draft](./openapi-v1.yaml) — machine-readable API contract draft; validation and contract tests remain pending.

## G2 second-round remediation pack — 7 December 2026
- [Execution pack v3](./G2_REMEDIATION_EXECUTION_PACK_v3.md) — consolidated disposition of R2-001–R2-014 and remaining gates.
- [MySQL schema contract](./G2_MYSQL_SCHEMA_CONTRACT_v1.sql) — typed relational core; draft only, not executed.
- [Machine-readable RBAC matrix](./G2_RBAC_PERMISSION_MATRIX_v1.yaml) — deny-by-default role/scope policy; review pending.
- [Privacy data inventory](./G2_PRIVACY_DATA_INVENTORY_v1.md) — data classes, purpose, retention and provider/legal checklist.
- [Workload/SLO model](./G2_WORKLOAD_SLO_MODEL_v1.md) — quantified sizing hypotheses; not proven capacity.
- [Outbox/inbox contract](./G2_OUTBOX_INBOX_CONTRACT_v1.md) — leases, sequence, retries, DLQ and fault tests.
- [Metric registry and traceability](./G2_METRIC_REGISTRY_AND_TRACEABILITY_v1.md) — metric definitions and starter QA map.
- [OCR evaluation protocol](./G2_OCR_EVALUATION_PROTOCOL_v1.md) — labelled corpus, calibration and abstention plan.
- [Workspace lifecycle](./G2_WORKSPACE_LIFECYCLE_v1.md) — proposed workspace/business/branch state model.
- [Canonical OpenAPI 3.1 draft](./openapi-v1.yaml) — repaired to one paths section and one components section; formal validation remains pending.

**Current gate:** G2 remains IN PROGRESS / REMEDIATION REQUIRED. No production coding authorization. Owner/accountant/privacy/security decisions and formal validation/tests remain open.
