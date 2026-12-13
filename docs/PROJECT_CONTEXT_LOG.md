
- Latest API CI #349 passed with CSV and XLSX deterministic extraction tests, MySQL transactional tests, Docker Compose readiness and encrypted backup/restore. CSV/XLSX parsers do not auto-post; results remain in human review.

- Native XLSX extraction is now being implemented with bounded ZIP/XML parsing and no formula execution; CSV and XLSX can be parsed without an external provider. Legacy XLS and PDF/image still need provider support.

- Deterministic CSV invoice extraction is implemented; it maps header aliases and line items with row provenance, remains unverified and cannot auto-post. XLS/XLSX native parsing and OCR for image/PDF still require additional parser/provider work.

- Latest ingestion validation evidence: API CI #344 passed PHPStan, all feature tests, MySQL transactional integration, Docker Compose readiness and encrypted backup/restore. Web/Android CI #151 passed web production build and Android analysis/tests/APK/emulator smoke. Phase 2 remains in progress; OCR provider and parsing are not active by default.

- Original source preview added to web document review for PDF/JPEG/PNG/WebP via a tenant-scoped inline endpoint. Mobile preview and spreadsheet parsing remain pending.

- Ingestion now includes document activity-history API, web/Android extraction actions and confidence/source-reference evidence display. Provider remains disabled by default; no source document is sent externally until endpoint/token are configured by an approved operator.

- Provider-neutral OCR adapter added in the current G3 ingestion work; disabled by default. Do not enable until the owner approves the provider's data-processing terms and configures endpoint/token. OCR output remains unverified and cannot auto-post.

- Document ingestion progress (2026-12-10): tenant-scoped upload/intake/review/reject/approve backend, web manual review panel and Android manual review flow are committed on `main`. CI evidence: API #336 success; web #146 success; Android #148 success. OCR provider, document parsers, source preview/confidence, event-history UI and ledger integration remain incomplete.
\n- G3 INGEST: secure workspace file storage exists. Commit `930c6ef06b7a1bb87602fc8e3e94289b43fcce58` adds business document intake/review/reject/approve endpoints and idempotent reviewed source-record snapshots. OCR is not configured; source-format detection is extension-based; spreadsheet/PDF/image parsing and ledger posting remain unfinished.\n# ProfitLens — Project Context & Change Log

### 2026-12-13 — Owner-approved provider-neutral AI and payment requirements
- Added `docs/architecture/PROVIDER_ABSTRACTION_CONTRACT_v1.md`: universal AI Gateway and Payment Gateway contracts, database-managed provider/model/gateway configuration, encrypted secret references, capability-aware routing/fallback, provider-independent subscription/entitlement records, safety, admin controls, tests and production activation gates.
- Updated BRD v1.1, implementation plan v1.1, architecture README, master documentation index and task backlog (ARCH-T088–ARCH-T095) to make the contract canonical and track delivery.
- Owner decision: no fixed AI vendor or payment gateway; support multiple interchangeable providers/models/gateways and change active configuration without editing feature modules. Synthetic/sample-data testing precedes owner acceptance testing.
- **Status boundary:** requirements/design documentation only. No wrapper, adapter, admin UI, credentials, live AI provider or payment integration is claimed implemented by this documentation update.


**Purpose:** Persistent, fast-scan operating memory for future work in this repository. Read this file first at the start of each ProfitLens session, then inspect only the files relevant to the next task. This file supplements — it does not replace — the BRD, architecture contracts, task backlog or source code.

- Repository: `mgpwagle/ProfitLens`
- Default branch: `main`
- Context baseline reviewed: **8 December 2026**
- Initial inventory HEAD: `bb291df116d54132846ce2ba5235252ffa48e40e`
- Latest verified repository HEAD before this log update: `198f49fa78b446ef8bdde6cc3b58e84e0e966bb1`
- Working rule: **commit directly to main; do not create pull requests** (solo owner).
- Accuracy rule: this is a navigation/state index, not proof that a task or test passed. Verify current HEAD, files and CI before acting.

---

## 1. 60-second project brief

ProfitLens is an AI-assisted business intelligence SaaS for independent small businesses. It converts existing purchase invoices, sales bills, expenses, stock files, payment records and operational data into trusted records, explainable analysis and advisory actions. It is not a replacement for POS, ERP or accounting software.

**Core workflow:** Capture/upload → extract → validate → human review → post approved records → calculate → analyse → recommend → owner decides.

**Ten feature modules**
1. F1 AI Profit Leakage Detector
2. F2 Supplier Price Intelligence
3. F3 Customer Retention Analysis
4. F4 Cash-Flow Analysis
5. F5 Employee Productivity Analysis
6. F6 Product Profitability Analysis
7. F7 Expense Leak Detector
8. F8 Customer Complaint Analysis
9. F9 Smart Purchasing Assistant
10. F10 AI Business Decision Assistant

**Technology baseline**
- Web: React + Vite + TypeScript (`apps/web`)
- Android: Flutter (`apps/mobile`)
- API: PHP 8.3+ / Laravel 12 (`services/api`)
- Database: MySQL 8
- Architecture: modular monolith; Laravel is authoritative for business rules and financial/inventory state
- Local stack: Docker Compose; Laravel database queue foundation
- No production hosting/provider or 100k-user capacity proof is established.

## 2. Decision and safety invariants — do not violate

- AI/OCR output is untrusted input. Deterministic backend validation and human review precede posting.
- Purchase invoice ≠ goods receipt; only accepted/posted received quantity increases inventory.
- Itemised sales bills alone do not decrement inventory; confirmed posted fulfilment is the MVP stock-out trigger.
- Aggregate Z reports reconcile totals only; they do not create item quantities or stock movements.
- If itemised bills and Z reports both exist, itemised bills post sales; Z reports reconcile only.
- Inventory is an immutable movement ledger; corrections use linked reversal/replacement events.
- Negative stock is prohibited in MVP.
- Payment, allocation, refund, credit and bank matching require transactional integrity, idempotency and locking.
- Costing/WAC, tax, landed cost, opening stock and some accounting policies remain proposals requiring owner/accountant approval.
- Distinguish recorded, calculated, estimated and forecast values. Disclose coverage, assumptions, freshness and confidence.
- Recommendations are advisory; never autonomously purchase, pay, change prices or take staff actions.
- Tenant isolation must cover API, database queries, queues, cache, files, exports and analytics.
- Never commit credentials, secrets, real customer records or uploaded documents.
- Do not use production customer data or expose a production API before security/privacy/operational gates close.

## 3. Canonical document map — authority order

| Need | Canonical source | How to use |
|---|---|---|
| Product scope and feature acceptance | `docs/BRD_v1.1.md` | Product truth; check before changing user-facing behaviour |
| Stable task IDs and task status | `docs/TASK_BACKLOG_v1.0.md` | Update task status only with acceptance evidence |
| Delivery sequence | `docs/IMPLEMENTATION_PLAN_v1.1.md` | P0–P10 sequencing; phase number is not priority |
| Overall milestones | `docs/PROJECT_PLAN_v1.0.md` | Project-level scope and gates |
| Documentation navigation | `docs/MASTER_DOCUMENTATION_INDEX.md` | Add new canonical docs here |
| G1 prototype state | `docs/G1_EXECUTION_STATUS.md` | G1 is not fully passed; remaining UX checks carried forward |
| G2 approval and residual risks | `docs/G2_EXECUTION_STATUS.md` | G2 owner-approved 7 Dec 2026; not specialist/production sign-off |
| G3 implementation and exit criteria | `docs/G3_EXECUTION_PLAN_v1.0.md` | Current platform milestone |
| Architecture catalogue | `docs/architecture/README.md` | Map of architecture artefacts |
| API response/error contract | `docs/api/API_CONVENTIONS_v1.md` | Keep API/client errors consistent |
| OpenAPI contract | `docs/architecture/openapi-v1.yaml` | Contract design; implementation must be checked against it |
| RBAC design | `docs/architecture/G2_RBAC_PERMISSION_MATRIX_v1.yaml` | Proposed deny-by-default policy; not deployed middleware |
| Ledger rules | `docs/architecture/G2_LEDGER_INVARIANTS_v1.md` | Required transaction and stock invariants |
| Data model/schema design | `docs/architecture/G2_MYSQL_CANONICAL_SCHEMA_DRAFT_v2.sql`, schema contract/extension SQL | Design artefacts, not deployable Laravel migrations |
| Privacy inventory | `docs/architecture/G2_PRIVACY_DATA_INVENTORY_v1.md` | Data classes, retention and vendor controls |
| Queue semantics | `docs/architecture/G2_OUTBOX_INBOX_CONTRACT_v1.md` | Required durable retry/replay semantics |
| Account/business/feature requirements | `docs/requirements/ACCOUNT_BUSINESS_FEATURE_PROMPT_REQUIREMENTS_v1.md` | Account, workspace, business settings and feature access |
| UX prototype | `docs/mockui/index.html`, `docs/mockui/README.md` | Prototype only; not production implementation |

**Precedence:** BRD defines product behaviour; architecture contracts define intended technical behaviour; backlog defines work/status; source and passing tests prove implementation. If these disagree, stop and reconcile — do not silently guess. Historical status paragraphs can be stale; use the latest dated update plus live backlog rows and current CI.

## 4. Repository map (reviewed tree)

- `.github/workflows/`: `g2-validation.yml`, `g3-api-ci.yml`, `g3-client-ci.yml`
- `apps/web/`: React/Vite app, API client, CSS, TypeScript/Vite config and env example.
- `apps/mobile/`: Flutter app, API client, secure-session implementation, widget and integration smoke tests.
- `services/api/`: Laravel API, auth/workspace controllers and middleware, services, config, migrations, PHPUnit tests, Dockerfile.
- `infra/docker/`: Docker Compose stack and local environment example.
- `database/schema`, `database/seeds`: reserved schema/seed locations (currently placeholders).
- `docs/`: BRD, plans, backlog, execution status, API docs, architecture, decisions, requirements, reviews and mock UI.
- `tests/g2/`: MySQL/schema smoke test and OpenAPI/RBAC contract validator.
- `tests/contract`, `tests/integration`, `tests/e2e`: reserved test suites (currently placeholders).
- `scripts/`: reserved scripts location (currently placeholder).

The complete recursive tree was inventoried on the baseline commit. Core product, planning, execution, architecture and current runtime files were read for the initial context pass. On 8 Dec, the five SQL design files were additionally inspected for table inventory and execution dependencies, the G2 validation workflow/fixtures were read, and the architecture README was reconciled. Historical review reports are not blanket-approved; inspect the relevant full report before changing its domain. Do not infer that every historical review finding has been revalidated.

## 5. Milestone snapshot at baseline

| Gate | State | Boundary |
|---|---|---|
| G0 | Owner-approved | Requirements direction |
| G1 | **INCOMPLETE** | Account/workspace screen direction approved; full prototype/browser/device/accessibility/owner walkthrough exit not passed |
| G2 | **OWNER-APPROVED** (7 Dec 2026) | Design approval only; specialist, legal, security, accounting and operational gaps remain |
| G3 P0 | Implemented; CI evidence recorded | Identity, sessions, workspace membership, tenant boundary foundation and audit |
| G3 P1 | **IN PROGRESS — NOT COMPLETE** | API CI run #112 passed; web build, Flutter analysis/widget tests and APK build passed in client run #18, but its emulator boot smoke test failed. Android job is now pinned to Ubuntu 24.04; rerun evidence pending. Docker runtime and remaining P1 acceptance still require verification |
| G4+ | Not started | Ingestion, trusted ledgers and feature implementation follow platform gates |

**P0 evidence recorded in G3 plan:** GitHub Actions run #76, 12 PHPUnit tests / 78 assertions, PHP syntax/Pint and MySQL 8 fresh/rollback/forward migration checks. Recorded commit: `909fb6634aefa7788a4770a999790f9c3d4756d7`. Recheck live workflow before relying on it.

**Latest backlog rows read at baseline**
- DONE: PLAT-T001, T002, T006, T007, T008, T009, T010.
- IN PROGRESS: PLAT-T003, T004, T005, T011, T014.
- BACKLOG: PLAT-T012 private object storage; PLAT-T013 production-grade queue/retry/failure monitoring.
- ARCH-T048 full role-based permission implementation/design closure remains BACKLOG.
- Additional open gates: verification/OTP/password reset, full business/branch authorization, session refresh, outbox/inbox, upload quarantine/malware scanning, backup/restore, load/soak/DR, privacy/vendor/legal approvals, key management and independent human specialist reviews.

**CI caution:** API run #112 passed. Client run #18 failed only at Android emulator boot (`emulator-5554` never appeared); web build, Flutter analysis, widget tests and debug APK build passed. The failure occurred on the Ubuntu 26.04 hosted image. Android CI was changed to Ubuntu 24.04; the resulting workflow must pass before emulator validation is accepted. The API run's Docker/CORS checks passed as part of run #112. Always re-fetch current workflows/runs; do not treat narrative status as live CI proof.

## 6. Current implementation notes

### API
- Laravel 12 app; liveness and DB readiness routes.
- Registration/login, opaque bearer session token, token SHA-256 hash in DB, expiry/revocation, session listing, current user and workspace listing.
- Email ciphertext uses Laravel Crypt; email lookup uses separate HMAC key `EMAIL_LOOKUP_KEY`; password uses Laravel Hash.
- Workspace context is selected by `X-Workspace-ID`; membership is checked by `ResolveWorkspace`.
- Audit event foundation records identity/session/workspace events and redacts sensitive metadata.
- API error envelope handles validation/auth/authorization/not-found/HTTP/500.
- Feature entitlement table/service and middleware alias are present. Entitlement is manual/mock; no subscription catalogue or billing provider.
- Current routes are still a small foundation set; OpenAPI has far more designed operations than implemented routes.
- Review `services/api/routes/api.php`, `bootstrap/app.php`, migrations and feature tests before extending middleware.

### Docker / operations
- Compose services: API, MySQL 8 and Laravel database queue worker; named MySQL volume.
- API startup runs migrations then Laravel dev server; API health check runs migration status.
- Worker uses queue:work with retries/timeout flags; this is not production-grade retry/outbox/failure operations.
- Setup requires both `infra/docker/.env` and `services/api/.env`; local secrets must remain untracked.
- Docker runtime/Compose readiness/CORS must be checked against latest CI; do not claim a local runtime test unless run.

### Web
- React/Vite status foundation and typed API client.
- API base URL configurable with `VITE_API_BASE_URL`.
- Bearer token is intentionally memory-only; page refresh requires login again until a secure persistent session/BFF design is implemented.
- Current UI is a platform foundation/status screen, not the complete product dashboard.

### Android
- Flutter Material 3 foundation, API health check and API client.
- Secure storage is used by the API client for token storage.
- Android project scaffolding is generated in CI; emulator/device workflow is required for runtime proof.
- Login/business workflows must be validated end-to-end, not assumed from client method presence.

## 7. How to work from now on

At the beginning of every ProfitLens task:
1. Read this file first.
2. Fetch current `main` HEAD and check whether this file's baseline is stale.
3. Read the relevant canonical BRD/architecture/backlog sections and the actual source files. Do not rely on summaries when a code change is involved.
4. Check latest relevant CI workflow runs before deciding what is already verified.
5. Make the smallest complete change directly on `main`; no PR.
6. Run the proportionate checks; fix failures before moving on.
7. Update this log **in the same work batch** as every meaningful code/config/test/architecture/task-status change.
8. Update the master task backlog and canonical documentation when the change alters task state or requirements.
9. Commit log updates with the implementation. Keep the newest entry at the top of the Change Log.
10. Mark DONE only when acceptance criteria and evidence pass. Clearly separate source-level, CI, local runtime, emulator/device and human approval evidence.

**Log entry format**
`Date | Commit | Scope | Files changed | Task IDs | Checks/evidence | Result | Remaining risks/next action`

For a multi-commit change batch, list all commit SHAs. If a check fails, log the failure and the fix; do not erase the failed attempt from history.

### 2026-12-08 — Reconcile G3 client CI and fix missing ADB tool
- **Commit:** `09d26cc0d6627348d98f813030bdf63e1df2fd25` (install Android SDK platform-tools before Docker emulator setup).
- **Finding:** client workflow run #20 (`47985307789`) completed with web job success; Flutter analyze, widget tests and Android debug APK build succeeded; Docker/KVM check succeeded. The Android job then failed at ADB key generation with `adb: command not found`, so Docker emulator start/boot/integration test did not execute. Added `android-actions/setup-android@v3` before ADB key generation and removed the empty-stdin keygen heredoc. Corrected workflow rerun is pending.
- **Verified API/Compose:** API run #112 (`47887355561`) passed PHPStan, PHP syntax, Pint, PHPUnit, MySQL migration smoke test, Compose validation, API image build, API+MySQL+worker startup, readiness/CORS checks and cleanup. PLAT-T003 accepted DONE; PLAT-T004 accepted DONE based on web build plus API health/CORS evidence.
- **Task status:** PLAT-T005 and PLAT-T011 remain IN PROGRESS pending green corrected client workflow and Docker Android emulator integration smoke test. PLAT-T014 remains IN PROGRESS pending authenticated end-to-end tests for web and Android; source-level client methods and builds are not runtime proof.
- **Result:** precise ADB setup failure fixed in workflow; no false emulator-pass claim. G3 P1 remains open.
- **Next action:** inspect corrected workflow run; fix any subsequent Docker image, boot, ADB or Flutter integration failure, then implement/run authenticated client/API integration tests.

## 8. Change log

### 2026-12-08 — Switch Android smoke test to Dockerized emulator
- **Commits:** `a7e3b4614ed8798316c799b289dcfb35bef7a238` (Docker emulator workflow); `4972b37de2b552b6fdd926d42265be6c2ef2daf6` (workflow commit metadata/no functional delta); `198f49fa78b446ef8bdde6cc3b58e84e0e966bb1` (G3 execution plan update); context-log update follows.
- **Scope:** replace the unreliable GitHub-hosted emulator action with Google's Android Emulator Docker image. CI verifies Docker and host KVM, creates a shared ADB key, starts the emulator container with `/dev/kvm` and tmpfs data, waits for Android boot completion, connects over ADB, runs the Flutter integration smoke test against `localhost:5555`, and always removes the container (printing logs on failure).
- **Image/runtime boundary:** pinned documented no-metrics image `us-docker.pkg.dev/android-emulator-268719/images/30-google-x64-no-metrics:30.1.2` (Android API 30). The upstream published registry currently documents API 28–30 images; this is a launch/runtime smoke test, not latest-Android API compatibility coverage. Dockerized emulator requires Linux host KVM.
- **Task IDs:** PLAT-T005 / PLAT-T011 CI remediation. No task marked DONE.
- **Checks/evidence:** client workflow run #20 (`47985307789`) was triggered by commit `a7e3b4614ed8798316c799b289dcfb35bef7a238`; web production build passed. At the latest check, Android job was still installing Flutter, so Docker/KVM availability, container boot, ADB and integration-test outcomes remain pending. [Run #20](https://github.com/mgpwagle/ProfitLens/actions/runs/47985307789). Previous emulator smoke failure is retained in the entry above.
- **Result:** Android runtime test now uses the requested Docker emulator path; G3 P1 remains IN PROGRESS until CI and all other P1 acceptance criteria pass.
- **Next action:** inspect the new client workflow run. If Docker/KVM or container boot fails, diagnose the exact step/log and revise the approach; do not waive emulator validation.

### 2026-12-08 — Repository issue audit and CI/documentation fixes
- **Commits:** `ddb634a173ece611e3d535a19f898d051189e609` (Android runner fix); `fa4be5db467858722963bd3923eb728f40aa719d` (architecture documentation correction); context log update is in the commit that follows.
- **Scope:** inspected latest G3 client workflow run #18 job logs; checked current G3 API run #112; inspected all five SQL artefacts' table inventories and the G2 MySQL workflow/fixtures; reconciled architecture README and SQL execution sequence.
- **Findings fixed:** (1) Android emulator job used Ubuntu 26.04 hosted image and emulator runner never created `emulator-5554`; pinned Android job to Ubuntu 24.04. (2) Architecture README contradicted itself about G2 approval, canonical schema table count (47 vs 69), and whether the schema had been executed; corrected the authoritative status and validation boundary. (3) SQL artefact order was ambiguous; documented canonical 69-table v2 + additive v4 as current CI order, with overlapping contract/v2/v3 files explicitly historical and not to be applied after canonical.
- **Task IDs:** PLAT-T005 / PLAT-T011 CI remediation; architecture documentation maintenance. No task marked DONE.
- **Evidence:** client run #18 web job passed; Flutter analyze, widget tests and debug APK build passed; emulator boot step failed on Ubuntu 26.04. API run #112 passed. New Ubuntu 24.04 workflow run #19 (`47974919375`) and G2 SQL validation run #36 (`47974946246`) were triggered and were still in progress at the time of this log update.
- **Result:** concrete known CI/configuration and documentation defects fixed directly on `main`; G3 P1 remains IN PROGRESS until reruns and remaining acceptance checks pass.
- **Next action:** inspect new Actions runs for client + G2 validation; if emulator still fails, diagnose the new runner logs rather than waive the test.

### 2026-12-08 — Initial repository context baseline
- **Commit:** `fb6d96e96c264b1b9e1173e1b6f160c1a956408a` (context log created); documentation index linked in `1d7935e63c9de8210139050588f33ced4a2e9dbb`.
- **Scope:** recursive repository tree inventory; read canonical README/setup, BRD, master index, implementation/project plans, backlog, G1/G2/G3 status, core architecture/security/API/ledger/privacy/RBAC references, Docker config, Laravel routes/auth/middleware/migrations, React client and Flutter app.
- **Task IDs:** project-wide context tracking; no implementation task status changed.
- **Checks/evidence:** GitHub tree API returned a non-truncated recursive tree at reviewed HEAD `bb291df116d54132846ce2ba5235252ffa48e40e`; canonical docs and runtime source fetched from `main`; backlog status rows extracted. Workflow run lookup for that exact HEAD returned no push runs.
- **Result:** context index created; P1 remains open. No source code or task status changed by this context review.
- **Next action:** recheck latest HEAD and CI, then continue P1 closure or the next owner-directed task. Update this log with every future implementation/change batch.


### 2026-12-08 — Correct Android SDK package installation
- **Commit:** `572f4c6b758ace98daae3c5f675e6a04500d222a`.
- **Finding:** client workflow run #21 (`47986230451`) passed the web job and Flutter analyze/widget tests/debug APK/Docker/KVM checks, but `android-actions/setup-android@v3` failed because it attempted to install the obsolete SDK package `tools` (`sdkmanager: Failed to find package 'tools'`). Emulator launch and smoke test were skipped.
- **Fix:** explicitly configure setup-android to install `platform-tools` and pin command-line tools to 16.0. This should provide ADB without requesting the removed legacy SDK tools package.
- **Verification:** client workflow run #22 (`47987875157`) triggered from this commit; it was queued at the time of this log entry. No emulator pass is claimed.
- **Task status:** PLAT-T005 and PLAT-T011 remain IN PROGRESS pending run #22 completion and green Android CI. PLAT-T014 remains IN PROGRESS pending authenticated web and Android API end-to-end coverage.
- **Next action:** inspect run #22; fix any remaining emulator/network/API test failures and record evidence before closing tasks.


### 2026-12-08 — Add web and Android API client contract coverage; expand PHPStan
- **Commits:** `81e8913d55ff0390f20572880546ed1c5ae7c250` (web Vitest runner); `efb67587b8ff206a3ea2062c1095cf442b585c1a` (web API tests); `b794754ecda810f32be55dcb837d15359ee89ac0` (web CI test step); `22acb385f2f74f4929dcedb586ac09a665da2b0b` (fix unauthorized-session test); `fd3c662481d0be7bff6f028562d9af034a3dffeb` (injectable secure session store and Android API error handling); `703b74c4a62d7128b44ddb69f630f9facd1d41e1` (Flutter API client contract tests); `15395901c8945b2810733857979000dea32f2800` (expand PHPStan to all API app/routes); `7e6dc43c602400b3be3b01c3bb4332ab6dea985c` (annotate Laravel console command closure context); `96064b6aa97ea61852efaa119a15e0f8f7179404` (correct web session revoke test mock).
- **PLAT-T014 implementation:** Web Vitest and Flutter MockClient tests now exercise client request/response envelopes for register/login, bearer auth, current user, workspace list/create, business and feature context, session list/revocation/logout and 401 cleanup. Android secure-session storage is injectable for deterministic tests; network timeout/unavailable and malformed response errors are mapped to safe client exceptions. Existing Laravel feature tests cover real backend auth/session/workspace/tenant flows.
- **PLAT-T011:** Web CI now runs contract tests before strict TypeScript/Vite build. PHPStan scope expanded from two entitlement classes to all `services/api/app` and `routes`. First full-scope run #113 failed on Laravel's command closure `$this`; added explicit `Illuminate\\Console\\Command` PHPDoc typing. Corrected API run #114 is pending.
- **CI evidence:** Client run #29 (`47988538196`) web job passed both web API client tests and production build. Its Android job is still in progress; emulator boot and integration smoke are not yet verified. API run #113 (`47988467452`) failed at expanded PHPStan for the issue above; API run #114 (`47988623771`) is queued/in progress.
- **Important failed attempt retained:** Client run #28 web test initially failed because the mocked DELETE session URL matcher did not include the session ID; fixed in commit `96064b6`. Run #28 was not accepted as green. Earlier corrected Android setup run #22 was cancelled during APK build by a subsequent commit; no emulator pass is claimed.
- **Task state:** PLAT-T005, PLAT-T011 and PLAT-T014 remain IN PROGRESS pending client run #29 Android success and API run #114 success. PLAT-T003 and PLAT-T004 remain DONE with run #112/#20 evidence; PLAT-T009/T010 remain DONE with run #109 evidence.
- **Result:** Client test coverage is materially improved and web job is green. G3 P1 is still open; don't claim complete until both pending workflows pass. Owner's later manual app/device validation remains separate.


### 2026-12-08 — API quality gates green; replace failing Android SDK setup action
- **Commits:** `b7cc8e30a491a37bb51d83f336e4740a5fe41b9d` (initial PHPStan console annotation attempt); `c4cc473fb71a1a47d256e28cdc446a7b13927a6c` (replace console closure `$this` with STDOUT output); `7dd7497e5a9218f7eea937b14221e8ec2c62859d` (replace setup-android action with preinstalled SDK platform-tools PATH).
- **API run #116 PASS:** `47988864967`. Expanded PHPStan across all API `app` and `routes` passed, as did PHP syntax, Pint, PHPUnit, MySQL fresh/rollback/forward migrations, Docker API image build, Compose API + MySQL + worker startup, readiness/CORS and cleanup. Full API CI now green at the expanded static-analysis scope.
- **Static-analysis diagnosis:** runs #113 and #114 failed because PHPStan cannot infer Laravel's closure-bound `$this` in `routes/console.php`; run #115 showed the PHPDoc annotation did not resolve it. Replaced that console helper's output with `fwrite(STDOUT, ...)`, making the closure static and analyzable. Run #116 confirms full `app` + `routes` PHPStan passes.
- **Client run #29:** `47988538196`. Web contract tests + TypeScript/Vite build passed. Flutter analyze, widget/API-client tests, Android debug APK build and Docker/KVM checks passed. It then failed before emulator start because `android-actions/setup-android@v3` attempted to fetch command-line tools and got HTTP 404. No emulator pass is claimed.
- **Android workflow correction:** commit `7dd7497e5a9218f7eea937b14221e8ec2c62859d` adds `/usr/local/lib/android/sdk/platform-tools` (or SDK-root equivalent) to PATH and verifies the preinstalled `adb` binary, avoiding the failing command-line-tools download. Client run #30 (`47989336293`) is in progress.
- **Task state:** PLAT-T003/T004/T009/T010 remain DONE. PLAT-T005/T011/T014 remain IN PROGRESS until run #30 proves ADB availability, Docker emulator boot and Flutter integration smoke. T014 has passing web/Flutter client contract tests and real Laravel backend feature tests, but no combined live-device-to-live-API E2E claim. Owner's manual testing is still separate.


### 2026-12-08 — Implement PLAT-T012/T013 and complete client auth-expiry handling
- **Commits:** `149bcf335c5d22afc108f3ede46a3452865f17a7` (private workspace file storage, migration, API routes/tests, queue worker policy and runbooks); `56d08b9c6b3de804e96a81dda6ce22b3f3419f7e` (correct ADB serial mismatch in emulator workflow); `c2009de2894d5934c62800f79f4d0ae80d5c8d45`, `221c7572f4f67e7045889bc660d7ad4a0d1ee793`, `a61a52e8c0fd1c9f2aac13fa1befb06271a0bb56`, `124d70c527f01421d64aa911c1f31bd45a6790c0` (web/Android API client session expiry and regression tests); `3186376afee4fe63fe96c09d75c1c0be6679d2e0`, `423cbb176780288a78da843d36e13573554e1657`, `d7804f1a69bbd1e36f310726792015b74ea49076`, `8a76a4527899cdf60db59699b786455737d6c20e` (queue health command registration, tests and operations docs); `e796d27b97537707cb28976b3d0909d1627aadb2` (fix queue-test assertion escaping).
- **PLAT-T012 implementation:** added private Laravel disk, `workspace_files` metadata migration, authenticated workspace-scoped upload/download endpoints, 20 MiB/MIME allowlist validation, UUID-generated paths, optional business ownership validation, audit events, and cross-workspace download denial tests. API run #123 executed the file authorization tests successfully. The local private-disk adapter is not a production S3/KMS deployment; malware scanning/quarantine and retention remain separate security/release gates.
- **PLAT-T013 implementation:** Compose worker configured for 3 attempts, 10-second default backoff, 90-second timeout, 120-second retry window, after-commit dispatch, 256 MiB memory and one-hour recycling. Added failed-job persistence test, aggregate-only `profitlens:queue-health` command and operator retry/restart runbook. Outbox/inbox, provider idempotency and external alert delivery remain follow-up work.
- **PLAT-T014 implementation:** web and Android clients now persist/track server-issued expiry appropriately (memory-only token for web; token + expiry in Android secure storage), reject missing/invalid/expired sessions before sending requests, and clear session on expiry or 401. No refresh-token endpoint exists; expired sessions require sign-in.
- **CI evidence:** API run #123 (`48046498508`) passed full PHPStan, PHP syntax and Pint; all file authorization tests passed. It failed one queue test assertion only because JSON escaping changed the class-name string; failed-job persistence and health command assertions had already passed. Fixed the assertion in `e796d27`; API run #124 (`48046729937`) is pending. Client run #39 (`48046344182`) web contract tests + strict TypeScript/Vite build passed; Flutter analyze and tests passed; Android APK build and emulator smoke were still running.
- **Android emulator diagnosis:** run #30 (`47989336293`) had emulator Android boot completion inside the container, but the workflow connected to `127.0.0.1:5555` and queried `localhost:5555`. Changed connect to `localhost:5555` so ADB serial matches. Run #39 validates this correction.
- **Task state:** PLAT-T014 DONE at contract-test level; PLAT-T012 and PLAT-T013 REVIEW pending final API CI/MySQL verification; PLAT-T011 IN PROGRESS pending API run #124 and client run #39 emulator/APK completion. Do not claim G3 complete. Owner's manual app testing remains separate from CI.


### 2026-12-08 — Correct queue health command registration after CI discovery
- **Finding:** API run #124 (`48046729937`) passed PHPStan, syntax and Pint but feature tests reported `CommandNotFoundException` for `profitlens:queue-health`. The command class blob had been created but was not attached to the committed repository tree; the bootstrap registration therefore referenced a class absent from the checkout.
- **Fix:** added `services/api/app/Console/Commands/QueueHealthCommand.php` through the repository contents API in commit `253745e498a7309a9365d933dffa94a0cc560a12`. The class returns aggregate pending/oldest/failed counts only and exits non-zero when thresholds or failed-job conditions are exceeded.
- **Verification:** API run #125 (`48046980159`) is validating the committed command class, queue failure test, MySQL migration, image build and Compose readiness. No green result is claimed yet.
- **Task state:** PLAT-T013 remains REVIEW until run #125 passes. PLAT-T012 remains REVIEW pending the same MySQL/API CI verification. PLAT-T014 remains DONE based on web and Flutter contract tests. PLAT-T011 remains IN PROGRESS; client run #39 (`48046344182`) web job and Flutter analyze/tests passed, while APK build and Docker emulator smoke are pending.


### 2026-12-08 — Latest PLAT CI progress after queue-health command correction
- **API run #125** (`48046980159`): PHPStan across API app/routes, PHP syntax, Pint, PHPUnit (21 tests) and MySQL migration smoke all passed. API Docker image build is running; Compose stack/readiness/CORS is still pending. The new `profitlens:queue-health` command is now present and its failure-path test passed.
- **Client run #39** (`48046344182`): web contract tests and strict TypeScript/Vite production build passed; Flutter static analysis, all Flutter tests, Android debug APK build, Docker/KVM availability, ADB PATH and shared ADB key setup passed. Docker Android emulator container startup is in progress; boot readiness, installed-app launch and integration smoke are not yet evidenced.
- **Task state:** PLAT-T012/T013 remain REVIEW pending API image + Compose runtime completion; their file authorization and queue failure/health tests plus MySQL migration checks are green. PLAT-T014 is DONE at client-contract level. PLAT-T011 remains IN PROGRESS until API run #125 and client run #39 both finish green, including emulator smoke. G3 is not complete.


### 2026-12-08 — PLAT-T011/T012/T013 accepted DONE after green CI
- **Documentation commits:** backlog `7f713e20cd2da7f9617872b3041e6e83cc44db5c`; G3 plan `d52a85f29d0b51908ef8b24d50fcce3e3765fb1c`; this context-log update follows.
- **API workflow run #125** (`48046980159`) completed **SUCCESS**. Verified full PHPStan across API app/routes, PHP syntax, Pint, PHPUnit (21 tests), MySQL migration smoke, API Docker image build, Docker Compose API readiness/CORS and cleanup.
- **Client workflow run #39** (`48046344182`) completed **SUCCESS**. Verified web API contract tests and strict TypeScript/Vite production build; Flutter static analysis/tests; Android debug APK build; Docker/KVM and ADB setup; Docker Android emulator boot, app installation/launch and integration smoke.
- **Task state:** PLAT-T011 DONE; PLAT-T012 DONE for the implemented private local-disk tenant-scoped upload/download adapter; PLAT-T013 DONE for the implemented database queue retry/failed-job/health-monitor foundation; PLAT-T014 remains DONE at client-contract level. Master backlog rows and G3 execution plan updated with evidence.
- **Scope caveats:** production S3/KMS, malware scanning/quarantine and retention/deletion lifecycle; transactional outbox/inbox, provider idempotency, external alert delivery and production worker supervision remain broader production gates. These task closures do not mean G3 overall or production readiness is complete.
- **Manual testing:** automated Docker Android emulator smoke passed; the owner's separate manual app/device walkthrough has not been performed/approved yet.
- **Next action:** proceed to remaining G3 blockers, prioritizing full RBAC and business/branch authorization, account verification/recovery, production storage controls, backup/restore/DR, load/soak, privacy/key management and independent specialist review.


## 8 December 2026 — G3 P1 ten-lens architect review

- Added `docs/reviews/G3_P1_TEN_LENS_ARCHITECT_REVIEW_2026-12-08.md` (commit `650da22e4840c216282a26fa989bf17f079465bd`).
- Review method: ten specialist architecture perspectives applied to repository evidence; this is an internal assisted review, not ten external human sign-offs or a penetration test.
- Re-verified API workflow #125 and client workflow #39: both completed SUCCESS. API included PHPStan, syntax, Pint, PHPUnit, MySQL migration smoke, API image build and Compose readiness/CORS. Client included web tests/build, Flutter analysis/tests/APK, Docker/KVM, Android emulator boot and app integration smoke.
- Overall result: conditional pass for the defined platform foundation; not production-ready and not G3 overall sign-off.
- Main findings: FILE-01 upload object/metadata/audit failure cleanup; QUEUE-01 queue health hardcodes table/queue names; CI-01 API workflow has broad contents write and mutates source/lock files; DOC-01 stale/contradictory status docs; plus full RBAC/business-branch tenancy, outbox/inbox/idempotency, cloud storage/malware/KMS/retention, auth lifecycle, controlled migrations, observability/backup/DR and privacy gates.
- PLAT-T011–T014 remain DONE for their agreed foundation scope. Residual production controls are separately tracked as blockers; do not reopen these task IDs merely because later production-grade extensions remain.
- Immediate remediation order: fix FILE-01 and QUEUE-01 with tests; reconcile stale docs; tighten CI; then continue RBAC and outbox/inbox. No production customer data or 100k capacity claim approved.


## 8 December 2026 — D2 queue-health configuration remediation (CI pending)

- Finding QUEUE-01: queue health previously hardcoded `jobs`, `failed_jobs` and `database:default`, so environment-selected database queue/table/queue names could be monitored incorrectly.
- Fix in `services/api/app/Console/Commands/QueueHealthCommand.php`: resolve the active queue connection/driver, database connection, jobs table and queue name from Laravel configuration; resolve failed-job driver, connection and table from `queue.failed`; report configured identifiers and aggregate counts only. Unsupported queue/failed-job drivers now fail closed with a payload-free JSON diagnostic rather than reporting misleading zero counts.
- Added `QueueHealthConfigurationTest.php` covering custom jobs/failed tables, queue-name scoping, payload non-disclosure and unsupported queue drivers.
- Commits: D2 implementation + regression test `dbcdf9b716dc4390a951b071e2e9f1c7719a6796`; follow-up correction for D1 audit-failure test to assert the API's rendered HTTP 500 response `46a9f9a82b4181ebacc5bd83e34d93bade0a77b2`.
- CI: API run #129 (`48054150699`, commit `dbcdf9b`) is running; API run #130 (`48054198396`, commit `46a9f9a`) is pending. An earlier run #128 exposed a flawed D1 test expectation (the Laravel test client receives a rendered 500 response rather than a thrown RuntimeException); the test was corrected. D2 and D1 remain VERIFYING until the final API run passes.
- No manual app/device test was performed as part of this remediation.

- **CI failure/fix detail:** API run #129 (`48054150699`) failed during Composer autoload because generated PHP namespace declarations contained doubled backslashes. Corrected namespace escaping in both the command and new regression test; removed the unused import. Commits `a004c14c23bbb41d56206791ef0e63822772b0d3` and `ea0dcfd4d0b83159fbf517ed9299cbabf6756a01`. API run #130 (`48054198396`) covers the D1 test correction; run #131 (`48054323551`) covers the namespace correction and is pending. Keep D1/D2 VERIFYING until #131 passes.


## 8 December 2026 — D3 CI permission hardening (CI pending)

- Finding CI-01: the API GitHub Actions workflow granted repository-wide `contents: write` and contained a post-validation step that rebased, staged application/source files and pushed workflow-generated changes to `main`.
- Updated `.github/workflows/g3-api-ci.yml` to grant only `contents: read` and removed the entire post-validation commit/push step. The workflow now validates the checked-out source without mutating repository files or writing to the repository. The client and G2 workflows already use `contents: read`.
- Commit: `ba60d655efa0d34c8e75646057a7683d0fa60291`.
- Verification pending: the API workflow must execute successfully with read-only token permissions. D3 remains VERIFYING until that run completes. Existing D1/D2 API workflow runs are also being rechecked after the PHP namespace correction and workflow changes.
- No manual app/device testing was performed as part of this change.


## 8 December 2026 — D4 canonical documentation reconciliation

- Finding DOC-01: canonical project documents contained contradictory current gates and stale PLAT task statuses. The README said P1 work was still in progress; the G3 plan table still showed PLAT-T005/T011 in progress and PLAT-T012/T013 in review despite successful API #125 and client #39 evidence; the architecture README repeated pre-approval statements that G2 was unapproved/G3 blocked; the backlog's bootstrap snapshot still stated T001/T002 were in progress and its G1 sequence wording did not reflect the owner's explicit G3 authorization.
- Reconciled README.md, docs/architecture/README.md, docs/G3_EXECUTION_PLAN_v1.0.md and docs/TASK_BACKLOG_v1.0.md in commit b92ba3f45917b4af524e76176d010702c272c125. Current documents now state: G2 owner-approved; G3 platform foundation authorized; PLAT-T001–T014 DONE for their agreed scope; API run #125 and client run #39 are the foundation evidence; G3 overall and production/pilot readiness are not approved. G1 remaining UX/browser/device/accessibility checks remain open for relevant feature/pilot gates. Historical G2/G3 gate text is explicitly labelled as dated history, not current status.
- Follow-up accuracy update: PLAT-T005 backlog row corrected to DONE based on client run #39; architecture README OpenAPI status corrected to reflect the G2 CI validation and 40-operation reference coverage. These two small follow-up edits are committed with this log update.
- At the time of the initial documentation commit, D1–D3 verification was still pending; the subsequent run #132 result below closes D1/D2, while D3 remains in progress.
- No manual app/device testing or production readiness approval is claimed.


## 8 December 2026 — D1/D2 verification and D4 closeout status correction

- API workflow run #132 (`48054344397`, commit `ea0dcfd4d0b83159fbf517ed9299cbabf6756a01`) completed SUCCESS. This run includes the D1 compensating private-object cleanup and regression test, plus D2 configured queue/jobs/failed-jobs discovery and its regression tests. D1 and D2 are now VERIFIED DONE for the targeted findings.
- D3 commit `ba60d655efa0d34c8e75646057a7683d0fa60291` changes the API workflow to `contents: read` and removes its automatic source/lockfile commit-push step. API workflow run #133 (`48054852428`) is still IN PROGRESS at the time of this update; PHPStan, syntax, Pint, feature tests and MySQL migration smoke have passed, while Docker image/Compose checks remain to complete. D3 remains VERIFYING until the full workflow succeeds.
- D4 documentation reconciliation was committed in `b92ba3f45917b4af524e76176d010702c272c125`, with follow-up accuracy edits in `9024e20e4602ecb47118a13e18d67111edd97d6e`. Canonical README, architecture index, G3 plan and backlog now align on G2 owner approval, G3 authorization, PLAT-T001–T014 foundation completion and the distinction between foundation completion and production readiness. The DOC-01 contradiction finding is addressed; the D4 file edits are committed.
- G3 overall remains open. Full RBAC/business-branch isolation, outbox/inbox, production storage controls, auth recovery, controlled production migrations, observability/backup/DR, privacy/vendor approvals and independent human reviews remain release gates.


## 8 December 2026 — D5/D6/D7 implementation update

- D5 TENANT-01: added exact route permission middleware for the current businesses/files API routes, a centralized deny-by-default runtime role grant map, business allow-list assignments and branch allow-list assignments with composite tenant/business/branch foreign keys. Non-owner/admin business reads are filtered to assigned businesses; file uploads/downloads require assigned business scope for non-owner/admin roles; branch scope has a dedicated deny-by-default middleware/service for branch routes. Feature tests cover viewer write denial, unassigned manager denial, explicit business grant and branch allow-list behavior. Commit `45f5e0a274301cf216074e3dbe9b7fb57f16c439` plus corrections `8e91824058d8bad6569c2756d9f1a4ef87844f92`, `90f8c34e81c97ce689249912f67f55736b669c8d`, `16c88fd7927fc8ff142d33fd7205185f86b1474b`. Full policy binding for every future OpenAPI operation, invitation/role administration, and tenant-aware queue/cache/export/analytics implementations remain open; no branch business API currently exists to exercise the branch middleware end-to-end.
- D6 QUEUE-02: added durable outbox sequence/event tables and inbox/cursor tables, transaction-only `OutboxService::append`, payload hash/sensitive-key checks, lease-based `profitlens:outbox-publish` command with bounded exponential retry/dead-letter, `InboxProcessor` with `(consumer,event_id)` deduplication, atomic local effect + PROCESSED marker and sequence-gap holding. Added tests for producer rollback, ordered sequence, duplicate suppression, gap handling and publisher acknowledgement. Commit `d997cf1a82b0675893b97a448ebfcb797515ad73` plus test correction `c4c6e89dd19352e3d2130e275e1e269ccd0bafd2`. This is a local durable delivery foundation; actual external provider adapters/idempotency keys, scheduled worker supervision, alerting, replay authorization/dual approval and MySQL concurrent lease/chaos tests remain open.
- D7 FILE-02: added ClamAV TCP INSTREAM scanning with fail-closed behavior, private quarantine state, scanner-outage rejection, owner/admin deletion request, scheduled quarantine/deletion retention purge, and S3/KMS configuration guard. Feature tests cover infected quarantine, scanner outage, delayed deletion and purge. Commit `d36dc4412e3ac1351987502438bed57f4df56e10` plus corrections `f4b006a0cb2fc9d9ad375e853afd8389571ec041`. S3 adapter dependency is not installed in the current Composer lockfile; no real S3 bucket, KMS key policy/IAM policy, malware service deployment or cloud storage integration test exists. Local private disk remains the only verified storage adapter. D7 is therefore PARTIAL, not production-complete.
- D3 CI-01: API workflow run #133 (`48054852428`) completed SUCCESS with `contents: read` and no source-mutating post-validation step. D4 DOC-01 remains reconciled in canonical documents.
- CI runs for the newer D5/D6/D7 changes are being iterated; do not treat these findings as closed until the latest complete API workflow passes.


## 8 December 2026 — D3–D7 CI and remediation verification

- D3 CI-01 is VERIFIED DONE: API workflow #133 (48054852428) succeeded with contents: read; the API workflow no longer mutates or pushes source after validation.
- D4 DOC-01 is FIXED: canonical README, architecture index, G3 plan and backlog are reconciled; historical snapshots are explicitly labelled. This update synchronizes their D3–D7 status.
- D5 TENANT-01: current workspace API routes have explicit permission middleware backed by a centralized deny-by-default runtime role map. Added audited owner/admin business and branch allow-list grant/revoke endpoints, composite workspace/business/branch FKs, business-filtered listing and branch-scope middleware. Tests cover viewer write denial, manager business assignment, branch-scope denial/grant and assignment revocation. Feature and MySQL suites passed in API run #48060351454. Future feature/job/cache/export/analytics scope enforcement remains mandatory as those modules are implemented.
- D6 QUEUE-02: transactional outbox/inbox runtime includes per-aggregate sequence allocation, payload hash and sensitive-key validation, lease-based publisher with MySQL FOR UPDATE SKIP LOCKED, bounded exponential retries, terminal dead-letter, inbox dedupe/order, sequence-gap holding, consumer retry/backoff/dead-letter, one-minute scheduled publishing and queue-health metrics. SQLite and MySQL feature suites passed in API run #48060351454. Provider-specific idempotency, two-person replay authorization, external alerts and production worker supervision remain open.
- D7 FILE-02: league/flysystem-aws-s3-v3 is now required and locked; Docker PHP runtime enables SimpleXML for AWS SDK. Private storage supports a guarded S3 disk with explicit SSE-KMS customer key configuration. Uploads use ClamAV TCP INSTREAM scanning; scanner failure is fail-closed, infected objects are quarantined and inaccessible, owners can request delayed deletion, and a daily retention command purges expired quarantine/deletion-pending objects. Tests cover S3 disk selection with a storage fake, missing KMS key rejection, scanner outage, infected quarantine, deletion delay and purge. API run #48060351454 passed PHPStan, syntax, Pint, SQLite and MySQL tests, image build and Compose readiness. Actual cloud bucket/KMS/IAM policy, live S3 integration and deployed ClamAV/signature monitoring are still external production gates.
- Latest full API CI evidence: run #48060351454, commit 49999abd314705063874cace35a4efedc6270c06, SUCCESS. API #132 (48054344397) also passed D1/D2; API #133 (48054852428) passed D3.
- No production readiness, independent penetration test, real cloud deployment or owner manual app/device walkthrough is claimed.


## 8 December 2026 — Ten-lens follow-up remediation

- Review rechecked the current implementation and identified three concrete reliability gaps. Outbox publisher could claim a later event for an aggregate while an earlier event was leased or dead-lettered; publisher selection now blocks an event while any lower sequence for the same workspace/aggregate is not PUBLISHED. A dead-letter predecessor intentionally blocks later events pending controlled replay. Regression test added.
- File retention purge previously marked metadata PURGED even when the storage adapter returned false. It now treats an unconfirmed object deletion as failure, logs it, and preserves DELETION_PENDING for retry. Failure-injection regression test added.
- Queue health previously reported inbox retries but did not fail its health exit status for a retry backlog. It now exits non-zero while inbox retries are pending; regression assertion added.
- Source/test commits: c6cc81e (ordered outbox claims), 8bc6c67 (safe purge state), 21b1d16 (retry health threshold), 61a6b04 (outbox ordering test), dd8e7d8 (purge failure test), 27fe7f2 (retry health test). API CI run #166 (48068894577) was triggered for the latest source commit; result must be checked before marking these changes verified.
- Not closed by code-only changes: AUTH-01 email verification/account recovery and complete session lifecycle; future feature/job/cache/export/analytics tenant scopes; provider idempotency and authorized replay workflow; external alert routing and production worker supervision; production S3/KMS/IAM and deployed ClamAV/signature monitoring; controlled production migrations; backup/restore and DR drills; privacy/legal/vendor approvals; independent security review and owner manual device walkthrough.
- Overall G3 remains NOT production-approved. These changes do not authorize production customer data or a 100,000-user capacity claim.



## 8 December 2026 — Full local Docker development stack

- Added a web-client Docker image at `apps/web/Dockerfile` and matching `.dockerignore`. The React/Vite app builds with a configurable `VITE_API_BASE_URL` and serves its production build on port 5173.
- Extended `infra/docker/docker-compose.yml` to run web + Laravel API + MySQL 8 + database queue worker + scheduler. MySQL is exposed to desktop DB tools on 127.0.0.1:3307 while the API and worker connect over the Compose network using `DB_HOST=mysql`, `DB_PORT=3306`. API startup applies migrations; health checks gate web/worker startup on API/MySQL readiness.
- Updated `services/api/.env.example` to use the Docker MySQL service name and documented that its local DB password must match the Docker Compose password. Updated `infra/docker/.env.example` with separate local DB passwords and browser-facing API URL.
- Rewrote `SETUP.md` with copy/paste Docker setup, secret generation, startup, endpoint, DB-client connection, logs, shutdown and destructive volume-reset instructions. No real secrets were committed.
- Commits: compose/web Docker image/setup/env changes `b4701486`, `d817235e`, `857df355`, `ef6ea0a0`, `ee50db33`, `41a0ccbd`; API readiness health-check tightening `c47cbad3`.
- Verification status: GitHub API workflow is triggered by changes under `infra/docker/**` and `SETUP.md`; the workflow's Compose validation and `up --wait` now exercise the complete stack, including the new web image. Await workflow completion before marking Docker setup verified. No local Docker runtime was executed in this change.
- Scope: this is a local developer/test stack, not production deployment approval. The owner should perform the documented browser and API workflow tests after the workflow succeeds.


- **CI follow-up:** the first full-stack API workflow run #171 passed Docker Compose configuration validation but stopped at the PHP syntax check. Root cause was an over-escaped PHP namespace in the previously added outbox regression test (not in the Docker files). Corrected the test in commit `fd4f267420c227cc5e96d3d7c89ab7c2da1fe7a2`; API workflow #172 (`48069987096`) is re-running the complete validation and Compose startup. Do not mark the Docker stack verified until #172 completes successfully.


## 8 December 2026 — Docker CI follow-up and next gate

- API Compose validation passed in run #172, but PHP syntax validation found a second over-escaped namespace in `WorkspaceFileAuthorizationTest.php` line 230. Corrected the Mockery and Filesystem namespaces in commit `a2bc492c`.
- The same CI log exposed Compose interpolating the PHP `$body` variable in the API readiness health check (warning repeated for API/worker/scheduler). Escaped the variable as Compose literal `$$body` in commit `1fd4f66d`. This avoids Compose treating it as an unset host-side variable.
- Next gate is rerun API CI: PHP syntax, API tests, MySQL migrations/integration tests, API image build, full Compose `up --wait`, web/API health checks and CORS. Then inspect Android CI completion. Do not ask owner to test until the full Compose workflow succeeds.
- After CI passes, owner runs the local Docker setup and validates web login/onboarding/profile/business settings plus MySQL persistence. Then capture any failures and fix before proceeding to G3 P2 / feature implementation.


## 8 December 2026 — Full-stack Docker CI verified

- Latest main commit checked: `1fd4f66d9123e3c5b5b5fdaf544afa125320b147` (`Escape PHP variables in Compose health check`).
- API/full-stack workflow #174 (`48072302374`) completed **SUCCESS** on that commit. All steps passed: Compose config validation, PHPStan, PHP syntax, Pint, SQLite feature tests, MySQL fresh/rollback/forward migration smoke test, MySQL feature/transactional tests, API image build, complete Compose stack startup with `up --wait`, API readiness (including MySQL), web readiness, and CORS preflight. The diagnostic-on-failure step was correctly skipped.
- The previous failed API runs #171–#173 were traced to over-escaped PHP namespaces in regression tests and Compose interpreting the PHP health-check variable. Those defects are corrected in the current main commit; #174 is the passing verification.
- Web and Android client workflow #41 (`48069556764`) completed **SUCCESS**. Both jobs passed, including Flutter analysis, widget tests, debug APK build and the Docker Android emulator smoke test.
- Reviewed the current Docker Compose, both environment examples, API Dockerfile/filesystem config, web Dockerfile/package manifest and setup guide. API uses `mysql:3306` on the Compose network; desktop DB tools use `127.0.0.1:3307`; browser web client uses `http://localhost:8000/api/v1`. The Compose startup migration, dependency health gates, persistent MySQL volume and API/web health checks are consistent.
- **P1 CI/Docker gate: PASS.** This is hosted CI evidence, not proof that the owner's own computer has successfully run Docker or completed browser workflows. Owner's local smoke test remains open: create/login, profile/business settings, API health, inspect MySQL rows, restart containers and confirm persistence. Do not run `down -v` during this test because it deletes the local database volume.
- G3 P1 should remain in progress until owner local smoke test and any resulting fixes are complete. G3 as a whole remains not production-approved; production security, privacy, backup/DR, capacity and cloud gates remain open.


## 8 December 2026 — G3 P2 opened; AUTH-01 selected

- Owner directed continuation into G3 P2 while local P1 Docker testing is deferred because the owner's system is currently unavailable.
- P1 remains **IN PROGRESS**: hosted API/web/Android CI is green, but owner-local Docker/browser/MySQL smoke test has not been performed. P2 work proceeds independently and does not waive that acceptance check.
- Opened G3 P2 platform-hardening tasks in the master backlog: AUTH-01 account verification/password recovery; AUTH-02 session lifecycle; TENANT-02 broader async/resource scope enforcement; OPS-01 backup/restore; OPS-02 observability/alerting; SEC-01 production security review.
- AUTH-01 is marked **IN PROGRESS** as the first implementation target. Scope requires hashed, expiring, single-use challenges; attempt limits and throttling; enumeration-resistant responses; session revocation after password reset; audit events; provider-neutral mail delivery and automated tests. Live mail-provider selection is not assumed.
- No implementation or CI pass is claimed by this entry. The next code change must inspect current identity/migration/test conventions, implement AUTH-01, run the API workflow and record actual results.
- G3 remains not production-approved; no production customer data or public deployment is authorized.


## 8 December 2026 — AUTH-01 implementation pushed to main

- Added migration `2026_12_08_000009_create_account_security_challenges.php` for hashed, expiring, single-use verification/reset challenges.
- Added `AccountRecoveryService` and `AccountSecurityMail`; email links are queued as encrypted jobs. The raw challenge token is not stored in the challenge table or written to audit metadata.
- Added API routes for authenticated verification notification, email verification, password-reset request and password-reset completion, with rate limits and generic reset-request responses.
- Password reset revokes all active sessions in the same database transaction as the password update.
- Added feature tests for reset success, session revocation, token hashing, one-time use, unknown-account response and verification.
- Added Mailpit to the local Docker stack and documented its inbox at http://localhost:8025. Local SMTP delivery/browser verification is deferred until the owner's system is available.
- Commits are on main. Latest implementation commit at the time of this entry: `25f5173a13607a9099a97ed35e4c1ded89f711b7`.
- GitHub Actions run 48082463349 was queued at the time of this entry; no CI pass is claimed. AUTH-01 remains IN PROGRESS pending workflow results, fixes if any, and later owner-local verification.


- Follow-up hardening: pinned the local Mailpit development image to v1.34.1 after checking the vendor's current stable release information. Latest AUTH-01 infrastructure commit: `5ba1acf8602c3e76bb6589ad995644583a77a95b`.


- CI finding and correction: first full AUTH-01 CI run `48082648260` reached PHPStan and syntax checks successfully but failed one feature test with HTTP 429 because the shared test client IP retained throttle counters across the test suite. Updated the AUTH-01 feature-test setup to bypass the framework throttle middleware while testing recovery behavior; endpoint throttle middleware remains enabled in the application. Fix commit: `f5dd0139e08f58958c4aedbe124ee3398f283515`. Follow-up CI run `48083069891` is queued; AUTH-01 remains IN PROGRESS.


## 8 December 2026 — AUTH-01 CI pass; AUTH-02 session hardening started

- AUTH-01 follow-up API workflow #201 (`48083069891`) completed SUCCESS. The complete API pipeline passed: PHPStan, PHP syntax, Pint, feature tests, MySQL migration smoke, MySQL feature/transactional integration tests, API Docker image build and Docker Compose API readiness. The earlier test-only 429 issue is resolved; production route throttling remains enabled.
- AUTH-01's automated CI gate is green. Owner-local Mailpit/browser email-flow verification remains deferred until the owner's system is available, so the broader task is not represented as fully owner-accepted.
- Began AUTH-02 directly on main: configured a 7-day idle-session timeout in addition to the existing 30-day absolute expiry; middleware revokes idle sessions and updates last-used timestamps no more than once per five minutes; added a revoke-other-sessions endpoint which preserves the current session and audits the action; added tests for idle expiry and revocation behavior.
- AUTH-02 changes are committed on main through `61500f03a76acb1dd3bd682ff27c6de4c63523a1`. API workflow runs #204 (`48084339251`) and #205 (`48084348034`) were queued/pending at log time. Do not call AUTH-02 CI-verified until they finish.
- P1 owner-local Docker/web/MySQL smoke testing remains deferred. No production-readiness claim is made.


## 9 December 2026 — AUTH-02 CI pass; TENANT-02 started

- AUTH-02 API implementation workflow #206 (`48084355196`) completed SUCCESS. It verifies session idle expiry/revocation and revoke-other-sessions behavior alongside the API foundation suite. Earlier rapid-push runs #203–#205 were cancelled/superseded; #206 is the successful run on the final AUTH-02 code commit `61500f03a76acb1dd3bd682ff27c6de4c63523a1`.
- Added `docs/AUTH_SESSION_CLIENT_CONTRACT.md` defining required web/Android 401 handling, secure token storage expectations, logout/revocation behavior and explicit remaining release checks. This is a contract, not implemented client behavior. AUTH-02 remains IN PROGRESS pending client implementation, replay/concurrency tests and owner walkthrough.
- Started TENANT-02. `OutboxService` now rejects events without an active workspace; `InboxProcessor` refuses to run consumer effects for suspended/missing workspaces. Added regression tests proving suspended workspace effects are not run.
- Strengthened `WorkspaceRoutePolicyCoverageTest` so every workspace route must include authenticated-session middleware and workspace-resolution middleware in addition to an explicit permission/business-branch policy.
- TENANT-02 commits: `0b62cb8d`, `dea557f1`, `c501da1a`, `bd8cf670`; API workflow run #210 (`48364131404`) pending at log time. No CI pass is claimed for TENANT-02 yet.
- Cache, export and analytics resource paths are not yet implemented; they must adopt tenant-scoped keys/queries and explicit policies before being exposed. Do not infer coverage from the absence of those routes.
- P1 owner-local Docker/web/MySQL smoke testing remains deferred. No production-readiness claim is made.


## 9 December 2026 — TENANT-02 transaction-lock refinement

- Refined the TENANT-02 active-workspace checks to use row-locking reads inside the producer/inbox transactions rather than a pre-transaction existence check. This reduces the race window where workspace suspension could occur between validation and event append/effect execution.
- Final code commits: `f2f31f0b61045d06732f9d26c459ab2c258ae04b` (outbox) and `5482d89e3841671390c9e5c16c9f95cdd51ed176` (inbox). The route-policy and suspended-workspace tests remain in the same pending CI batch.
- API run #207 (`48364106411`) was still executing feature tests; final code run #214 (`48364368834`) was queued at the time of this entry. Intermediate runs were superseded during sequential direct-to-main commits. No TENANT-02 CI pass is claimed.


## 9 December 2026 — TENANT-02 CI failure and correction

- API workflow #214 (`48364368834`) failed at PHPStan before feature tests. The reported parse errors were caused by an incorrectly escaped `InvalidArgumentException` namespace in `InboxProcessor.php`.
- Code review found a second defect in both async workspace guards: the null check was negated incorrectly, which would reject valid active workspaces. Corrected both guards to reject only when the active workspace lookup returns null, and corrected the exception namespace syntax.
- Fix commits pushed directly to main: `79226f55` (OutboxService) and `215eb687` (InboxProcessor). Existing positive-path outbox/inbox tests exercise active workspace processing; suspended-workspace tests cover rejection. Awaiting fresh CI on the final fix commit. No TENANT-02 pass is claimed yet.


## 9 December 2026 — TENANT-02 route-policy test repair and file-delete isolation

- API run #218 (`48365204161`) reached PHPStan successfully but failed the PHP syntax sweep on `WorkspaceRoutePolicyCoverageTest.php`. The prior edit had literal escaped newline sequences and missing middleware imports. Rebuilt the test file with proper line breaks and imports in commit `cace84ece0644e579a41f8cf3a0c49f64499bba1`.
- Added a negative cross-tenant deletion test in `WorkspaceFileAuthorizationTest.php`: a second workspace's authenticated user receives 404 when attempting to delete the first workspace's file; the test verifies file metadata remains AVAILABLE and the stored object still exists. Commit `3e101d000a39e45ac678567f88be771a4b1365ef`.
- The earlier active-workspace guard and exception namespace fixes remain in commits `79226f55` and `215eb687`. Fresh CI must run on the final route-test repair commit before any pass is claimed. TENANT-02 remains IN PROGRESS.


## 9 December 2026 — TENANT-02 corrected-code CI passed

- API workflow #220 (`48365561401`) completed SUCCESS on corrected route-policy test commit `cace84ece0644e579a41f8cf3a0c49f64499bba1`.
- The successful workflow completed PHP/static checks, formatting, feature tests, MySQL migration smoke, MySQL feature and transactional integration tests, API container image build, and Docker Compose startup/API readiness validation.
- This verifies the repaired workspace-route policy coverage test and the cross-workspace file deletion negative test, along with the active-workspace guards in OutboxService and InboxProcessor.
- TENANT-02 is not declared complete: further scope review remains, and cache/export/analytics APIs are not yet implemented. Tenant isolation requirements must be applied before those routes/jobs are introduced.
- Owner-local Docker/web/MySQL smoke test remains deferred; AUTH-02 client integration and replay/concurrency tests also remain open. No production-readiness claim is made.


## 9 December 2026 — G3 P2 continued: TENANT-02 CI passed; OPS-01 started

- API workflow #220 (`48365561401`, corrected-code commit `cace84ec`) completed SUCCESS, including PHP/static checks, feature tests, MySQL migration and transactional integration tests, API container build, and Docker Compose API readiness. TENANT-02 is still IN PROGRESS pending final scope review; cache/export/analytics APIs are not yet implemented and must be tenant-scoped before exposure.
- Started OPS-01. Added encrypted logical MySQL backup script (`scripts/backup-mysql.sh`) using gzip + age, secure temporary output and SHA-256 sidecar; added guarded restore script (`scripts/restore-mysql.sh`) requiring checksum, private identity and explicit confirmation, with a validated isolated target database name.
- Added `docs/operations/MYSQL_BACKUP_RESTORE.md` describing backup/restore steps, isolation, validation, safety and the important limitation that database dumps do not include private uploaded objects or application keys.
- Extended API workflow triggers and added Bash syntax/ShellCheck checks for the scripts. Bash syntax and ShellCheck completed successfully in API workflow #221 (run `48367240265`). A disposable encrypted backup/restore round-trip was added to the next workflow #223 (`48367404228`), which is queued behind #221; the round-trip and an isolated production-like restore drill remain pending. OPS-01 remains IN PROGRESS. Production off-site replication, backup retention, key escrow and approved RPO/RTO are not established.
- Owner-local P1 Docker/web/MySQL smoke testing remains deferred. AUTH-01 local email verification and AUTH-02 client integration/replay/concurrency work remain open. No production-readiness claim is made.


## 9 December 2026 — OPS-01 round-trip CI defect and correction

- API workflow #223 (run `48367404228`, commit `95c6247c`) completed FAILURE. PHP/static checks, feature tests, MySQL migration and transactional integration tests, API image build, and Docker Compose startup/readiness all passed. The encrypted backup/restore exercise failed before creating the backup because the CI sentinel INSERT used nested shell single quotes; the shell removed the SQL string delimiters and MySQL reported `Unknown column 'backup' in 'field list'`.
- Corrected the CI sentinel seed to use a UTF-8 hex literal (`CONVERT(0x6261636b75702d726573746f72652d6f6b USING utf8mb4)`), avoiding shell/SQL quote ambiguity. Committed directly to main as `fdea9f68fdc08f83cd65d5b9eb3dbf3c35306f96`; workflow #224 (run `48370027414`) is queued. This is a CI test-harness correction, not yet proof that the encrypted backup/restore round-trip passes.
- OPS-01 remains IN PROGRESS until workflow #224 passes the actual backup, isolated restore, sentinel verification and checksum steps, followed by a separate production-like isolated restore drill. Do not infer restore success from Docker readiness.


## 9 December 2026 — OPS-01 encrypted backup/restore CI passed

- API workflow #224 (run `48370027414`, commit `fdea9f68`) completed SUCCESS. The complete job passed Bash syntax and ShellCheck, PHP/static checks, feature tests, MySQL migration and transactional integration tests, API image build, Docker Compose API readiness, and the encrypted MySQL backup/isolated restore exercise.
- The round-trip test created a disposable age identity, encrypted a MySQL logical backup, restored it into the separate `profitlens_restore_drill` database, verified the restored sentinel row equals `backup-restore-ok`, and checked the archive SHA-256 sidecar. This is hosted CI evidence; it is not a production-like environment recovery drill.
- OPS-01 remains IN PROGRESS until a separate isolated restore drill is completed and recovery assumptions are decided/documented: RPO/RTO, backup retention, off-site copy/replication, age key escrow/recovery, and coverage for private uploaded objects and application encryption keys. No production DR readiness is claimed.
- OPS-02 and SEC-01 remain BACKLOG. Continue with OPS-01 closeout rather than starting dependent operational/security sign-off prematurely.


## 9 December 2026 — OPS-02 observability implementation started
- Added API request correlation middleware with safe `X-Request-ID` acceptance/fallback, response header propagation, sanitized structured request completion/failure events and log-context cleanup.
- Set JSON as the default stderr log formatter.
- Added structured queue-health logs, critical unsupported-configuration/threshold events and a five-minute scheduled queue-health check.
- Added `docs/operations/OBSERVABILITY.md`.
- Added correlation/logging regression tests. CI for the final combined slice is pending; no pass claim is made here.
- OPS-02 remains IN PROGRESS. External aggregation, metrics, alert routing/paging, ownership and production-like alert drills remain open.

## 9 December 2026 — ingestion and API security carry-forward
- Workspace file upload now accepts legacy XLS in addition to PDF/images/CSV/XLSX; an upload test was added. This does not yet parse spreadsheet contents.
- API response security headers and no-store policy added; HSTS is conditional on secure production requests. CORS exposes the request correlation header; CI preflight assertion added.
- Correlation ID is propagated through handled exception responses; server-error regression test added.
- Owner decisions logged: production observability provider/on-call owner, production domains/TLS proxy topology, OCR provider and representative redacted source documents. Safe interim assumptions prevent unsafe integrations or automatic posting.
- Final combined CI remains pending.

## 9 December 2026 — source-file workflow and catalogue foundation
- Added tenant-scoped file listing and read-only CSV preview (25 rows, 100 columns max, duplicate/blank header checks, no posting).
- Added workspace units, business products and manual product aliases with composite tenant foreign keys, scoped uniqueness, row locks and audit events.
- Added web and Flutter owner onboarding, workspace/business setup, multipart upload, recent file listing and CSV preview.
- Added security response headers, production exception class-only reporting, and CORS exposure for request IDs.
- Client/API tests added. Latest API candidate passed feature tests and MySQL migration/integration tests but the Docker/CORS step failed due a workflow assertion checking expose headers on a preflight response; CI check has been corrected to inspect an actual CORS response. Latest combined API/client runs are still pending.
- Ingestion, catalogue, ledger and all ten AI feature modules remain incomplete; no business ledger posting is implemented.

## 9 December 2026 — supplier/customer and unit conversion catalogue
- Added business-scoped suppliers and customers with code/name only; no contact PII fields in the initial schema.
- Added explicit confirmed product unit conversions with same-dimension validation, exact decimal-string factors, audit trail and revoke/replace lifecycle.
- Added web/Android forms and API clients for supplier/customer setup.
- API workflow on the previous candidate `e7ee3557` passed all checks including Docker Compose readiness and actual CORS response header verification. Latest API workflow for the extended catalogue is pending.
- Latest client workflow web passed; Android analysis and widget tests passed. APK build was blocked by Maven Central HTTP 429 during Gradle dependency download; retry required.

## 9 December 2026 — F2 supplier price intelligence foundation
- Added supplier price observations with workspace base-currency enforcement, explicit tax basis, exact decimal strings, immutable history and duplicate-request fingerprinting.
- Added normalized price history only where confirmed unit conversion exists; unconvertible observations remain explicitly flagged. Tax-inclusive/exclusive prices are not mixed; no FX is applied.
- Added web and Android product/unit setup and manual supplier price entry/history screens.
- F2 remains IN PROGRESS: source-invoice linkage, quantity/pack normalization, freight/discount/tax policy, trend/outlier analysis, entitlements and independent review remain open.

## 9 December 2026 — F2 trend and source-evidence extension
- Supplier-price comparisons now rank the latest comparable observation per supplier/tax basis, show previous/latest trend and percentage movement, and use 3× median-absolute-deviation outlier screening only with at least five comparable suppliers in the same tax basis.
- Added optional CSV source-file/row provenance with tenant/business validation, idempotency fingerprint inclusion and deletion protection while retained price evidence references the file.
- Web and Android screens show trends, outlier data sufficiency and source file row references. Source rows are manually selected; no OCR/CSV extraction-to-price posting exists yet.
- Latest combined CI is pending after these changes. F2 remains IN PROGRESS pending source invoice line linkage, quantities, freight/discount/tax comparability and full acceptance criteria.

## 9 December 2026 — F2 quote quantity and discount refinement
- Supplier price observations now store gross unit price, observed quantity and per-unit discount. Net comparable price is calculated from gross less per-unit discount, then normalized by confirmed pack conversion.
- Exact decimal strings, idempotency fingerprinting, CSV row provenance and tax-basis separation remain enforced.
- Web/Android capture quantity and discount. F2 remains IN PROGRESS; invoice line extraction, freight/landed cost, purchase workflow and owner acceptance remain open.
