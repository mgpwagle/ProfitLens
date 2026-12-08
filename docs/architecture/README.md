> **Current status — 7 December 2026:** G2 approved by the product owner; G3 authorized. The design baseline is accepted for controlled implementation. Remaining technical validation and independent human architecture/security/accounting reviews are carried forward as tracked risks and remain release gates. The canonical SQL draft is not a deployable migration.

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


## Round 3 remediation closure pack v4

See `G2_REMEDIATION_CLOSURE_PACK_v4.md` for the disposition of R3-001–R3-012, canonical proposed fulfilment/no-negative-stock inventory policy, missing schema entity catalogue, payment invariants, privacy/vendor gates, workload/cost model, metrics/golden fixtures, OCR benchmark, Flutter upload/offline contract and workspace lifecycle decisions.

Supporting contract updates:
- `G2_LEDGER_INVARIANTS_v1.md` now consistently specifies confirmed fulfilment as the sales stock-out trigger and hard no-negative-stock MVP policy.
- `G2_RBAC_PERMISSION_MATRIX_v1.yaml` version 2 specifies roles, endpoint/action bindings, scope conditions, thresholds and fail-closed responses.
- `G2_OUTBOX_INBOX_CONTRACT_v1.md` now specifies persisted event metadata, lease/heartbeat, failure/DLQ and sequence-gap state.
- Current `openapi-v1.yaml` includes upload abort (DELETE) and goods-receipt draft edit (PATCH); parser/linter validation remains pending.

**Gate:** design reconciliation improved; G2 remains NOT APPROVED. The SQL/ERD, formal API validation, implementations, automated tests, external specialist reviews and owner/accountant/privacy approvals remain outstanding. G3 remains blocked.


### Additional schema design artifact — G2 MySQL extension v2

Created `G2_MYSQL_SCHEMA_EXTENSION_v2.sql` with draft DDL for fulfilments, fulfilment lines, inventory balance projection, branch transfers/in-transit lines, stock counts, inventory adjustments, suppliers/product aliases, extraction runs and workspace invitations. It explicitly records remaining SQL extensions for typed movement source FKs and outbox/inbox metadata, plus outstanding expenses, supplier returns, payment/credit allocation, authentication/session/MFA, subscription/entitlement and document review tables. This is a partial design extension only: it has not been merged into the base schema, parsed, executed on MySQL, migration-tested or FK/concurrency-tested. R3-002 remains OPEN.


## Latest expert-lens re-review

See `../reviews/G2_EXPERT_LENS_REREVIEW_ROUND4_v1.md`. Round 4 score: 0 PASS, 3 CONDITIONAL FAIL, 7 FAIL. Critical remaining issues include branch/business FK integrity, partial fulfilment and typed movement modelling, incomplete canonical schema, operationId-level RBAC coverage and outbox/inbox DDL mismatch. Review used simulated AI role lenses, not independent human experts or deployed agents. G2 is not approved; G3 remains blocked.


## Current consolidated schema draft
- [G2 canonical schema draft v2](G2_MYSQL_CANONICAL_SCHEMA_DRAFT_v2.sql) is the consolidated 69-table draft, combining the base schema and the previously separate v2/v3 extension design in dependency order.
- The canonical file remains a draft, not a deployable migration. It is executed in isolated MySQL 8 CI for syntax/constraint smoke validation only; production migration generation, upgrade/rollback strategy, Laravel integration, concurrency and specialist approval remain separate gates.


## G2 validation and latest schema
- Canonical draft: [G2_MYSQL_CANONICAL_SCHEMA_DRAFT_v2.sql](G2_MYSQL_CANONICAL_SCHEMA_DRAFT_v2.sql) — base + extensions v2/v3, 69 table definitions in the current authoring inventory.
- Automated validation: [.github/workflows/g2-validation.yml](../../.github/workflows/g2-validation.yml), with MySQL 8 DDL execution, tenant branch-integrity smoke test, OpenAPI 3.1 validation and exact RBAC route coverage.
- Transaction rules and test IDs: [G2_TRANSACTIONAL_INVARIANTS_AND_TESTS_v2.md](G2_TRANSACTIONAL_INVARIANTS_AND_TESTS_v2.md).
- CI results, not documentation statements, determine whether the schema and contracts pass. Owner/legal/security/accounting/device/data approvals remain separate release gates.


### Latest CI result
The latest G2 validation run passed clean MySQL 8.0.46 schema execution, schema smoke checks, cross-business branch rejection, OpenAPI validation and 40-operation RBAC reference checks. See the run URL recorded in `docs/G2_EXECUTION_STATUS.md`. Upgrade/rollback migrations, Laravel integration/concurrency tests and external approvals remain open.


## SQL artefact execution order — important

The SQL files are versioned design history, not a sequence of scripts to run blindly:

1. `G2_MYSQL_CANONICAL_SCHEMA_DRAFT_v2.sql` — current consolidated 69-table baseline.
2. `G2_ACCOUNT_BUSINESS_FEATURE_PROMPT_EXTENSION_v4.sql` — additive account/business/profile/plan/feature/prompt extension; the G2 CI workflow runs this after the canonical baseline.
3. `G2_MYSQL_SCHEMA_CONTRACT_v1.sql`, `G2_MYSQL_SCHEMA_EXTENSION_v2.sql` and `G2_MYSQL_SCHEMA_EXTENSION_v3.sql` — historical intermediate design artefacts. Their table definitions overlap the consolidated canonical file. **Do not execute them after the canonical draft**; doing so will cause duplicate-table errors and may represent obsolete intermediate definitions.

The G2 CI workflow at `.github/workflows/g2-validation.yml` is the executable source of truth for the currently validated SQL order. Any change to these SQL artefacts must update the workflow/fixtures if needed and pass the MySQL 8 validation job. This CI check is not production migration approval.
