# ProfitLens G3 P1 — Ten-Lens Architect Review

**Date:** 8 December 2026  
**Repository:** `mgpwagle/ProfitLens`, branch `main`  
**Review scope:** PLAT-T011, PLAT-T012, PLAT-T013, PLAT-T014 and their immediate platform/security boundaries.  
**Evidence checked:** source files, migrations, feature tests, Docker Compose, CI workflows, current backlog/plan/context documents, and successful GitHub Actions runs #125 and #39.

## Review method and independence

This is a ten-perspective technical review performed against the repository evidence in this session. The perspectives are separated below to make coverage explicit; they are not ten external human reviewers or independently deployed AI agents. This review is not a penetration test, production certification, or accounting/legal sign-off.

## Executive result

**Overall: CONDITIONAL PASS for the implemented G3 P1 foundation; NOT production-ready.**

- API CI run #125: SUCCESS — PHPStan, syntax, Pint, PHPUnit, MySQL fresh/rollback/forward migration smoke, API image build, Docker Compose readiness/CORS and cleanup passed.
- Client CI run #39: SUCCESS — web tests/build, Flutter analysis/tests/APK, Docker/KVM setup, Android emulator boot, app launch and integration smoke passed.
- The evidence supports closing the defined foundation tasks, but does not prove production cloud storage, malware safety, outbox/inbox guarantees, full RBAC, production observability, scale, restore/DR, or independent security review.

## Ten architect perspectives

### 1. Platform / CI architect — PASS WITH ACTION
**Positive:** Both latest workflow runs are green, including MySQL migrations and the Android emulator smoke test.

**Finding CI-01 — P1:** The API workflow grants `contents: write` and commits generated/formatting changes from broad source directories after validation. This couples validation to source mutation and gives the workflow more write permission than a pure test workflow needs. Keep lockfile generation deterministic and isolated; prefer committing the lockfile as a normal reviewed source change, then reduce CI permissions to read-only. If automated lockfile updates are intentionally retained, constrain the exact files and document the bot-write threat model.

### 2. Application / modular architecture architect — PASS WITH GAPS
**Positive:** React/Vite, Flutter and Laravel API boundaries are distinct; backend remains the authority for workspace context and business rules.

**Finding APP-01 — P1:** Current API route surface is still a small platform foundation, not the full OpenAPI/product surface. Do not describe all ten business modules or the complete product as implemented. Keep feature delivery behind the planned ingestion and ledger gates.

### 3. Identity / session architect — CONDITIONAL
**Positive:** Opaque bearer sessions, expiry/revocation, workspace membership checks and client contract tests exist.

**Finding AUTH-01 — P1:** Email verification, OTP/password recovery, refresh-token lifecycle and complete web persistent-session/BFF handling remain open. Web token is memory-only; Android uses secure storage. Treat PLAT-T014 as client-contract foundation complete, not a finished production identity lifecycle.

### 4. Multi-tenant security architect — CONDITIONAL
**Positive:** Workspace resolution checks active workspace membership; file download query scopes by workspace and returns 404 for another tenant's file. Upload business reference is workspace-constrained.

**Finding TENANT-01 — P1:** Current evidence demonstrates workspace-level isolation for the tested file routes, not complete business/branch authorization across every future resource, job, cache, export and analytics path. Full RBAC/deny-by-default route coverage and adversarial business/branch tests remain release gates.

### 5. File / object-storage architect — CONDITIONAL
**Positive:** Local disk is private by default; generated UUID paths, file size/type allowlist, SHA-256 metadata, authenticated download and tenant-scoped lookup are implemented.

**Finding FILE-01 — P1:** File bytes are written before the `workspace_files` row and audit event are inserted, without a compensating delete or transaction spanning metadata/audit. If DB metadata or audit insertion fails, an orphaned private object can remain. Add failure-injection tests and compensating cleanup / a durable pending-upload state.

**Finding FILE-02 — P1:** The configured adapter is local filesystem only. S3-compatible production storage, KMS/key policy, malware quarantine/scanning, retention/deletion lifecycle and external storage deployment evidence are not implemented. This is a valid private-storage foundation, not production object-storage completion.

### 6. Queue / distributed-systems architect — CONDITIONAL
**Positive:** Database queue, after-commit dispatch, bounded worker attempts/backoff/timeout, failed-job persistence and a payload-free health summary exist.

**Finding QUEUE-01 — P1:** `QueueHealthCommand` hardcodes `jobs`, `failed_jobs` and the label `database:default`, while queue config supports environment-selected table/queue settings. The monitor can report the wrong queue or fail when custom table names are configured. Read the active queue connection/table/queue and failed-job table from configuration; add tests for non-default configuration.

**Finding QUEUE-02 — P1:** No transactional outbox/inbox, provider idempotency, replay/lease guarantees or external alert delivery is present. Retry flags alone do not guarantee exactly-once business effects. Keep this explicitly open before ingestion jobs can create ledger effects.

### 7. Database / migration architect — PASS WITH ACTION
**Positive:** Current CI exercises clean MySQL migration, rollback of recent migrations and forward migration again.

**Finding DB-01 — P1:** The Compose API container runs migrations on every API startup. This is tolerable for the single local stack but should not become a multi-replica production startup pattern; production needs a controlled one-shot migration/release job, expand/contract compatibility and rollback plan.

### 8. Observability / SRE architect — CONDITIONAL
**Positive:** Readiness checks database connectivity; queue health emits aggregate counts and oldest pending age without exposing job payloads.

**Finding SRE-01 — P1:** There is no demonstrated production metrics/tracing/correlation-ID pipeline, alert delivery, worker supervision evidence, backup/restore drill, RPO/RTO proof or disaster-recovery exercise. The command is an operator diagnostic, not a complete monitoring service.

### 9. Data protection / privacy architect — CONDITIONAL
**Positive:** Audit metadata filters sensitive key names; file responses avoid public storage paths and set no-store/nosniff headers.

**Finding PRIV-01 — P1:** Retention/deletion lifecycle, data export/deletion execution, regional hosting, encryption/key management, vendor DPAs and privacy/legal approvals remain open. The current audit key-name filter is useful but is not a complete data-loss-prevention control; values under innocuous keys still require disciplined allowlisting.

### 10. QA / release architect — CONDITIONAL
**Positive:** API and client automation covers meaningful platform paths, including Android emulator launch.

**Finding QA-01 — P1:** Current tests do not demonstrate failure recovery for object write succeeding while DB/audit persistence fails, configurable queue-table handling, or full cross-business/branch access denial. Add these as targeted tests before treating the related controls as release-ready.

## Documentation integrity finding

**DOC-01 — P1:** Current canonical documents are contradictory/stale. The README and G3 plan contain earlier milestone statements; the architecture README still says G2 conditional / no production code authorized while G2 owner approval and G3 execution are recorded elsewhere. The backlog search excerpts also surfaced old PLAT-T011–014 statuses. Reconcile the current status in one pass and label historical snapshots clearly. This inconsistency can cause incorrect task decisions even when source code is correct.

## Required remediation queue

| Finding | Priority | Recommended action | Release impact |
|---|---|---|---|
| FILE-01 | P1 | Atomic metadata/audit handling, orphan cleanup and failure-injection tests | Before production uploads |
| QUEUE-01 | P1 | Make queue health command configuration-aware and test custom table/queue | Before relying on monitoring |
| CI-01 | P1 | Remove unnecessary CI write scope/source mutation or tightly constrain it | Before hardening CI |
| DOC-01 | P1 | Reconcile README, architecture README, G3 plan, backlog and context log | Immediate governance cleanup |
| TENANT-01 | P1 | Full RBAC plus business/branch route/job/cache/export tests | Before multi-user/business release |
| QUEUE-02 | P1 | Implement outbox/inbox and idempotent side-effect contracts | Before ledger-affecting async jobs |
| FILE-02 | P1 | Production object store, malware scan/quarantine, KMS and retention controls | Before real customer documents |
| AUTH-01 | P1 | Verification/recovery and complete session lifecycle | Before public onboarding |
| DB-01 | P1 | Controlled migration job and upgrade/rollback strategy | Before multi-replica deployment |
| SRE-01 | P1 | Metrics/alerts, backup/restore and DR evidence | Before pilot/production |
| PRIV-01 | P1 | Retention/deletion, privacy/vendor and regional/key decisions | Before real customer data |
| QA-01 | P1 | Add the targeted negative/failure-injection tests above | Before release gate sign-off |

## Recommended immediate order

1. Fix QUEUE-01 and FILE-01 with regression tests.
2. Reconcile DOC-01 so all status documents agree with the verified CI evidence and residual production gates.
3. Tighten CI-01.
4. Continue full RBAC/tenant authorization and outbox/inbox work.
5. Keep production cloud storage, privacy, SRE, restore and independent review as explicit release blockers.

## Sign-off boundary

PLAT-T011–T014 may remain marked DONE for the agreed platform-foundation scope, with the residual limitations above tracked separately. This review does **not** approve G3 overall, G4 ingestion, production deployment, real customer data, or a 100,000-user capacity claim.


## Remediation status update — 8 December 2026

| Finding | Current status | Evidence / boundary |
|---|---|---|
| CI-01 (D3) | VERIFIED FIXED | API workflow run #133 (`48054852428`) passed with `contents: read`; no source mutation or push step remains. |
| DOC-01 (D4) | DOCUMENTATION FIX COMMITTED | Canonical README, architecture README, G3 plan, backlog and context log reconciled in commits `b92ba3f`, `9024e20`, `31e638a`, `7fe81ea`. |
| TENANT-01 (D5) | PARTIALLY IMPLEMENTED; CI PENDING | Current API routes now have exact role permission middleware and business/branch assignment foundations. Full OpenAPI operation binding and future job/cache/export/analytics scope enforcement remain release blockers. |
| QUEUE-02 (D6) | FOUNDATION IMPLEMENTED; CI PENDING | Transactional outbox, sequence allocation, leased publisher, bounded retries/DLQ and idempotent ordered inbox implemented with feature tests. External provider idempotency, operational replay/dual approval, alerting and MySQL concurrency/chaos proof remain open. |
| FILE-02 (D7) | PARTIALLY IMPLEMENTED; CI PENDING | ClamAV fail-closed scan, quarantine, deletion request and retention purge implemented. S3 adapter dependency is not in lockfile; cloud bucket/KMS/IAM deployment and integration evidence remain open. |

These are code changes and automated test intentions, not production approval. G3, pilot and real-customer-data gates remain open.


## Final remediation verification update — 8 December 2026

| Finding | Status | Verified evidence | Residual boundary |
|---|---|---|---|
| D3 CI-01 | VERIFIED FIXED | API #133 48054852428 SUCCESS; read-only contents permission and no source-mutating step. | Keep CI workflows read-only. |
| D4 DOC-01 | FIXED | Canonical docs reconciled; historical snapshots labelled. | Maintain change log. |
| D5 TENANT-01 | CURRENT API SURFACE VERIFIED | Role permission middleware, audited business/branch assignment APIs, tenant-safe composite FKs, business filters and branch allow-list middleware; API #48060351454 tests passed on SQLite and MySQL. | Future modules/jobs/cache/exports/analytics must enforce equivalent scoping. |
| D6 QUEUE-02 | LOCAL DURABLE FOUNDATION VERIFIED | Outbox/inbox schema and services, ordered sequences, SKIP LOCKED lease publisher, retry/backoff/DLQ, inbox dedupe/sequence gaps/retry/dead-letter, scheduler and health telemetry; API #48060351454 passed SQLite and MySQL feature suites. | Provider idempotency, approved replay, external alerts and production supervision remain. |
| D7 FILE-02 | APPLICATION FOUNDATION VERIFIED | Locked S3 adapter, private disk/KMS guard, ClamAV fail-closed scan, quarantine, delayed deletion and retention purge; API #48060351454 passed tests and container build. | Real bucket/KMS/IAM deployment, live S3 integration, ClamAV deployment and legal retention/hold policy remain. |

**Overall:** targeted code changes are CI-verified, but G3 is not production-ready. No independent human security review, penetration test, cloud deployment or production data approval is implied by these results.


## Ten-lens follow-up — 8 December 2026

The latest implementation pass confirmed and fixed three specific runtime gaps:

| Finding | Change | Regression coverage | Status |
|---|---|---|---|
| QUEUE-03: aggregate event ordering under concurrent publishers | Outbox claims now require every lower sequence for the same workspace/aggregate to be PUBLISHED. Dead-letter predecessors block later events until replay. | Dead-letter predecessor test verifies the next event remains PENDING. | Implemented; API CI #166 pending at documentation time. |
| FILE-03: false-positive retention purge | A false return from storage delete is now treated as failure; metadata remains DELETION_PENDING for retry. | Storage deletion failure injection test. | Implemented; API CI #166 pending at documentation time. |
| SRE-02: inbox retry backlog not reflected in health exit status | Queue health now exits non-zero while inbox retries are pending. | Inbox retry health assertion. | Implemented; API CI #166 pending at documentation time. |

### Remaining release blockers

These cannot be truthfully marked fixed from repository-only changes: email verification and account recovery; complete session lifecycle; scoping future feature routes/jobs/cache/exports/analytics; provider-specific idempotency and authorized replay; external alert routing and production worker supervision; production S3/KMS/IAM configuration and deployed ClamAV/signature monitoring; controlled production migrations; backup/restore and DR evidence; privacy/legal/vendor approvals; independent human security review; and owner manual app/device walkthrough.

**Review disposition:** targeted code defects above have fixes and regression tests awaiting CI. G3 remains conditional and NOT production-approved. No real customer data or 100,000-user capacity claim is authorized.
