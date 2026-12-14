# ProfitLens — Master Documentation Index

**Canonical index:** this file is the navigation entry point for project documentation.  
**Repository:** `mgpwagle/ProfitLens`  
**Last updated:** 9 December 2026

## Current project state

- G0 requirements direction: owner-approved.
- G1: Account & Workspace screen direction approved; the full G1 exit checklist remains incomplete. The owner explicitly authorized G3 to start, with remaining UX/browser/device/accessibility work carried forward before feature release/pilot.
- G2 architecture: owner-approved on 7 December 2026. Technical, legal, security, accounting and operational validation gaps remain explicitly tracked.
- G3 platform foundation: started and authorized. TENANT-02 corrected-code CI passed; OPS-01 encrypted MySQL backup/restore hosted CI passed with production recovery decisions still open; OPS-02 observability implementation is in progress. The first catalogue and F2 supplier-price foundation is implemented but remains in CI/review; all ten feature modules and ledger workflows remain incomplete. See [G3 execution plan](G3_EXECUTION_PLAN_v1.0.md), [MySQL backup/restore runbook](operations/MYSQL_BACKUP_RESTORE.md) and [Observability runbook](operations/OBSERVABILITY.md).

## Project operating context

- [Continuous Execution & Blocker Log](CONTINUOUS_EXECUTION_LOG.md) — current owner directive, delivery sequence, verified evidence and owner questions.\n- [Project Context & Change Log](PROJECT_CONTEXT_LOG.md) — fast-scan project brief, architecture/product invariants, repository map, milestone snapshot, implementation notes and mandatory per-change logging protocol. Read this first at the start of each work session.

## Product and planning

- [Business Requirements Document v1.1](BRD_v1.1.md) — product vision, ten features, shared workflows and business rules.
- [Project Plan v1.0](PROJECT_PLAN_v1.0.md) — overall phases and milestones.
- [Implementation Plan v1.1](IMPLEMENTATION_PLAN_v1.1.md) — P0–P10 delivery sequence.
- [Master Task Backlog v1.0](TASK_BACKLOG_v1.0.md) — stable task IDs, priorities, dependencies and status.
- [G1 Execution Status](G1_EXECUTION_STATUS.md) — prototype milestone and outstanding UX verification.
- [G2 Execution Status](G2_EXECUTION_STATUS.md) — owner approval, CI evidence and carry-forward risks.
- [G3 Execution Plan v1.0](G3_EXECUTION_PLAN_v1.0.md) — platform foundation slices and exit criteria.

## Operations\n\n- [Observability and Queue Operations](operations/OBSERVABILITY.md) — request correlation, JSON logs, queue health signals and production alerting gaps.\n- [MySQL Backup and Restore](operations/MYSQL_BACKUP_RESTORE.md) — encrypted backup/restore procedure and recovery limitations.\n\n## Architecture and engineering

- [Architecture Pack README](architecture/README.md) — architecture artefact catalogue.
- [G2 Closure Pack v4](architecture/G2_REMEDIATION_CLOSURE_PACK_v4.md) — remediation dispositions and remaining conditions.
- [Canonical MySQL schema draft](architecture/G2_MYSQL_CANONICAL_SCHEMA_DRAFT_v2.sql) — design/CI reference, not a deployable migration.
- [OpenAPI 3.1 contract](architecture/openapi-v1.yaml) — API contract baseline.
- [Catalogue and Supplier Price API Contract v1](architecture/API_CATALOGUE_AND_SUPPLIER_PRICE_CONTRACT_v1.md) — units, products, suppliers/customers, confirmed conversions, supplier price history and evidence rules.
- [Transactional invariants and tests](architecture/G2_TRANSACTIONAL_INVARIANTS_AND_TESTS_v2.md) — financial/inventory consistency requirements.
- [RBAC permission matrix](architecture/G2_RBAC_PERMISSION_MATRIX_v1.yaml) — route-level policy reference.
- [Privacy data inventory](architecture/G2_PRIVACY_DATA_INVENTORY_v1.md) — data classes and legal/provider controls.
- [Outbox/inbox contract](architecture/G2_OUTBOX_INBOX_CONTRACT_v1.md) — delivery/retry/replay semantics.
- [OCR evaluation protocol](architecture/G2_OCR_EVALUATION_PROTOCOL_v1.md) — benchmark and confidence requirements.
- [Workload/SLO model](architecture/G2_WORKLOAD_SLO_MODEL_v1.md) — sizing hypotheses, not measured capacity.

## Requirements and account/business platform

- [Account, business, feature and prompt requirements](requirements/ACCOUNT_BUSINESS_FEATURE_PROMPT_REQUIREMENTS_v1.md)
- [Account/business/feature/prompt SQL extension v4](architecture/G2_ACCOUNT_BUSINESS_FEATURE_PROMPT_EXTENSION_v4.sql) — schema extension draft; not yet a Laravel migration.

## Operations and runbooks

- [MySQL backup and restore](operations/MYSQL_BACKUP_RESTORE.md) — encrypted logical database backup, isolated restore procedure, verification and recovery limitations.
- [Private file storage operations](operations/FILE_STORAGE_OPERATIONS.md)
- [Queue operations](operations/QUEUE_OPERATIONS.md)

## Reviews

- [G1 revalidation](reviews/G1_REVALIDATION_ARCHITECT_100_PERSONA_v1.md)
- [G2 architecture self-review](reviews/G2_ARCHITECTURE_SELF_REVIEW_v1.md)
- [G2 ten-role architecture review](reviews/G2_TEN_ROLE_ARCHITECTURE_REVIEW_v1.md)
- [G2 expert-lens re-review round 4](reviews/G2_EXPERT_LENS_REREVIEW_ROUND4_v1.md)
- [G2 remediation closure review evidence](architecture/G2_REMEDIATION_CLOSURE_PACK_v4.md)

## UX prototype

- [Clickable prototype entry point](mockui/index.html)
- [Mock UI README](mockui/README.md)

## Repository-level setup

- [README](../README.md)
- [Developer setup](../SETUP.md)

## Document governance

1. This index is the single navigation entry point; add new canonical documents here.
2. Prefer updating a current canonical document over creating another numbered variant.
3. Keep historical reviews as history, but mark superseded design drafts clearly.
4. Every task marked DONE must link to code/test/CI evidence.
5. Never describe simulated AI reviewer lenses as independent agents or human sign-off.
6. Never describe design SQL or a clean-schema CI import as a production migration or upgrade/rollback proof.

- [G3 P1 ten-lens architect review — 8 Dec 2026](reviews/G3_P1_TEN_LENS_ARCHITECT_REVIEW_2026-12-08.md) — conditional foundation pass, findings and remediation order; internal assisted review, not independent external sign-off.


## Provider abstraction and integration contracts

- [Provider Abstraction Architecture Contract v1.0](architecture/PROVIDER_ABSTRACTION_CONTRACT_v1.md) — owner-approved vendor-neutral AI/model gateway and payment gateway requirements, database-managed configuration, secure secrets, provider-independent subscriptions, routing/fallback, safety and acceptance tests.

## Current code review and restart

- [ProfitLens codebase review and restart plan — 14 Dec 2026](reviews/PROFITLENS_CODEBASE_REVIEW_AND_RESTART_PLAN_2026-12-14.md) — initial repository inventory, current CI failures, conservative Markdown cleanup decision, feature-by-feature review sequence and evidence-based pending task list. This is a plan/baseline, not a completed code audit.
