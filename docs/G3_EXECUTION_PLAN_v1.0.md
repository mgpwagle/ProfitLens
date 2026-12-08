# ProfitLens — G3 Platform Foundation Execution Plan

**Version:** 1.0  
**Date:** 8 December 2026  
**Status:** STARTED — owner-authorized after G2 approval  
**Repository:** `mgpwagle/ProfitLens`  
**Architecture:** React web + Flutter Android; PHP 8.3+ Laravel REST API; MySQL 8; modular monolith; private object storage; durable queues.

**Current status — 8 December 2026:** PLAT-T001–T014 are DONE for their defined foundation scope (API #125; client #39). D1/D2 passed API #132; D3 passed API #133; D4 docs are reconciled. D5 current API RBAC/business/branch allow-lists, D6 outbox/inbox ordered delivery/retry/DLQ/health, and D7 ClamAV quarantine/retention plus locked S3 adapter/KMS guard passed API #48060351454, including MySQL feature tests and Compose readiness. G3 overall remains OPEN; real cloud deployment, provider-specific idempotency/replay/alerts, future feature resource scoping, privacy/legal, backup/DR and independent reviews remain open.

## 1. Gate decision and boundaries

The product owner approved G2 on 7 December 2026 and authorized G3. The existing G1 status file records that the full G1 exit checklist was not formally passed (the Account & Workspace screen direction was approved). The product owner has now explicitly directed that G3 start. Treat this as authorization to begin G3 foundation implementation while carrying the remaining G1 UX/browser/device/accessibility validation into G3; it does not retroactively mark G1 fully passed. Those UX items must be completed before the affected feature releases and pilot.

This does not claim that G2 technical work is fully closed. The MySQL 8 clean-schema CI import, OpenAPI validation and RBAC reference checks passed, but Laravel production middleware, upgrade/rollback migrations, financial concurrency services, outbox fault recovery, OCR benchmark, privacy/legal approvals, load/DR evidence, Flutter device testing and independent human specialist reviews remain outstanding. Track them explicitly; do not silently mark them complete.

**G3 scope:** executable application skeleton and trusted shared platform foundations. No live payment/billing integration, no production customer data, no autonomous posting or external business actions.

## 2. Delivery slices

### G3-A — API and local development foundation (first slice)
1. Initialize Laravel application under `services/api` on PHP 8.3+.
2. Add safe configuration and `.env.example`; never commit credentials.
3. Add liveness and readiness endpoints. Readiness checks dependencies without leaking secrets or internal diagnostics.
4. Configure MySQL 8 connection and Laravel migration conventions.
5. Add Docker Compose for API, MySQL and queue worker, with health checks and persistent local DB volume.
6. Add CI for PHP formatting/static analysis/unit tests and migration smoke tests.
7. Document one-command local startup, reset and test commands.

**G3-A exit:** fresh clone can start locally; API health responds; DB connectivity/migrations pass on clean MySQL 8; CI is green; no secrets are tracked.

### G3-B — Identity and secure sessions
1. Implement registration/login/logout and session/token lifecycle per approved API contract.
2. Hash passwords with Argon2id or bcrypt; never reversibly encrypt passwords.
3. Implement email verification, OTP/reset flows with hashed short-lived challenges, attempt limits and rate limits.
4. Implement session listing/revocation and secure cookie/token handling for web/mobile.
5. Add security headers, CORS/CSRF policy, throttling and audit events.
6. Test expiry, replay, revocation, enumeration resistance and concurrent refresh/session behavior.

**G3-B exit:** automated auth tests pass; no raw credentials/OTP/tokens in logs; revoked/expired sessions cannot access protected routes.

### G3-C — Workspace tenancy and authorization
1. Implement workspace membership and business/branch context resolution.
2. Enforce deny-by-default policy on every protected route and resource.
3. Enforce workspace/business/branch scopes in queries, policies, jobs, cache keys and file access.
4. Implement plan entitlement checks server-side; UI hiding is not authorization.
5. Add audit records for membership, role, access and critical mutations.
6. Add adversarial cross-workspace, cross-business, cross-branch and IDOR tests.

**G3-C exit:** a user in tenant A cannot read, mutate, export, enqueue or download tenant B data; route coverage and negative tests are automated.

### G3-D — Operational reliability foundations
1. Add durable queue configuration, retry/backoff, failed-job visibility and idempotent job conventions.
2. Add outbox/inbox implementation aligned with the G2 contract.
3. Add structured redacted logs, correlation IDs, metrics and health telemetry.
4. Add private object-storage adapter and upload authorization boundary.
5. Add backup/restore runbook and prove local/staging restore.

**G3-D exit:** retry/replay/failure tests pass; file access is private and tenant-scoped; restore evidence is recorded.

### G3-E — Web/mobile API connectivity
1. Initialize React + Vite web client and typed API client.
2. Initialize Flutter Android client and shared API contract models.
3. Implement login/session handling and business/workspace selection.
4. Verify supported browser and Android emulator/device matrix.

**G3 exit:** platform foundation is integrated, tenant-safe, observable and tested; no unsupported capacity claim is made.

## 3. Initial execution order and task tracking

| Order | Backlog ID | Deliverable | Priority | Current status |
|---:|---|---|---|---|
| 1 | PLAT-T001 | Laravel API bootstrap and health endpoint | P0 | DONE — CI run 47876562886 |
| 2 | PLAT-T002 | MySQL 8 connection and versioned migration workflow | P0 | DONE — fresh/rollback/forward migration passed |
| 3 | PLAT-T003 | Docker Compose API/MySQL/worker stack | P1 | DONE — API CI run 47887355561: Compose validation, image build, stack startup, readiness/CORS and cleanup passed |
| 4 | PLAT-T004 | React/Vite web foundation and API health connectivity | P1 | DONE — web production build and API health/CORS evidence passed |
| 5 | PLAT-T005 | Flutter Android foundation and emulator smoke | P1 | DONE — client run #39 passed Flutter analysis/tests, APK build, Docker emulator boot, app install/launch and integration smoke |
| 6 | PLAT-T006 | Authentication and session revocation | P0 | DONE — auth/session feature tests passed |
| 7 | PLAT-T007 | Workspace membership and tenant scoping | P0 | DONE — cross-workspace API/query tests and current workspace route RBAC/business/branch allow-list tests passed; future feature/job/cache/export/analytics scope binding remains an implementation gate. |
| 8 | PLAT-T008 | Audit event foundation | P0 | DONE — identity/session/workspace events and redaction tests passed |
| 9 | PLAT-T009 | API validation and error envelope | P1 | DONE — API workflow run #109 contract tests passed |
| 10 | PLAT-T010 | Server-side feature entitlement service (mock plan provider) | P1 | DONE — fail-closed entitlement tests passed; no billing integration |
| 11 | PLAT-T011 | CI lint/static analysis/test/build gates | P1 | DONE — API #125 and client #39 passed foundation gates; D1/D2 verified by API #132 and D3 by API #133. Extended API run #48060351454 passed PHPStan, Pint, SQLite/MySQL feature tests, image build and Compose readiness. |
| 12 | PLAT-T012 | Private workspace file storage and tenant authorization | P0 | DONE — private storage, workspace authorization and D1 cleanup verified; D7 adds fail-closed ClamAV scanning/quarantine, deletion/retention lifecycle and locked S3 adapter/KMS guard. API #48060351454 passed feature/MySQL tests and image build. Real bucket/KMS/IAM and deployed scanner evidence remain production gates. |
| 13 | PLAT-T013 | Queue retries and failed-job monitoring | P0 | DONE — database worker/retry/failed-job monitoring passed API #125; D2 configured health discovery passed #132; D6 outbox/inbox ordered delivery/retry/DLQ, scheduled publisher and health metrics passed API #48060351454. Provider idempotency, approved replay and external alerts remain. |
| 14 | PLAT-T014 | Web/mobile API clients and auth handling | P1 | DONE — both client contract suites pass; local token expiry and 401 session clearing implemented; no refresh-token endpoint |

Task IDs remain stable in `docs/TASK_BACKLOG_v1.0.md`. A task is DONE only with code, tests, passing CI and evidence/commit reference. Historical execution notes later in this plan may preserve earlier statuses as-of their date; the current status paragraph and task table above supersede those snapshots.

## 4. Mandatory engineering rules

- Laravel is the sole authority for financial, inventory, entitlement and authorization decisions.
- Use migrations as the deployable schema source. The 69-table SQL design/CI import is a reference baseline, not a production migration.
- Never expose secrets, raw OTPs, passwords, access tokens, raw uploaded documents or unnecessary PII in logs.
- Tenant scope must be enforced server-side across HTTP, DB, queues, cache, storage, exports and analytics.
- Financial writes use DB transactions, idempotency keys, explicit locking and immutable audit/movement records.
- Confirmed fulfilment is the sales stock-out trigger; MVP prohibits negative stock. Posted sales documents alone do not deduct stock.
- AI/OCR output remains untrusted until deterministic validation and required human review.
- Do not connect live billing or use real customer data before the relevant commercial, privacy, vendor and security gates are approved.
- No claim of 100,000-user capacity without measured load/soak/failover evidence.

## 5. G3 definition of done

- Clean clone and documented local setup work on supported developer environments.
- Laravel API and MySQL 8 migrations boot from an empty database.
- CI runs formatting, static analysis, unit, migration, contract and tenant-isolation tests.
- Authentication/session revocation, membership/RBAC, audit, idempotency, queue and private storage controls are implemented and tested.
- Cross-tenant negative tests pass at API, DB, queue and file-access boundaries.
- Logs/metrics are redacted and operationally useful.
- Backup and restore are demonstrated; open legal/vendor/security/accounting decisions are documented.
- G3 exit review records evidence, residual risks and owner approval before moving to G4.

## 6. Open decisions carried forward

Pilot vertical and sample documents; opening stock and costing/tax/discount/freight policy; currency/precision/language; hosting provider/region and budget; privacy/retention/deletion/legal basis; OCR/AI provider terms; SLO/RPO/RTO; independent architecture/security/accounting reviews. These decisions must be resolved before the corresponding feature or pilot gate, not guessed in code.


## P0 implementation status — core identity, tenant and audit slice COMPLETE

All changes are committed directly to `main`; this is a solo-owner repository and no PR approval is required.

Implemented:
- Laravel 12 / PHP 8.3 API bootstrap with liveness and database readiness endpoints.
- Versioned MySQL 8 migrations for workspaces, users, memberships, businesses, branches, auth sessions and audit events.
- Encrypted account email with a dedicated keyed HMAC lookup secret; passwords are hashed and bearer tokens are stored only as SHA-256 hashes.
- Registration, login, authenticated profile, session listing, logout, token expiry and per-session revocation.
- Workspace creation with atomic OWNER membership assignment; active-workspace and membership checks.
- Tenant-scoped business listing. Cross-workspace membership and query-isolation tests deny access to another workspace.
- Audit events for registration, login, logout, session revocation and workspace creation. Sensitive metadata keys are redacted.
- Reproducible Composer dependency installation using committed `services/api/composer.lock`.
- Main-branch CI: PHP syntax, Pint formatting, PHPUnit/SQLite, MySQL 8 fresh migration, rollback of both migrations, and forward migration.

**Validation evidence:** GitHub Actions run [#76](https://github.com/mgpwagle/ProfitLens/actions/runs/47876562886) completed successfully. PHPUnit reported **12 tests and 78 assertions**; MySQL 8 migration fresh/rollback/forward passed; dependency install, syntax and formatting steps passed.

**P0 slice accepted:** PLAT-T001, PLAT-T002, PLAT-T006, PLAT-T007 and PLAT-T008 are marked DONE in the backlog.

**Not production-ready / remaining G3 gates:** email verification/OTP/password reset; full role-permission matrix (ARCH-T048); business/branch policies beyond the implemented workspace boundary; private object storage (PLAT-T012); durable queue/retry/failed-job monitoring (PLAT-T013); Docker/local stack; React/Flutter clients; complete migration upgrade/rollback strategy for future schema versions; load/restore/DR evidence; privacy/vendor approvals; production key management and independent human security review. Do not connect real customer data or expose the API publicly until the relevant gates are closed.


## 6. G3 P1 platform implementation update — 7 December 2026

The following P1 implementation work has been started directly on `main` (no pull request):

- **PLAT-T003:** Added a local Dockerfile, Compose stack for Laravel API + MySQL 8 + database queue worker, queue/failure tables, local secrets template and setup instructions. Compose validation and runtime startup are not yet evidenced; do not mark complete.
- **PLAT-T004:** Added React 19 + Vite + TypeScript client foundation, responsive landing/status screen and typed GET API client targeting the liveness endpoint. Production build/health connectivity still require CI/browser evidence.
- **PLAT-T005:** Added Flutter package, Material 3 foundation screen, API liveness check and widget test. CI scaffolds the Android project and builds a debug APK. Emulator/device runtime verification remains open.
- **PLAT-T009:** Added API response/error conventions, validation/HTTP exception envelopes and feature tests for validation and not-found responses. CI evidence remains pending.
- **PLAT-T010:** Added workspace feature-entitlement persistence, known-feature registry, fail-closed entitlement service, middleware alias, status endpoint and service tests. This is a manual/mock entitlement foundation only. Plan names, prices, quotas and subscription mapping remain blocked on product-owner commercial decisions; no billing integration is implied.
- **PLAT-T011:** Added a separate React/Flutter CI workflow. End-to-end workflow results and PHP static-analysis gate are still pending.
- **PLAT-T014:** Added initial web typed API access and Flutter API health connectivity. Full bearer-session lifecycle, refresh/revocation handling and shared generated contract models remain open.

**Evidence boundary:** Code has been committed, but no successful workflow run or local runtime/device test has yet been verified for this P1 batch. Therefore these tasks remain IN PROGRESS and G3 P1 is NOT complete. Do not promote any of these tasks to DONE until their stated acceptance checks pass.

**Unresolved P0 blockers remain:** complete RBAC, verification/reset, private tenant-scoped object storage, durable retry/outbox/failed-job operations, full business/branch tenant authorization, privacy/key-management and independent security review. No production customer data or public production deployment.


## 7. G3 P1 execution update — 7 December 2026

P1 implementation is substantially advanced, but the phase is **not yet accepted as complete**.

### Implemented and evidenced
- **PLAT-T009 DONE:** API v1 response/error contract, safe validation/HTTP error envelope and contract tests. API workflow run 109 passed PHP syntax, Pint and 17 PHPUnit tests / 97 assertions.
- **PLAT-T010 DONE:** Workspace-scoped, fail-closed feature entitlement records/service and server middleware; active, disabled, expired, unknown and locked-feature behavior tested in API workflow run 109. This is manual/mock entitlement state, not billing or an approved subscription catalogue.
- **PLAT-T004 web build:** React/Vite strict TypeScript production build passes in client workflow run 18.
- **PLAT-T011 static analysis:** Targeted PHPStan level-0 analysis for entitlement service/middleware passed in API workflow run 109. PHP syntax, Pint, PHPUnit and MySQL fresh/rollback/forward migration gates also passed.

### Implemented; runtime/CI acceptance still open
- **PLAT-T003:** Docker Compose API/MySQL/database-worker stack, image build and readiness smoke checks. Earlier Compose run exposed a missing Laravel `public/index.php`; the public entrypoint and rewrite file are now committed. API workflow run 112 was the latest recorded API validation; recheck current run evidence before closing the task.
- **PLAT-T005:** Flutter secure-storage API client, static analysis and widget tests pass. Android debug APK builds. The hosted emulator action repeatedly failed to boot, so the client workflow was changed to run Google's Android Emulator container through Docker with host KVM and ADB port forwarding. The Docker smoke test is **pending CI evidence**.
- **PLAT-T014:** Web and Android clients provide register/login/logout, current-user/workspace/business/feature access, session listing and per-session revocation. Web token is memory-only; Android token uses secure storage. Web build passes; Android build/device evidence remains open.

### Remaining exit evidence
1. Verify API workflow: container build, Compose startup, readiness endpoint and CORS preflight.
2. Verify Docker Android emulator: host `/dev/kvm`, container boot completion, ADB connection, Android integration smoke test, and container cleanup.
3. Recheck main-branch CI and remaining acceptance criteria; update PLAT-T003/004/005/011/014 to DONE only when the corresponding checks are green.

No production deployment or customer data is authorized by this P1 work. P0 blockers remain separate: complete RBAC, verification/reset, private tenant-scoped object storage, production-grade queue retry/outbox/monitoring, full business/branch policies, privacy/key-management, disaster recovery/load evidence and independent specialist security review.


## 8. G3 P1 evidence update — 8 December 2026

- **PLAT-T003 DONE:** API workflow run #112 (`47887355561`) passed Compose configuration validation, PHP static analysis/syntax/formatting/tests, MySQL migration smoke test, API image build, Compose API+MySQL+worker startup, readiness/CORS checks and cleanup.
- **PLAT-T004 DONE:** Web job in client workflow run #20 (`47985307789`) passed dependency installation and strict TypeScript/Vite production build. API liveness/readiness/CORS evidence is in API run #112.
- **PLAT-T005 IN PROGRESS:** Client run #20 passed Flutter static analysis, widget tests and Android debug APK build. Docker/KVM availability passed. Emulator was not launched: the ADB key step failed with `adb: command not found`; subsequent emulator steps were skipped. Fixed workflow by installing Android SDK platform-tools via `android-actions/setup-android@v3` before key generation. Commit `09d26cc0d6627348d98f813030bdf63e1df2fd25`; rerun must prove emulator boot, ADB connection and integration test.
- **PLAT-T011 IN PROGRESS:** PHPStan, PHP syntax, Pint, PHPUnit, MySQL migration, Docker/Compose, web build, Flutter analyze/widget/APK checks are green. Keep open until corrected complete client workflow is green.
- **PLAT-T014 IN PROGRESS:** Both client API adapters expose the documented initial registration/login/logout, current-user/workspace/business/feature and session operations. Compilation/static checks pass; authenticated API end-to-end behavior, session expiry/revocation and workspace/business flows still need executable integration coverage on web and Android. Web bearer token remains memory-only; Android uses secure storage; no refresh token is implemented.

No production readiness or G3 completion is implied by these task updates. Continue with the corrected Android workflow and add end-to-end client/API checks before accepting PLAT-T014.


## 9. G3 P1 implementation and verification update — 8 December 2026

### Completed implementation work (verification still in progress)
- **PLAT-T003 DONE:** Docker Compose API + MySQL 8 + queue worker, readiness and CORS smoke evidence remains API run #112 (`47887355561`).
- **PLAT-T004 DONE:** React/Vite strict TypeScript production build passed client run #20 (`47985307789`); API health/readiness/CORS passed API run #112.
- **PLAT-T005:** Android foundation now has a testable API client with injectable session storage, secure token persistence, timeout/network/invalid-response error mapping and unauthorized-session cleanup. Added HTTP contract tests. Corrected Android CI installs SDK platform-tools before ADB. Client run #29 (`47988538196`) is running Flutter analysis, tests, APK build and Docker emulator smoke; do not accept until all Android steps pass.
- **PLAT-T009 DONE:** API response/error envelope and validation/not-found tests passed API run #109.
- **PLAT-T010 DONE:** Fail-closed feature entitlement service and middleware tests passed API run #109; this remains a manual entitlement provider, not billing.
- **PLAT-T011:** Web contract tests and strict TypeScript/Vite build passed in client run #29. API PHPStan was expanded to all `app` and `routes`; run #113 exposed an untyped Laravel console command closure context. Added the `Illuminate\\Console\\Command` annotation; API run #114 is validating the corrected full-app static analysis plus syntax, formatting, PHPUnit, MySQL and Compose checks. Android run #29 remains pending.
- **PLAT-T014:** Added Vitest tests for web registration/login, bearer auth, workspace/business/feature requests, session list/revoke/logout and 401 cleanup. Added Flutter HTTP-client tests for the equivalent flows using an injectable secure-session store. Existing Laravel feature tests exercise real API registration/login, expired/logout/revoked sessions, workspace creation and cross-tenant business denial. Web tests/build passed run #29; Android client tests and API run #114 are pending. Web tokens remain memory-only; Android tokens are stored in secure storage. No refresh-token endpoint exists and none is claimed.

### Current CI evidence
- Client run #29: `47988538196`; web job passed (Vitest client contract tests + strict TypeScript/Vite production build). Android job is still running at the Flutter setup stage when this update was written.
- API run #113: `47988467452`; expanded PHPStan failed on `routes/console.php` because Laravel's command closure `$this` lacked a declared type. Fixed with an explicit `Illuminate\\Console\\Command` PHPDoc annotation.
- API run #114: `47988623771`; queued/in progress for the corrected PHPStan scope and complete API quality/runtime suite.
- Earlier API run #112: `47887355561`; Compose startup, API/MySQL/worker readiness, CORS, migrations and cleanup passed.

**Acceptance boundary:** PLAT-T005, PLAT-T011 and PLAT-T014 remain IN PROGRESS until client run #29 Android emulator smoke and API run #114 both pass. G3 P1 is NOT yet complete. Owner's later manual app/device walkthrough remains a separate validation and must not be represented as completed by CI.


## 10. G3 P1 verification update — 8 December 2026 (latest)

- **API CI run #116 — PASS:** `47988864967`. Full PHPStan analysis of all API `app` and `routes`, PHP syntax, Pint, PHPUnit feature suite, MySQL fresh/rollback/forward migrations, API Docker image build, Compose API + MySQL + worker startup, readiness/CORS checks and cleanup all succeeded.
- **Client run #29 — PARTIAL:** `47988538196`. Web API contract tests and strict TypeScript/Vite build passed. Android Flutter static analysis, all Flutter tests (including new API-client tests), and debug APK build passed. Docker/KVM check passed. Android emulator setup did not start: `android-actions/setup-android@v3` failed with HTTP 404 while trying to obtain command-line tools; emulator/ADB/integration steps were skipped.
- **Correction:** commit `7dd7497e5a9218f7eea937b14221e8ec2c62859d` removes the failing SDK setup action and explicitly adds the runner's preinstalled Android SDK `platform-tools` directory to PATH, then verifies `adb version`. Client run #30 (`47989336293`) is validating this change and the emulator smoke test.
- **PLAT-T014:** client contract tests and real Laravel feature tests are now green; this establishes request/response contract behavior and backend route behavior separately. Do not describe this as a full live-device-to-running-API end-to-end test. Owner's manual app testing remains separate.
- **Current acceptance:** PLAT-T003, T004, T009, T010 are DONE. PLAT-T005, T011, T014 remain IN PROGRESS until client run #30 completes successfully, including emulator boot/ADB/integration smoke. G3 P1 remains open until then.


## 11. PLAT-T011–014 implementation update — 8 December 2026

### PLAT-T012 — private workspace file storage
- Added `workspace_files` migration with workspace/business/uploader ownership, original filename, detected MIME, size, SHA-256 and generated storage path.
- Added a non-public Laravel `private` disk and authenticated workspace-scoped multipart upload/download routes. Uploads are capped at 20 MiB and restricted to PDF/JPEG/PNG/WebP/CSV/XLSX. Storage paths are UUID-generated; download queries scope both workspace and file ID; missing and cross-tenant files return the same 404.
- Added upload/download audit events and tests for private storage, authorized download, cross-workspace denial, unsupported type and cross-workspace business reference.
- **Evidence boundary:** file feature tests passed in API run #123; full API run #124 is pending. Production S3/KMS, malware scanning/quarantine and retention configuration are not supplied by the local private-disk adapter and remain release gates.

### PLAT-T013 — queue reliability
- Database queue remains after-commit; Compose worker uses 3 attempts, 10-second default backoff, 90-second timeout, 120-second reservation window, 256 MiB memory ceiling and one-hour worker recycling.
- Laravel `failed_jobs` persistence is exercised by an intentionally failing queue test. Added `profitlens:queue-health`, which emits aggregate pending count, oldest pending age and failed count without exposing serialized payloads; non-zero exit signals threshold breach or any failed job.
- Added operator runbook for inspection/retry/restart and safe job-authoring rules.
- **Evidence boundary:** API run #123 passed PHPStan/syntax/Pint and executed the failure/health path, but failed one assertion because JSON escaping differed from the expected class string; fixed in `e796d27`. API run #124 then revealed the queue-health command source file had not been included in the committed tree. Added the command class in commit `253745e498a7309a9365d933dffa94a0cc560a12`; API run #125 passed the queue failure/health tests, PHPStan, syntax, Pint and MySQL migration smoke; API image build/Compose readiness are still running. Outbox/inbox, provider idempotency, external alert delivery and production worker supervision remain follow-ups.

### PLAT-T014 — web/mobile API clients and authentication
- Both clients cover register/login, bearer authorization, current user, workspace selection/list/create, business and feature context, session list/revocation/logout, error mapping and 401 cleanup.
- Web tokens remain memory-only. Android stores bearer token and server-issued expiry in secure storage. Both clients fail closed on missing/invalid/expired expiry and clear local session when expired or when the API returns 401. There is no refresh-token endpoint; the user signs in again after expiry.
- **Evidence:** client run #39 (`48046344182`) web contract tests + strict TypeScript/Vite build passed; Flutter static analysis and tests passed. APK build/emulator smoke remain part of PLAT-T005/T011 and were still running at this update. This is contract-level client/backend coverage, not a claim of a live Android-to-production API test.

### PLAT-T011 — CI and emulator correction
- API run #116 (`47988864967`) remains the last fully green API pipeline baseline.
- Client run #30 (`47989336293`) exposed an ADB serial mismatch: the workflow connected to `127.0.0.1:5555` but polled `localhost:5555`. Emulator logs showed Android `sys.boot_completed=1`; the host script queried a different ADB serial and timed out. Commit `56d08b9c6b3de804e96a81dda6ce22b3f3419f7e` makes the connect and poll serial consistent.
- Client run #39 (`48046344182`) has passed web tests/build, Flutter analyze/tests/APK build, Docker/KVM and ADB setup; emulator container start/boot/integration smoke are still running. API run #125 has passed PHPStan, syntax, Pint, 21 PHPUnit tests and MySQL migration smoke; API image build/Compose readiness are still running. API run #123 (`48046498508`) failed the queue-test string assertion; commit `e796d27b97537707cb28976b3d0909d1627aadb2` fixed it. API run #124 (`48046729937`) then found the queue-health command class missing from the committed tree; commit `253745e498a7309a9365d933dffa94a0cc560a12` adds it, and API run #125 (`48046980159`) is pending.
- Do not mark PLAT-T011 or G3 complete until both current CI workflows are green. Owner's manual app walkthrough remains separate.


## 12. PLAT-T011–013 closure evidence — 8 December 2026

- **PLAT-T011 DONE:** API workflow run [#125](https://github.com/mgpwagle/ProfitLens/actions/runs/48046980159) completed successfully: full PHPStan app/routes, PHP syntax, Pint, PHPUnit (21 tests), MySQL migration smoke, API Docker image build, Compose API readiness/CORS and cleanup. Client workflow run [#39](https://github.com/mgpwagle/ProfitLens/actions/runs/48046344182) completed successfully: web contract tests/build; Flutter analysis/tests; Android debug APK; Docker/KVM and ADB setup; Docker Android emulator boot, app install/launch and integration smoke.
- **PLAT-T012 DONE (task scope):** private local-disk file adapter, tenant-scoped metadata and upload/download authorization, validation, audit and cross-tenant denial tests are implemented and covered by API run #125. Production S3/KMS deployment, malware scanning/quarantine and retention/deletion lifecycle remain separate production security gates.
- **PLAT-T013 DONE (task scope):** database queue worker retry/backoff/timeout/recycling, failed-job persistence, aggregate-only queue-health command and operator runbook are implemented and covered by API run #125. Transactional outbox/inbox, provider idempotency, external alert delivery and production worker supervision remain broader reliability enhancements.
- **PLAT-T014:** remains DONE at web/mobile client-contract level; no refresh-token endpoint is provided.
- **Boundary:** these task closures do not mean all G3 exit criteria or production readiness are complete. Owner's manual app/device walkthrough is still outstanding and separate from automated emulator CI. Continue with the remaining G3 gates (RBAC, verification/recovery, business/branch authorization, production storage security, backup/restore/DR, load/soak, privacy/key management and independent specialist review).


## 12. G3 P2 — platform hardening and operational readiness (started 8 December 2026)

**Status:** STARTED. This is the next G3 delivery slice; it does not close P1's deferred owner-local smoke test and does not authorize production use.

P2 work order:
1. **AUTH-01 — Account verification and recovery (IN PROGRESS):** add short-lived, single-use, hashed email-verification and password-reset challenges; attempt limits and throttling; generic responses that prevent account enumeration; revoke existing sessions after password reset; audit successful security events; provider-neutral mail delivery with local test fakes. Do not log raw challenge values or credentials. Live email-provider selection and deliverability testing remain separate.
2. **AUTH-02 — Session lifecycle hardening (BACKLOG):** explicit session rotation/revocation policy, concurrent refresh/replay protection if refresh is introduced, and web/mobile expiry behavior. Do not add a refresh-token endpoint without an approved rotation design.
3. **TENANT-02 — Authorization coverage expansion (BACKLOG):** extend deny-by-default workspace/business/branch checks to every newly introduced resource, job, cache, export and analytics path; add route-coverage and cross-scope negative tests.
4. **OPS-01 — Restore and recovery evidence (BACKLOG):** documented encrypted backup/restore procedure, tested restore into an isolated environment, and recorded RPO/RTO assumptions. No production backup provider is assumed.
5. **OPS-02 — Observability and operational alerts (BACKLOG):** redacted structured logs, correlation IDs, actionable queue/file/health alert signals and runbook coverage.
6. **SEC-01 — Production security configuration review (BACKLOG):** key rotation, deployment headers/CORS/CSRF, rate limits, storage/KMS/ClamAV deployment controls and independent human review.

**P2 execution rule:** work one task at a time: inspect current code and contracts, implement the smallest complete vertical slice, add negative/failure tests, run CI, fix failures, and record exact evidence. A task is not DONE from documentation or code presence alone.

**First implementation target:** AUTH-01. Existing registration/login and session revocation remain unchanged until the verification/recovery design and tests are implemented. Registration must not be switched to email-verification-required until the mail delivery path and client UX are both testable.

### AUTH-01 implementation progress — 8 December 2026

Implementation has been pushed directly to main:
- Added account-security challenge storage with per-user/purpose indexing, expiry, consumed timestamp, attempt counter and unique SHA-256 token hash.
- Added email-verification notification and verification endpoints, plus password-reset request and completion endpoints.
- One-time links are generated with cryptographically secure random tokens; only hashes are stored in the challenge table.
- Password reset updates the password hash and revokes every active session for that user in the same transaction.
- Reset-request responses are generic for known and unknown addresses; request and completion endpoints are rate-limited.
- Security events are audited without including token/email values.
- Security emails are queued and encrypted at the Laravel queue payload layer.
- Added a local Mailpit SMTP inbox to Docker Compose for later owner testing at http://localhost:8025; API and worker are configured to use it.
- Added feature tests for successful reset, session revocation, single-use behavior, hashed token storage, unknown-account response and email verification.

**Evidence state:** source and test files are committed; GitHub API workflow is queued/running and has not yet produced a pass result. AUTH-01 remains IN PROGRESS until CI passes and remaining review findings are fixed. Owner-local Mailpit/browser verification is also pending and will be done when the owner's system is available.
