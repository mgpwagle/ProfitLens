# ProfitLens — Master Task Backlog
**Version:** 1.0  
**Status:** Working backlog — G2 owner-approved; G3 P1 hosted CI verified with owner-local smoke test deferred; AUTH-01 CI verified; AUTH-02 implementation in progress (8 December 2026)  
**Aligned documents:** `docs/BRD_v1.1.md`, `docs/IMPLEMENTATION_PLAN_v1.1.md`  
**Repository:** `mgpwagle/ProfitLens`

**Status precedence:** The current status above and the dated Architect remediation findings section at the end of this backlog are authoritative. Earlier execution/review snapshots below preserve historical state as of their recorded dates and must not be read as current gate status.

---

## 1. How to use this backlog

Every feature has a stable ID. Feature tasks use `F1-T001`, `F2-T001` … `F10-T001`. Cross-cutting architecture tasks use `ARCH-Txxx`; platform/foundation tasks use `PLAT-Txxx`; design tasks use `UX-Txxx`; quality/release tasks use `QA-Txxx`.

Do not renumber IDs after work begins. Add new tasks with the next available ID in the relevant group.

### Independent feature packaging (product-wide rule)
- Every F1–F10 module is independently usable and independently purchasable/enabled. A customer may buy any single feature, any selection of features, or a bundle/offer; no paid feature may require another paid feature.
- Feature code, APIs, jobs, UI, storage and entitlement checks must not depend on another feature being installed, enabled or purchased. Shared platform primitives (identity, workspace/business, permissions, audit, file storage, notifications, billing/entitlement infrastructure) are allowed.
- Each feature owns its required domain records and workflows, and must provide its own manual entry/import path where relevant. Integrations with other features are optional adapters only and must fail gracefully when the other feature is unavailable.
- Bundles are commercial offers over independent entitlements, not technical coupling. Enabling a bundle grants its included feature keys individually; disabling one feature must not disable another.
- Acceptance tests must verify each feature works with only the shared platform and its own entitlement, and that disabling/removing any other feature does not break it.

### Task status
- `BACKLOG` — not started.
- `READY` — dependencies and scope are clear.
- `IN PROGRESS` — actively being worked on.
- `BLOCKED` — waiting on a dependency or decision.
- `REVIEW` — implementation complete, awaiting review.
- `DONE` — acceptance criteria and evidence verified.
- `DEFERRED` — deliberately moved out of the current release.

### Priority
- **P0:** Security, data integrity, architecture or release blocker.
- **P1:** Required for the first usable release of the relevant phase/feature.
- **P2:** Valuable enhancement; may follow initial release.

### Definition of done
A task is complete only when its deliverable exists, acceptance criteria are met, automated/manual tests appropriate to the task pass, documentation is updated, and a commit/PR or review evidence is recorded. A folder or placeholder file alone is not task completion.

---

## 2. Project gates and execution order

| Gate | Scope | Exit condition |
|---|---|---|
| G0 — Requirements | BRD, feature definitions, pilot assumptions | Owner approves scope and first pilot business type |
| G1 — UX prototype | All operational flows, all ten features, plans/locked states, web/mobile | Owner explicitly approves clickable prototype |
| G2 — Architecture | Architecture pack, ERD, API contracts, security and ledger invariants | Product-owner approval recorded; technical/specialist risks carried into G3 and release gates |
| G3 — Platform | Laravel, MySQL, auth, tenancy, audit, Docker and CI | Foundation tests pass; tenant isolation demonstrated |
| G4 — Ingestion & ledgers | Upload/review and trusted operational records | Validated records post once and reconcile |
| G5 — Feature releases | F6/F2/F7/F1/F4 then F3/F5/F8 then F9/F10 | Each feature passes its acceptance and evidence tests |
| G6 — Pilot readiness | Operations, privacy, backup, monitoring, support | Pilot checklist signed off |

**Execution boundary:** The product owner approved the G1 Account & Workspace screen direction and explicitly authorized G3 foundation implementation after G2 approval. The full G1 UX/browser/device/accessibility checklist was not formally signed off; carry those items into the relevant feature and pilot release gates rather than describing G1 as fully passed. Do not integrate live billing until commercial decisions in BRD §20 are approved.

---

# PART A — PRODUCT, UX AND SHARED FOUNDATION

## 3. Product and decision tasks

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| PROD-T001 | Confirm first pilot vertical and target business profile | P0 | None | Written decision naming initial business type, size and operating workflow | BACKLOG |
| PROD-T002 | Confirm MVP document formats and sample documents | P1 | PROD-T001 | Approved list of image/PDF/XLSX/CSV and representative sample files | BACKLOG |
| PROD-T003 | Resolve opening-stock onboarding approach | P0 | PROD-T001 | Documented opening-stock workflow, validation and adjustment audit | BACKLOG |
| PROD-T004 | Decide tax-inclusive/exclusive display and landed-cost policy | P0 | Architecture cost model | Written calculation policy and examples | BACKLOG |
| PROD-T005 | Confirm initial languages and localization scope | P2 | PROD-T001 | Language list and formatting rules | BACKLOG |
| PROD-T006 | Decide staff privacy, consent and role policy | P0 | F5 scope | Approved access/retention rules for staff-level data | BACKLOG |
| PROD-T007 | Decide complaint channels and retention policy | P1 | F8 scope | Supported sources, retention and access policy | BACKLOG |
| PROD-T008 | Approve plan names, prices, quotas, grace and cancellation rules | P0 | Commercial review | Signed commercial decision; no prices assumed before approval | BACKLOG |
| PROD-T009 | Decide payment provider and billing/tax approach | P1 | PROD-T008 | Provider decision and compliance requirements | BACKLOG |
| PROD-T010 | Maintain product decision log and change control | P1 | None | Every unresolved decision has owner, due date and resolution | BACKLOG |

## 4. UX and clickable prototype tasks (G1)

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| UX-T001 | Review existing desktop/mobile navigation and screen inventory | P0 | Existing P1 prototype | Inventory maps every BRD workflow to a working tab/screen | IN PROGRESS |
| UX-T002 | Prototype onboarding and business setup checklist | P1 | UX-T001 | User can complete sample setup flow on web and mobile | IN PROGRESS |
| UX-T003 | Prototype upload, batch progress and document detail | P0 | UX-T001 | Image/PDF/spreadsheet sample flows and error states shown | IN PROGRESS |
| UX-T004 | Prototype extraction review with source preview and corrections | P0 | UX-T003 | Field confidence, validation errors, correction and approve/reject shown | IN PROGRESS |
| UX-T005 | Prototype product, supplier and customer master workflows | P1 | UX-T001 | Add/edit/search and ambiguous matching states represented | BACKLOG |
| UX-T006 | Prototype purchase, sales, returns and Z-report reconciliation | P0 | UX-T001 | No double count; Z-report is aggregate-only in UX copy and flow | BACKLOG |
| UX-T007 | Prototype inventory ledger, stock count and adjustments | P0 | UX-T006 | Movement history, reason and audit context shown | IN PROGRESS |
| UX-T008 | Prototype expenses, payment, receipt and allocation screens | P0 | UX-T001 | Invoice and payment clearly separated | BACKLOG |
| UX-T009 | Prototype employee/shift and complaint workflows | P1 | UX-T001 | Privacy-aware staff views and traceable complaint cases shown | BACKLOG |
| UX-T010 | Prototype all ten intelligence feature workspaces | P0 | UX-T001 | Each feature has overview, filters, evidence drill-down and actions | IN PROGRESS |
| UX-T011 | Prototype feature readiness and empty/partial states | P0 | UX-T010 | Available/Partial/Needs setup/Not enough data states are clear | IN PROGRESS |
| UX-T012 | Prototype Free Preview/Starter/Growth/Pro/Business access states | P0 | BRD §19 | Included tabs open; locked tabs show feature preview and upgrade path | IN PROGRESS |
| UX-T013 | Prototype Plan & Billing page and plan comparison | P1 | UX-T012, PROD-T008 | Sample subscription state switcher; no real payment processing | IN PROGRESS |
| UX-T014 | Prototype notifications, approvals, reports, exports and audit | P1 | UX-T001 | Core owner workflows are navigable and understandable | BACKLOG |
| UX-T015 | Test all navigation and interactive controls on desktop and mobile | P0 | UX-T002–T014 | No dead tabs, console errors or broken primary flows in supported browsers | BACKLOG |
| UX-T016 | Conduct owner walkthrough and record usability issues | P0 | UX-T015 | Findings prioritized and resolved or accepted | BACKLOG |
| UX-T017 | Obtain explicit G1 prototype approval | P0 | UX-T016 | Written owner approval recorded before production coding | BACKLOG |

## 5. Shared operational product tasks

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| CORE-T001 | Define business/workspace onboarding and profile fields | P1 | PROD-T001 | Business profile supports selected pilot workflows | BACKLOG |
| CORE-T002 | Define common data coverage and freshness indicators | P0 | Architecture metrics | Every insight exposes coverage, last update and gaps | BACKLOG |
| CORE-T003 | Define common source evidence panel and traceability links | P0 | Document model | Metric/alert can navigate to originating source record | BACKLOG |
| CORE-T004 | Define common alert lifecycle (new/acknowledged/dismissed/resolved) | P1 | UX-T010 | Lifecycle, reason and actor are auditable | BACKLOG |
| CORE-T005 | Define common export and owner data deletion flows | P0 | Security architecture | Export/deletion works independent of paid feature entitlement | BACKLOG |
| CORE-T006 | Define common notification preferences and delivery rules | P2 | UX-T014 | User can configure supported notification categories | BACKLOG |
| CORE-T007 | Define sample/demo data labelling rules | P0 | UX prototype | Sample values never appear as customer-recorded facts | BACKLOG |
| CORE-T008 | Define tenant-scoped search and filtering conventions | P1 | Architecture | All searches respect workspace authorization | BACKLOG |

---

# PART B — FULL ARCHITECTURE WORK PACKAGE (G2)

Architecture tasks cover the complete system: web, Android, API, data, security, AI/OCR, billing, operations, testing and deployment. Each design deliverable must be reviewed before implementation.

## 6. Architecture governance and system design

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| ARCH-T001 | Create architecture principles and constraints document | P0 | BRD v1.1 | Modular monolith, deterministic ledger, AI boundaries and tenant isolation documented | BACKLOG |
| ARCH-T002 | Create system context diagram | P0 | ARCH-T001 | Users, web/mobile clients, API, database, object storage, queues and providers shown | BACKLOG |
| ARCH-T003 | Create container/component architecture diagram | P0 | ARCH-T002 | Laravel modules and external adapters/boundaries documented | BACKLOG |
| ARCH-T004 | Define module boundaries and dependency rules | P0 | ARCH-T003 | Identity, Documents, Catalogue, Ledgers, Insights, Billing etc. have explicit ownership | BACKLOG |
| ARCH-T005 | Define end-to-end data flow diagrams | P0 | ARCH-T003 | Upload-to-post and posted-data-to-insight flows documented | BACKLOG |
| ARCH-T006 | Create architecture decision record (ADR) template and initial ADRs | P1 | ARCH-T001 | Decisions for stack, tenancy, storage, queues and auth recorded | BACKLOG |
| ARCH-T007 | Define environment topology (local/dev/staging/production) | P1 | ARCH-T003 | Environment separation, secrets and promotion path documented | BACKLOG |
| ARCH-T008 | Conduct architecture review and close critical findings | P0 | ARCH-T001–T007 | Review report with no unresolved critical design issue | BACKLOG |

## 7. Domain model, ERD and database architecture

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| ARCH-T009 | Define domain glossary and canonical identifiers | P0 | ARCH-T004 | Terms, IDs, currency, quantity and date conventions standardized | BACKLOG |
| ARCH-T010 | Design conceptual domain model and ERD | P0 | ARCH-T009 | All BRD entities and relationships represented | BACKLOG |
| ARCH-T011 | Design workspace, user, membership, role and permission schema | P0 | ARCH-T010 | Multi-user membership and workspace isolation supported | BACKLOG |
| ARCH-T012 | Design document, upload, extraction, review and source-file metadata schema | P0 | ARCH-T010 | Original file, versions, extraction runs and field evidence traceable | BACKLOG |
| ARCH-T013 | Design product, alias, unit, pack and conversion schema | P0 | ARCH-T010 | Conversion factors require explicit confirmation and audit | BACKLOG |
| ARCH-T014 | Design supplier, supplier-product and price-history schema | P1 | ARCH-T013 | Supplier comparison retains normalized units and source references | BACKLOG |
| ARCH-T015 | Design customer and identity-resolution schema | P1 | ARCH-T010 | Stable IDs, aliases and review of ambiguous matches supported | BACKLOG |
| ARCH-T016 | Design purchase, purchase-line and purchase-return schema | P0 | ARCH-T013, ARCH-T014 | Posted purchase records and reversals are traceable | BACKLOG |
| ARCH-T017 | Design sale, sale-line and sales-return schema | P0 | ARCH-T013, ARCH-T015 | Item-level sale lines and returns are traceable | BACKLOG |
| ARCH-T018 | Design inventory movement, stock count and cost-layer/snapshot schema | P0 | ARCH-T016, ARCH-T017 | Immutable movement history and weighted-average cost snapshots supported | BACKLOG |
| ARCH-T019 | Define ledger invariants and transaction boundaries | P0 | ARCH-T016–T018 | No negative/duplicate posting outside explicit policy; reversals are auditable | BACKLOG |
| ARCH-T020 | Design expense, category and budget schema | P1 | ARCH-T010 | Expense corrections and duplicate candidates supported | BACKLOG |
| ARCH-T021 | Design payment, receipt, bank transaction and allocation schema | P0 | ARCH-T010 | Invoice, payment and allocation are distinct entities | BACKLOG |
| ARCH-T022 | Design employee, shift, task and attribution schema | P1 | ARCH-T010 | Hours, role and attribution provenance explicit | BACKLOG |
| ARCH-T023 | Design complaint, feedback, tag and resolution schema | P1 | ARCH-T010 | Each classification links to original case | BACKLOG |
| ARCH-T024 | Design insight, metric snapshot, alert and recommendation schema | P0 | ARCH-T010 | Versioned calculations and source evidence retained | BACKLOG |
| ARCH-T025 | Design plan, plan-version, feature, entitlement and usage schema | P1 | BRD §19 | Feature access and plan changes are data-driven and auditable | BACKLOG |
| ARCH-T026 | Design subscription, payment-event, invoice and webhook audit schema | P1 | ARCH-T025, PROD-T008 | Idempotent payment events and subscription lifecycle represented | BACKLOG |
| ARCH-T027 | Define MySQL indexes, uniqueness, FK and partitioning strategy | P0 | ARCH-T010–T026 | Query patterns and data integrity constraints documented | BACKLOG |
| ARCH-T028 | Define money, decimal precision, timezone, date and unit conventions | P0 | ARCH-T009 | No float arithmetic for money; currency and timezone policy explicit | BACKLOG |
| ARCH-T029 | Define migration, seed, rollback and data-versioning strategy | P0 | ARCH-T027 | Repeatable migrations and safe rollback/forward-fix policy documented |
| ARCH-T030 | Review ERD and schema with independent QA | P0 | ARCH-T010–T029 | Review comments resolved; schema baseline approved | BACKLOG |

## 8. API, client and integration architecture

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| ARCH-T031 | Define REST API conventions and versioning policy | P0 | ARCH-T004 | Naming, pagination, filtering, sorting and versioning documented | BACKLOG |
| ARCH-T032 | Define standard API response and error envelope | P1 | ARCH-T031 | Validation, auth, conflict, quota and server errors consistent | BACKLOG |
| ARCH-T033 | Define authentication, token/session and refresh strategy | P0 | ARCH-T011 | Web and Flutter auth lifecycle and revocation documented | BACKLOG |
| ARCH-T034 | Define authorization policy and server-side entitlement middleware | P0 | ARCH-T011, ARCH-T025 | Workspace role and feature entitlement checked server-side | BACKLOG |
| ARCH-T035 | Create API endpoint inventory and OpenAPI specification | P0 | ARCH-T031–T034, ERD | Contracts cover all operational and feature modules | BACKLOG |
| ARCH-T036 | Define upload presign/stream, chunking and file lifecycle API | P0 | ARCH-T012, ARCH-T040 | Large files, retries and secure download supported | BACKLOG |
| ARCH-T037 | Define asynchronous job status, polling and callback contracts | P1 | ARCH-T041 | Client can display progress, retry and actionable failures | BACKLOG |
| ARCH-T038 | Define web API client, state and error-handling architecture | P1 | UX approval, ARCH-T035 | Typed client and auth/error patterns documented | BACKLOG |
| ARCH-T039 | Define Flutter API client, offline/poor-network and local-cache approach | P1 | UX approval, ARCH-T035 | Safe retry and conflict behaviour documented; no client ledger authority | BACKLOG |
| ARCH-T040 | Design object storage, encryption, signed access and retention | P0 | ARCH-T012 | Private tenant-scoped source file storage and lifecycle defined | BACKLOG |
| ARCH-T041 | Design queue, worker, retry, idempotency and dead-letter strategy | P0 | ARCH-T012, ARCH-T036 | Jobs safe to retry; failed jobs observable and recoverable | BACKLOG |
| ARCH-T042 | Define OCR/AI provider adapter interfaces and provider-neutral schemas | P0 | ARCH-T012, ARCH-T041 | Provider can be changed without altering domain logic | BACKLOG |
| ARCH-T043 | Define payment-provider adapter and verified webhook contract | P1 | ARCH-T026, PROD-T009 | No client redirect alone can grant access | BACKLOG |
| ARCH-T044 | Define import/export formats and compatibility/version policy | P1 | ARCH-T035 | Templates and exports documented and tenant-safe | BACKLOG |
| ARCH-T045 | Review API contracts with web, mobile and QA perspectives | P0 | ARCH-T035–T044 | Contract review passed; breaking changes versioned | BACKLOG |

## 9. Security, privacy and compliance architecture

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| ARCH-T046 | Complete threat model and trust-boundary diagram | P0 | ARCH-T002, ARCH-T003 | Threats, abuse cases, mitigations and residual risks recorded | BACKLOG |
| ARCH-T047 | Define tenant isolation strategy at DB, API, queue, cache and storage layers | P0 | ARCH-T011, ARCH-T040, ARCH-T041 | Cross-tenant access paths explicitly blocked and testable | BACKLOG |
| ARCH-T048 | Define role-based access matrix for owner, manager, staff and support | P0 | ARCH-T011, PROD-T006 | Sensitive staff/customer data and admin operations least-privileged | BACKLOG |
| ARCH-T049 | Define encryption, key management and secret rotation | P0 | ARCH-T007, ARCH-T040 | Secrets not committed; key lifecycle and transport encryption documented | BACKLOG |
| ARCH-T050 | Define audit event taxonomy and tamper-resistance expectations | P0 | ARCH-T019, ARCH-T024 | Corrections, posting, exports, access and plan changes auditable | BACKLOG |
| ARCH-T051 | Define privacy, consent, retention and deletion policy | P0 | PROD-T006, PROD-T007 | Personal data handling and deletion exceptions documented | BACKLOG |
| ARCH-T052 | Define secure upload validation and malicious-file handling | P0 | ARCH-T036, ARCH-T040 | MIME/signature, size, parser isolation and malware scanning strategy | BACKLOG |
| ARCH-T053 | Define AI privacy, prompt-injection and data-exfiltration controls | P0 | ARCH-T042, ARCH-T046 | AI receives minimum authorized context; outputs schema-validated | BACKLOG |
| ARCH-T054 | Define abuse prevention, rate limits, quotas and usage metering | P1 | ARCH-T025, ARCH-T041 | Per-tenant limits checked before costly work starts | BACKLOG |
| ARCH-T055 | Conduct independent security/privacy architecture review | P0 | ARCH-T046–T054 | Critical/high findings resolved or formally risk-accepted | BACKLOG |

## 10. Calculation, AI and analytics architecture

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| ARCH-T056 | Define deterministic calculation service boundaries | P0 | ARCH-T004, ARCH-T019 | Money, tax, quantity, COGS and metrics never rely on LLM arithmetic | BACKLOG |
| ARCH-T057 | Define weighted-average cost and return/reversal calculation policy | P0 | ARCH-T018, ARCH-T028 | Worked examples cover purchases, sales, returns and adjustments | BACKLOG |
| ARCH-T058 | Define metric registry with formula, version, period and denominator | P0 | ARCH-T024, ARCH-T056 | Each KPI has reproducible formula and testable version | BACKLOG |
| ARCH-T059 | Define data-readiness/abstention contract for every feature | P0 | ARCH-T058 | Available/Partial/Needs setup/Not enough data rules documented | BACKLOG |
| ARCH-T060 | Define anomaly/rule engine and evidence generation pattern | P1 | ARCH-T024, ARCH-T056 | Alerts carry rule version, inputs, confidence and source links | BACKLOG |
| ARCH-T061 | Define AI explanation and grounded retrieval architecture | P1 | ARCH-T042, ARCH-T053, ARCH-T058 | AI explains approved calculations; cannot invent financial values | BACKLOG |
| ARCH-T062 | Define prompt/version/evaluation and model-provider governance | P1 | ARCH-T061 | Model changes evaluated; logs avoid unnecessary sensitive data | BACKLOG |
| ARCH-T063 | Define analytics freshness, caching and recomputation strategy | P1 | ARCH-T058, ARCH-T041 | Recalculation is reproducible and stale data visibly labelled | BACKLOG |
| ARCH-T064 | Define recommendation safety and owner approval boundaries | P0 | ARCH-T060, ARCH-T061 | No purchase/payment/price/staff action occurs autonomously | BACKLOG |

## 11. Reliability, performance and operations architecture

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| ARCH-T065 | Define pilot workload and capacity assumptions | P1 | PROD-T001 | Expected tenants, users, docs/pages, concurrency and growth documented | BACKLOG |
| ARCH-T066 | Define performance and availability targets | P1 | ARCH-T065 | Measurable API, upload, job and dashboard targets agreed | BACKLOG |
| ARCH-T067 | Define observability: logs, metrics, traces and alerting | P0 | ARCH-T007, ARCH-T041 | Correlation IDs and tenant-safe diagnostics documented | BACKLOG |
| ARCH-T068 | Define backup, restore, RPO and RTO strategy | P0 | ARCH-T027, ARCH-T040 | Backup schedule, encryption and restore drill documented | BACKLOG |
| ARCH-T069 | Define deployment, rollback and database migration release strategy | P0 | ARCH-T007, ARCH-T029 | Safe release and rollback/forward-fix steps documented | BACKLOG |
| ARCH-T070 | Define disaster recovery and incident response runbooks | P1 | ARCH-T067, ARCH-T068 | Owners, escalation and recovery steps documented | BACKLOG |
| ARCH-T071 | Define cost budgets and usage telemetry for OCR/AI/storage | P1 | ARCH-T042, ARCH-T054, ARCH-T065 | Cost per tenant/document/feature can be measured and bounded | BACKLOG |
| ARCH-T072 | Define accessibility, browser and Android device support matrix | P1 | UX approval, ARCH-T065 | Supported clients and accessibility checks documented | BACKLOG |
| ARCH-T073 | Produce architecture pack and obtain G2 approval | P0 | ARCH-T001–T072 | Diagrams, ERD, API, security, ops and review sign-offs complete | BACKLOG |

---

# PART C — PLATFORM AND SHARED ENGINEERING

## 12. Platform foundation tasks (P3)

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| PLAT-T001 | Initialize Laravel API application in `services/api` | P0 | G1, G2 | PHP 8.3+, Laravel app boots with health endpoint | DONE — Laravel 12/PHP 8.3 health endpoints; CI run 47876562886 passed |
| PLAT-T002 | Configure MySQL 8 connection and migration workflow | P0 | PLAT-T001, ARCH-T029 | Fresh database migrates cleanly from empty state | DONE — MySQL 8 fresh, rollback (2 migrations) and forward migration passed in CI run 47876562886 |
| PLAT-T003 | Add Docker Compose local development stack | P1 | ARCH-T007 | API, MySQL and worker start with documented commands | DONE — API CI run #112 passed Compose config validation, container image build, API+MySQL+worker startup, readiness and CORS checks; stack cleanup passed. Evidence: run 47887355561. |
| PLAT-T004 | Initialize React + Vite web app in `apps/web` | P1 | G1, G2 | Web app builds and connects to API health endpoint | DONE — strict TypeScript production build passed client workflow run #20; API health/readiness and CORS checks passed API run #112. Evidence: runs 47985307789 (web job) and 47887355561. |
| PLAT-T005 | Initialize Flutter app in `apps/mobile` | P1 | G1, G2 | Android debug build runs on supported emulator/device | DONE — client run #39 passed Flutter analysis/tests, Android debug APK build, Docker/KVM and ADB setup, emulator boot, app installation/launch and integration smoke. Owner's separate manual app walkthrough remains pending. |
| PLAT-T006 | Implement authentication and session revocation | P0 | PLAT-T001, ARCH-T033 | Login/logout/token expiry and revocation tests pass | DONE — encrypted email, password hashes, token sessions, expiry/logout/per-session revocation; CI run 47876562886 passed |
| PLAT-T007 | Implement workspace membership, owner role assignment and tenant scoping | P0 | PLAT-T002, ARCH-T047 | Cross-tenant API and query tests pass | DONE — workspace creation/membership, active-workspace guard and tenant-scoped business query; CI run 47876562886 passed. Full role-permission matrix remains ARCH-T048 |
| PLAT-T008 | Implement audit event foundation | P0 | PLAT-T002, ARCH-T050 | Critical mutations create attributable audit events | DONE — identity, session and workspace creation events; sensitive metadata redaction; CI run 47876562886 passed |
| PLAT-T009 | Implement API conventions, validation and error envelope | P1 | ARCH-T032, PLAT-T001 | Contract tests verify consistent responses | DONE — standard error envelopes and validation/404 contract tests pass in API workflow run 109 (17 tests, 97 assertions). |
| PLAT-T010 | Implement feature entitlement service with mock plan provider | P1 | ARCH-T025, ARCH-T034 | Entitled/locked access enforced in API; no live billing | DONE — server-side fail-closed workspace entitlements, active/disabled/expired/unknown checks and locked-feature middleware tests pass in API workflow run 109. Manual entitlements only; no billing integration. |
| PLAT-T011 | Set up CI for lint, static analysis, tests and builds | P1 | PLAT-T001, PLAT-T004, PLAT-T005 | Main-branch pushes run required quality checks | DONE — API workflow run #125 (`48046980159`) completed successfully: full PHPStan across API app/routes, PHP syntax, Pint, PHPUnit (21 tests), MySQL migration smoke, API Docker image build, Docker Compose API readiness/CORS and cleanup all passed. Client workflow run #39 (`48046344182`) completed successfully: web API contract tests and strict TypeScript/Vite production build; Flutter analysis/tests; Android debug APK build; Docker/KVM, ADB setup, Docker emulator boot, app installation/launch and integration smoke all passed. Both workflows are green. Owner's manual app walkthrough remains separate. |
| PLAT-T012 | Implement secure object storage adapter | P0 | ARCH-T040 | Files private by default and tenant authorization enforced | DONE — Implemented private local storage, workspace-scoped metadata and authenticated upload/download, 20 MiB/MIME allowlist validation, UUID paths, audit events and cross-tenant/business ownership denial tests. API run #125 (`48046980159`) passed all 21 PHPUnit tests, MySQL migration smoke, Docker image build and Compose readiness/CORS. Scope is the local private-disk adapter; production S3/KMS deployment, malware scanning/quarantine and retention/deletion lifecycle remain explicit production hardening gates, not silently included in this task. |
| PLAT-T013 | Implement queue worker, retry and failed-job monitoring | P0 | ARCH-T041 | Retry is safe and failed jobs visible to operators | DONE — Database queue worker configured with after-commit dispatch, 3 attempts, backoff, timeout, retry window, memory ceiling and worker recycling. Failed-job persistence is tested; `profitlens:queue-health` reports aggregate pending/oldest/failed counts without payload exposure and signals unhealthy conditions; operator runbook added. API run #125 (`48046980159`) passed PHPStan, syntax, Pint, all 21 PHPUnit tests (including failure/health path), MySQL migration smoke, API image build and Compose API readiness/CORS. Transactional outbox/inbox, provider idempotency, external alert delivery and production worker supervision remain broader reliability/release enhancements beyond this implemented task. |
| PLAT-T014 | Implement shared web/mobile API clients and auth handling | P1 | PLAT-T004, PLAT-T005, ARCH-T038, ARCH-T039 | Both clients use documented API contracts | DONE — Web Vitest and Flutter HTTP-client tests cover register/login, bearer auth, user/workspace/business/feature context, session list/revoke/logout, 401 cleanup and local expiry. Web keeps bearer token memory-only; Android stores token and expiry in secure storage; both fail closed on expiry and clear session on 401. Client run #39 (`48046344182`) web contract tests/build and Flutter analyze/tests passed. Backend auth/session expiry/revocation and tenant tests are covered by Laravel feature suite. No refresh-token endpoint is implemented; expired sessions require sign-in. |

## 13. Document ingestion and review tasks (P4)

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| ING-T001 | Implement upload API and file metadata lifecycle | P0 | PLAT-T012, PLAT-T007 | Secure tenant-scoped file upload plus business-document intake lifecycle, review states and audit | IN PROGRESS — secure upload/list/download, business-document intake/list/detail/review/reject/approve, SHA-256 deduplication and immutable revision snapshots for intake/extraction/review/reject/record transitions. New revision-history API, web revision-history display and regression test added; CI evidence pending. |
| ING-T002 | Implement image/PDF/spreadsheet validation and safe parsing | P0 | ING-T001 | Invalid, oversized and malformed files rejected safely | IN PROGRESS — deterministic CSV and XLSX invoice-row parsers added with header aliases, strict numeric parsing, bounded archive expansion/row/column counts and source-row references. PDF/image and legacy XLS extraction are routed through the configured provider; malformed-format fuzzing remains. |
| ING-T003 | Implement duplicate document fingerprinting | P0 | ING-T001 | Re-upload does not create duplicate posted records | IN PROGRESS — workspace/business SHA-256 fingerprint prevents duplicate intake; unique-key race is recovered by returning the existing record; supplier+invoice duplicate candidates are flagged during review. Duplicate candidates now retain duplicate_of_id and are blocked from approval; broader invoice normalization and concurrency load tests remain. |
| ING-T004 | Implement OCR/extraction provider adapter | P1 | ARCH-T042, PLAT-T013 | Provider output maps to provider-neutral extraction schema | IN PROGRESS — provider-neutral HTTPS HTTP adapter, bearer-token configuration, invoice.v1 schema validation and unverified extraction persistence added. Actual provider endpoint/credentials and owner data-processing approval are pending. |
| ING-T005 | Implement field confidence and source-coordinate references | P1 | ING-T004 | Extracted values link to source page/region when available | IN PROGRESS — provider contract and persistence support field_confidence and source_references; web evidence panel and Android extraction action added. Web PDF/image original-source preview is added; mobile original-source preview and visual coordinate overlays remain pending. |
| ING-T006 | Implement deterministic totals, tax and arithmetic validation | P0 | ING-T004, ARCH-T056 | Mismatched totals are flagged, never silently accepted | IN PROGRESS — Brick\Math BigDecimal with explicit HALF_UP 2-decimal rounding validates line extensions, subtotal, tax sum and grand total; currency-specific tax-inclusive/exclusive policy and tax jurisdiction rules remain. |
| ING-T007 | Implement review/correction queue and approval workflow | P0 | ING-T005, ING-T006 | Owner can correct fields and approve/reject with audit trail | IN PROGRESS — tenant-scoped document list/detail, editable header/lines, validation feedback, reject and approval endpoints with audit events added; web and Android manual-review UIs, explicit extraction action, confidence/source-reference evidence and audit activity history added. Web original-source PDF/image preview and audit activity history are added; mobile inline source preview and visual coordinate overlays remain pending. |
| ING-T008 | Implement idempotent posting orchestration | P0 | ING-T007, ledger schema | Repeated approve/retry cannot post twice | IN PROGRESS — approval transaction creates one immutable business_document_record per source document and returns the existing record on retry. This is a reviewed source-document record only; inventory/financial ledger posting is not implemented yet. |
| ING-T009 | Test multi-page, low-quality, duplicate and malformed document cases | P0 | ING-T001–T008 | Test evidence covers supported file classes and failure cases | IN PROGRESS — workflow tests cover review/approval idempotency, arithmetic mismatch, same-file fingerprint, CSV/XLSX extraction, unverified extraction, history tenant isolation, preview MIME/access and immutable intake/review/record revision snapshots. New revision test awaits CI; OCR quality, multi-page, malformed-format fuzzing and high-concurrency tests remain pending. |

## 14. Trusted operational ledger tasks (P5)

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| LED-T001 | Implement product catalogue, aliases and unit master | P0 | PLAT-T002, ING-T007 | Ambiguous product matches require confirmation | IN PROGRESS |
| LED-T002 | Implement confirmed pack/unit conversion service | P0 | LED-T001 | No silent conversion without confirmed factor | BACKLOG |
| LED-T003 | Implement supplier master and supplier-product mapping | P1 | LED-T001 | Supplier product links are reviewable and auditable | BACKLOG |
| LED-T004 | Implement customer master and stable identity review | P1 | PLAT-T002 | Ambiguous identities are not auto-merged | BACKLOG |
| LED-T005 | Implement purchase and purchase-line posting | P0 | LED-T001–T003, ING-T008 | Posted purchase increases stock once with source link | BACKLOG |
| LED-T006 | Implement purchase returns and reversals | P1 | LED-T005 | Return reverses appropriate quantity/cost with audit trail | BACKLOG |
| LED-T007 | Implement itemised sales and sales-line posting | P0 | LED-T001, LED-T004, ING-T008 | Posted sale reduces stock once | BACKLOG |
| LED-T008 | Implement sales returns | P1 | LED-T007 | Return movement and cost treatment are reproducible | BACKLOG |
| LED-T009 | Implement inventory movement ledger | P0 | LED-T005–T008 | Opening, purchase, sale, return, damage and adjustment movements traceable | BACKLOG |
| LED-T010 | Implement stock count and controlled adjustments | P1 | LED-T009 | Count variance requires reason and audit event | BACKLOG |
| LED-T011 | Implement weighted-average cost snapshots | P0 | LED-T009, ARCH-T057 | COGS reproducible from posted movement history | IN PROGRESS — receipt/fulfilment/return cost snapshots implemented; MySQL ledger/reversal QA pending |
| LED-T012 | Implement expense records, categories and budgets | P1 | ING-T008 | Expense records and corrections auditable | BACKLOG |
| LED-T013 | Implement daily Z-report aggregate reconciliation | P0 | LED-T007 | Z totals reconcile; never create item-level stock movements | BACKLOG |
| LED-T014 | Implement explicit receipts, payments and bank/cashbook imports | P0 | ARCH-T021 | Invoice does not create a cash transaction | BACKLOG |
| LED-T015 | Implement payment allocation and reconciliation review | P0 | LED-T014 | Partial/multiple allocations reconcile without duplicate cash totals | BACKLOG |
| LED-T016 | Implement employee, shift and task records with access control | P1 | PLAT-T007, ARCH-T022 | Attribution is explicit; role restrictions tested | BACKLOG |
| LED-T017 | Implement complaint/feedback intake and resolution records | P1 | PLAT-T007, ARCH-T023 | Each case has source, status, owner and audit history | BACKLOG |
| LED-T018 | Run ledger invariants, reversals, concurrency and reconciliation QA | P0 | LED-T001–T017 | Golden datasets and concurrency tests pass | BACKLOG |

---

# PART D — TEN FEATURE WORK PACKAGES

## 15. F1 — AI Profit Leakage Detector

**Feature key:** `profit_leakage`  
**Minimum proposed plan:** Growth  
**Dependencies:** Shared platform only. F1 owns its evidence observations and alert lifecycle; manual entry/CSV import is the standalone path. Sales, purchase, inventory and expense features may provide optional adapters only.  
**Planned phase:** P6

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| F1-T001 | Finalize leakage taxonomy and supported alert types | P1 | ARCH-T058 | Margin erosion, cost increase, discount, returns, wastage and stock variance defined | BACKLOG |
| F1-T002 | Define eligibility and data coverage rules per alert type | P0 | F1-T001, ARCH-T059 | Unsupported alerts suppressed or explicitly qualified | BACKLOG |
| F1-T003 | Implement product/category margin deterioration rules over F1-owned observations | P1 | F1-T001, F1-T002 | Period comparison reconciles to ledger data | BACKLOG |
| F1-T004 | Implement supplier cost increase and selling-price mismatch rules over F1-owned observations | P1 | F1-T001, F1-T002 | Alert links affected products and source invoices | BACKLOG |
| F1-T005 | Implement discount, returns, wastage and adjustment anomaly rules over F1-owned observations | P1 | F1-T001, F1-T002 | Each alert distinguishes recorded fact from anomaly | BACKLOG |
| F1-T006 | Rank alerts by impact, urgency and confidence | P1 | F1-T003–T005 | Ranking formula is documented and deterministic | BACKLOG |
| F1-T007 | Build leakage dashboard, filters and evidence drill-down | P1 | F1-T006 | Owner can inspect calculation and source documents | BACKLOG |
| F1-T008 | Implement acknowledge, dismiss-with-reason and resolve workflow | P1 | CORE-T004 | Status changes are auditable | BACKLOG |
| F1-T009 | Test false-positive, missing-cost and incomplete-stock scenarios | P0 | F1-T002–T008 | No anomaly is labelled as proof of theft/fraud or unsupported loss | BACKLOG |

## 16. F2 — Supplier Price Intelligence

**Feature key:** `supplier_intelligence`  
**Minimum proposed plan:** Starter  
**Dependencies:** Shared platform only. F2 owns supplier/product price observations and matching decisions; manual entry/CSV import is standalone. Purchase/document features are optional adapters.  
**Planned phase:** P6

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| F2-T001 | Define comparable price basis (unit, pack, tax, discount, freight) | P0 | Shared platform only | Normalization policy and examples approved | IN PROGRESS |
| F2-T002 | Build supplier-product purchase price history | P1 | F2-T001 | History includes quantity, date and source invoice | IN PROGRESS |
| F2-T003 | Implement normalized supplier price comparison | P0 | F2-T001, F2-T002 | Only confirmed comparable products/units are ranked | IN PROGRESS |
| F2-T004 | Detect supplier price changes and outliers | P1 | F2-T002 | Percentage and absolute movement are reproducible | IN PROGRESS |
| F2-T005 | Build supplier comparison dashboard and trend views | P1 | F2-T003, F2-T004 | Owner can filter by product, supplier and period | IN PROGRESS |
| F2-T006 | Add supplier notes, review and follow-up status | P2 | F2-T005 | Notes and status changes are auditable | BACKLOG |
| F2-T007 | Test pack-size, tax, discount and product-matching edge cases | P0 | F2-T001–T006 | Non-comparable lines are clearly excluded, not falsely ranked | IN PROGRESS |

## 17. F3 — Customer Retention Analysis

**Feature key:** `customer_retention`  
**Minimum proposed plan:** Growth  
**Dependencies:** Shared platform only. F3 owns customer identities/aliases, purchase observations and retention records; manual entry/CSV import is standalone. Sales features are optional adapters.  
**Planned phase:** P7  
**Specification:** `docs/F8_CUSTOMER_COMPLAINT_ANALYSIS.md` — standalone F8-owned case data, manual/CSV intake, privacy, classification and evidence rules.

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| F3-T001 | Define active, new, repeat and lapsed customer metrics | P1 | ARCH-T058 | Metric windows, thresholds and denominators documented | BACKLOG |
| F3-T002 | Define stable customer identity and anonymous-sale treatment | P0 | F3-T001 | Anonymous bills excluded from customer-level retention | BACKLOG |
| F3-T003 | Implement recency, frequency and repeat-purchase metrics | P1 | F3-T001, F3-T002 | Metrics reproduce from eligible posted sales | BACKLOG |
| F3-T004 | Implement cohort and retention trend analysis | P2 | F3-T003 | Cohorts use explicit period and stable identity | BACKLOG |
| F3-T005 | Build retention dashboard and authorized customer drill-down | P1 | F3-T003, ARCH-T048 | Access is permission-checked and privacy-aware | BACKLOG |
| F3-T006 | Implement customer inactivity/change alerts | P2 | F3-T003 | Alerts show period, evidence and data coverage | BACKLOG |
| F3-T007 | Test anonymous bills, duplicate identities, returns and sparse history | P0 | F3-T001–T006 | No identity is inferred from weak name/phone similarity | BACKLOG |

## 18. F4 — Cash-Flow Analysis

**Feature key:** `cash_flow`  
**Minimum proposed plan:** Growth  
**Dependencies:** Shared platform only. F4 owns cash/bank accounts, movements, allocations and opening balances; manual entry/CSV import is standalone. Invoice/payment features are optional adapters.  
**Planned phase:** P6

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| F4-T001 | Define cash/bank account, cash movement and balance rules | P0 | ARCH-T021 | Opening balance and transaction semantics documented | BACKLOG |
| F4-T002 | Define receivable/payable ageing eligibility and completeness rules | P1 | F4-T001 | Incomplete due-date/payment coverage is disclosed | BACKLOG |
| F4-T003 | Implement actual inflow/outflow summaries from F4-owned posted movements | P0 | F4-T001 | Totals derive only from explicit cash/bank records | BACKLOG |
| F4-T004 | Implement receivable/payable ageing views | P1 | F4-T002 | Partial allocations and overdue logic tested | BACKLOG |
| F4-T005 | Implement short-term cash outlook with labelled assumptions | P2 | F4-T003, F4-T004 | Forecast is separate from actuals and assumptions visible | BACKLOG |
| F4-T006 | Build cash-flow dashboard and reconciliation drill-down | P1 | F4-T003–T005 | Every amount links to transaction/source | BACKLOG |
| F4-T007 | Test invoice-only, partial payment, duplicate bank line and unmatched cases | P0 | F4-T001–T006 | Invoice-only data never fabricates cash inflow/outflow | BACKLOG |

## 19. F5 — Employee Productivity Analysis

**Feature key:** `employee_productivity`  
**Minimum proposed plan:** Business  
**Dependencies:** Shared platform only. F5 owns staff profiles, roles, shifts, hours and task records; manual entry/CSV import is standalone. Sales attribution is an optional adapter.  
**Planned phase:** P7

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| F5-T001 | Define approved productivity measures by role and task | P0 | ARCH-T051 | Transparent measures and excluded interpretations documented | BACKLOG |
| F5-T002 | Define consent, access, retention and employee visibility policy | P0 | ARCH-T051 | Policy approved before individual-level feature release | BACKLOG |
| F5-T003 | Implement normalized hours, attendance and task metrics from F5-owned records | P1 | F5-T001, F5-T002 | Denominator, role and shift context shown | BACKLOG |
| F5-T004 | Implement attributed sales/service metrics where reliable; omit when optional sales adapter is absent | P1 | F5-T001, F5-T002 | Anonymous transactions are not assigned to employees | BACKLOG |
| F5-T005 | Build team/role-first productivity dashboard | P1 | F5-T003, F5-T004 | Team/role views precede individual drill-down | BACKLOG |
| F5-T006 | Enforce manager/owner permissions and sensitive data masking | P0 | ARCH-T048 | Unauthorized roles cannot access individual-level reports | BACKLOG |
| F5-T007 | Test missing shifts, unequal hours, role differences and attribution gaps | P0 | F5-T001–T006 | No opaque AI score or unsupported staff ranking is shown | BACKLOG |

## 20. F6 — Product Profitability Analysis

**Feature key:** `product_profitability_analysis`  
**Minimum proposed plan:** Starter  
**Dependencies:** Shared platform only. F6 owns its reportable sales, return and cost evidence snapshots; manual entry/CSV import is standalone. Inventory/sales ledgers are optional adapters, not required entitlements.  
**Planned phase:** P6 — first feature release

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| F6-T001 | Define gross sales, net sales, COGS, gross profit and margin formulas | P0 | ARCH-T056–T058 | Formula specification covers discounts, taxes and returns | DONE — decimal-only formulas; line/subtotal amounts are pre-tax, tax is separate, returns reduce net sales and reverse original COGS |
| F6-T002 | Define minimum cost-coverage threshold and display labels | P0 | ARCH-T059 | Known/estimated/unavailable COGS clearly distinguished | DONE — 95% verified-quantity threshold, explicit PARTIAL/NOT_ENOUGH_DATA states and profit abstention |
| F6-T003 | Implement product/category profitability calculations from F6-owned evidence snapshots | P0 | F6-T001, F6-T002 | Totals reconcile to posted sales and cost snapshots | DONE — product and business-scoped category totals; historical weighted-average cost uses movements available on fulfilment date |
| F6-T004 | Implement period trends and contribution ranking | P1 | F6-T003 | Filters and rankings use consistent periods/denominators | DONE — period filters, monthly trend, gross-profit ranking and contribution share |
| F6-T005 | Build profitability dashboard and source drill-down | P1 | F6-T003, F6-T004 | Product, category and transaction evidence accessible | DONE — web dashboard, category assignment, category summary and fulfilment/transaction source references |
| F6-T006 | Implement cost coverage and missing-data warnings | P0 | F6-T002, F6-T005 | Inadequate cost coverage suppresses misleading profit output | DONE — per-product/business/month coverage, quantity evidence and readiness warnings |
| F6-T007 | Test returns, discounts, tax policy, zero/negative margin and cost changes | P0 | F6-T001–T006 | Gross profit is never mislabeled as net profit | DONE — tax-exclusive discount/tax golden test, late return, zero/negative margin, dated cost changes, category uniqueness, date bounds and MySQL integration pass |

> **Independence acceptance gate (F1–F7):** Every feature owns its APIs, business logic, workflows and required domain data; each has a separate server-enforced feature entitlement. Each feature must work with only shared platform services and its own entitlement, including its own manual-entry/CSV import fallback where source data is needed. Other paid features may be connected only through optional adapters. Missing/disabled adapters must not block the feature. Bundles grant multiple independent entitlements and confer discounts only; they do not create technical dependencies. Acceptance tests must run each feature with every other paid feature disabled and verify that disabling one feature leaves all others operational.

## 21. F7 — Expense Leak Detector

**Feature key:** `expense_leak_detector`  
**Minimum proposed plan:** Starter basic; Growth advanced  
**Dependencies:** F7-owned expense ledger with manual entry, vendor/category/date/amount/currency, owner correction, posted-state filtering and auditable alert actions. F7 does not depend on F1–F6; CSV and optional source adapters can be added without changing this standalone contract.  
**Planned phase:** P6

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| F7-T001 | Implement F7-owned expense ledger, categories and owner correction workflow | P1 | Shared platform identity/business scope only | Manual expense entry, categories, filters and audited corrections work standalone | DONE — independent manual ledger, 14 categories, server-scoped correction API and audit event |
| F7-T002 | Implement possible duplicate expense detection | P0 | F7-T001 | Candidate duplicates require owner review; no auto-deletion | DONE — exact amount/currency plus matching reference or normalized vendor within 3 days; candidate-only evidence, no auto-delete |
| F7-T003 | Implement vendor/category spend-spike rules | P1 | F7-T001 | Comparable periods and minimum data volume enforced | DONE — completed 30-day windows, minimum 3 observations per window, 25% and 500 currency-unit thresholds, comparable annual seasonality suppression |
| F7-T004 | Implement recurring expense change detection | P2 | F7-T001 | Frequency/amount change shown with evidence | DONE — four comparable observations, 6–35 day median cadence, prior-three median baseline, materiality thresholds and source IDs |
| F7-T005 | Build expense insights dashboard and evidence drill-down | P1 | F7-T001–T004 | Owner can inspect source records and acknowledge alerts | DONE — responsive web dashboard, summary cards, evidence details, source expense IDs and review actions |
| F7-T006 | Implement independent F7 entitlement behaviour and optional bundle mapping | P1 | F7-T001 | API and UI enforce F7 access server-side; other feature entitlements are irrelevant | DONE — server middleware protects every F7 endpoint; UI checks F7 entitlement; no F1–F6 entitlement required |
| F7-T007 | Test standalone operation, false duplicate, seasonal spend, category correction and missing history | P0 | F7-T001–T006 | F7 works with all other paid features disabled; flags are advisory and never assert fraud | DONE — SQLite feature suite and MySQL integration suite cover entitlement, duplicate candidates, seasonal suppression, spend spikes, recurring changes, correction, alert actions and cross-workspace isolation |

## 22. F8 — Customer Complaint Analysis

**Feature key:** `complaint_analysis`  
**Minimum proposed plan:** Business  
**Dependencies:** Entered/imported complaint or feedback records with source and status.  
**Planned phase:** P7

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| F8-T001 | Define complaint channels, categories, severity and resolution states | P1 | PROD-T007, LED-T017 | Taxonomy and lifecycle approved; standalone F8 data contract documented in `docs/F8_CUSTOMER_COMPLAINT_ANALYSIS.md` | IN PROGRESS |
| F8-T002 | Implement complaint classification adapter and confidence thresholds | P1 | ARCH-T042, LED-T017 | Low-confidence classification goes to human review | BACKLOG |
| F8-T003 | Implement recurring theme and trend analysis | P1 | F8-T001, F8-T002 | Themes trace to original cases and time window | BACKLOG |
| F8-T004 | Implement resolution-time and status metrics | P1 | LED-T017 | Metrics use recorded timestamps and disclosed denominator | BACKLOG |
| F8-T005 | Build complaint dashboard, case drill-down and resolution workflow | P1 | F8-T003, F8-T004 | Owner can inspect, correct and resolve cases | BACKLOG |
| F8-T006 | Implement sensitive-text access and retention controls | P0 | ARCH-T048, ARCH-T051 | Authorized roles only; retention policy enforced | BACKLOG |
| F8-T007 | Test duplicates, sarcasm/ambiguity, missing source and low-confidence cases | P0 | F8-T001–T006 | No unsupported sentiment or root-cause claim | BACKLOG |

## 23. F9 — Smart Purchasing Assistant

**Feature key:** `smart_purchasing`  
**Minimum proposed plan:** Growth  
**Dependencies:** Reliable stock ledger, itemised sales velocity, inbound quantities, lead time, MOQ/pack constraints and safety stock.  
**Planned phase:** P8

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| F9-T001 | Define standalone planning inputs, configurable parameters, formulas and readiness rules | P0 | PROD-T001 | F9-owned manual/CSV data contract, units, lead time, review period, safety stock, MOQ, freshness and abstention rules documented in `docs/F9_SMART_PURCHASING_ASSISTANT.md` | IN PROGRESS |
| F9-T002 | Implement F9-owned item-level demand/velocity observations and calculation | P0 | F9-T001 | Manual/CSV itemised demand works without sales ledger; aggregate Z reports never become item-level velocity | BACKLOG |
| F9-T003 | Implement F9-owned stock snapshots and inbound supply calculation | P0 | F9-T001 | On-hand/reserved/blocked and ordered/confirmed/in-transit/received states are distinct and testable without inventory/purchase ledgers | BACKLOG |
| F9-T004 | Implement reorder point and suggested quantity rules | P1 | F9-T001–T003 | Formula is deterministic and assumptions visible | BACKLOG |
| F9-T005 | Incorporate confirmed supplier lead time, MOQ and pack constraints | P1 | F9-T001, F9-T004 | Manual/CSV constraints work standalone; F2 is an optional adapter only; unknown constraints never default to zero | BACKLOG |
| F9-T006 | Build purchase recommendation list with evidence and confidence | P1 | F9-T004, F9-T005 | Each suggestion shows calculation and data freshness | BACKLOG |
| F9-T007 | Implement approve/edit/defer/dismiss owner workflow | P1 | F9-T006 | No purchase order or external order is sent automatically | BACKLOG |
| F9-T008 | Test stockouts, sparse sales, stale stock count, seasonality and missing lead time | P0 | F9-T001–T007 | Assistant abstains or qualifies recommendation when inputs are weak | BACKLOG |

## 24. F10 — AI Business Decision Assistant

**Feature key:** `decision_assistant`  
**Minimum proposed plan:** Growth limited; Pro full  
**Dependencies:** Authorized, current and evidence-linked outputs from F1–F9 and source records.  
**Planned phase:** P8

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| F10-T001 | Define supported business questions and explicit out-of-scope actions | P0 | ARCH-T061, ARCH-T064 | Supported question families, prohibited actions, answer contract and abstention rules documented in docs/F10_AI_BUSINESS_DECISION_ASSISTANT.md | DONE — scope and safety contract committed. |
| F10-T002 | Implement permission-aware retrieval over approved business data | P0 | ARCH-T047, ARCH-T053, ARCH-T061 | Retrieval cannot cross workspace or role boundary | IN PROGRESS — scoped F6/F7/F8 context plus F7/F8 deterministic read-only answer adapters; cross-workspace regression test added; role/MySQL CI pending. F9 excluded. |
| F10-T003 | Implement grounded answer format with source citations/evidence | P0 | F10-T002, CORE-T003 | Material claims link to source metrics/records | IN PROGRESS — exact F7 expense sum and F8 complaint counts include formula versions, period and scoped aggregate references; broader feature metrics remain unsupported. |
| F10-T004 | Implement missing-data detection and abstention responses | P0 | ARCH-T059, F10-T003 | No answer invented when evidence is insufficient | IN PROGRESS — unsupported question types, empty data and mixed-currency expense periods abstain; more source-specific stale/conflict rules remain. |
| F10-T005 | Implement action suggestions with owner confirmation only | P0 | ARCH-T064 | No autonomous purchases, payments, price or staff changes | IN PROGRESS — persisted F7/F8 suggestions can be confirmed/dismissed by OWNER/ADMIN; confirmation is a decision record only, never an operational write. |
| F10-T006 | Build assistant UI, conversation history and evidence panel | P1 | UX-T010, F10-T003 | Owner can inspect evidence and report a bad answer | IN PROGRESS — web ask/answer, history, citations, feedback and owner decisions; Flutter ask/answer/feedback/owner-decision entry point added. Full mobile history UI pending. |
| F10-T007 | Enforce Growth limited vs Pro full entitlement and usage limits | P1 | PLAT-T010, BRD §19 | Feature access and quotas enforced server-side | IN PROGRESS — explicit GROWTH/PRO entitlement tier and atomic monthly quota reservation; positive per-entitlement quota is mandatory; no commercial default assumed. Plan provisioning/live billing remains platform work. |
| F10-T008 | Test prompt injection, stale data, conflicting signals and data exfiltration | P0 | F10-T001–T007 | Unauthorized data is never exposed; unsafe questions are declined | IN PROGRESS — deterministic no-tool/no-provider path, cross-workspace regression and quota tests added; API/MySQL/web/Flutter CI and broader role/security cases pending. |

---

# PART E — SUBSCRIPTIONS, QUALITY AND RELEASE

## 25. Subscription and billing tasks

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| BILL-T001 | Finalize feature-to-plan entitlement matrix | P0 | PROD-T008 | All ten feature keys and tier levels approved | BACKLOG |
| BILL-T002 | Implement plan catalogue and versioned entitlement configuration | P1 | ARCH-T025, PLAT-T010 | Plan changes do not require code edits across features | BACKLOG |
| BILL-T003 | Implement subscription lifecycle state machine | P1 | ARCH-T026 | Trial/active/past_due/grace/cancelled/expired/suspended tested | BACKLOG |
| BILL-T004 | Implement usage event metering and quota checks | P1 | ARCH-T054 | Quota checked before OCR/AI processing | BACKLOG |
| BILL-T005 | Implement Plan & Billing account UI | P1 | UX-T013, BILL-T002 | Current plan, usage and feature access visible | BACKLOG |
| BILL-T006 | Integrate selected payment provider behind adapter | P1 | PROD-T009, BILL-T003 | Only verified provider events update subscription | BACKLOG |
| BILL-T007 | Implement webhook signature verification and idempotency | P0 | BILL-T006 | Replayed/invalid events cannot duplicate or grant access | BACKLOG |
| BILL-T008 | Implement downgrade, expiry, grace and data-preservation rules | P0 | PROD-T008, BILL-T003 | Historical records retained; locked features follow approved policy | BACKLOG |
| BILL-T009 | Implement audited support overrides | P1 | ARCH-T050 | Override has actor, reason, scope and expiry | BACKLOG |
| BILL-T010 | Test plan upgrades, failed payment, cancellation, expiry and export | P0 | BILL-T001–T009 | Entitlements correct; customer export remains available | BACKLOG |

## 26. Cross-feature QA and engineering quality

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| QA-T001 | Create test strategy and traceability matrix from BRD to tasks | P0 | BRD v1.1, backlog | Every requirement maps to test coverage | BACKLOG |
| QA-T002 | Create deterministic financial and inventory golden datasets | P0 | ARCH-T056, ARCH-T057 | Expected results independently calculated and reviewed | BACKLOG |
| QA-T003 | Create tenant isolation and authorization test suite | P0 | PLAT-T007 | Cross-tenant and role-bypass tests pass | BACKLOG |
| QA-T004 | Create upload security, duplicate and parser test suite | P0 | ING-T001–T009 | Malformed and hostile file cases safely handled | BACKLOG |
| QA-T005 | Create API contract and backward-compatibility tests | P1 | ARCH-T035, PLAT-T009 | Clients and API remain contract-compatible | BACKLOG |
| QA-T006 | Create web responsive, accessibility and browser test suite | P1 | PLAT-T004 | Supported browser and viewport matrix passes | BACKLOG |
| QA-T007 | Create Flutter device, permissions and network test suite | P1 | PLAT-T005 | Supported Android devices and poor-network flows pass | BACKLOG |
| QA-T008 | Create feature data-readiness and abstention test suite | P0 | F1–F10 | Every feature handles missing/partial inputs correctly | BACKLOG |
| QA-T009 | Create AI evaluation and prompt-injection regression suite | P0 | ARCH-T061, F8, F10 | Grounding, privacy and refusal tests pass | BACKLOG |
| QA-T010 | Create load, queue retry and concurrency test suite | P1 | ARCH-T065–T067 | Agreed pilot targets met without duplicate posting | BACKLOG |
| QA-T011 | Conduct backup restore and disaster recovery drill | P0 | ARCH-T068, ARCH-T070 | Recovery evidence meets approved RPO/RTO | BACKLOG |
| QA-T012 | Conduct independent security test before pilot | P0 | ARCH-T055, PLAT-T001–T014 | Critical/high issues resolved or formally accepted | BACKLOG |
| QA-T013 | Create release checklist, rollback plan and support runbook | P1 | ARCH-T069, ARCH-T070 | Release owner can execute and recover deployment | BACKLOG |
| QA-T014 | Complete pilot readiness review | P0 | QA-T001–T013 | G6 checklist signed; no open critical blocker | BACKLOG |

## 27. Initial recommended delivery order

1. **Complete G1 UX:** UX-T001 through UX-T017. Continue refining the clickable prototype; obtain explicit approval.
2. **Complete G2 architecture:** ARCH-T001 through ARCH-T073. Prioritize system context, ERD, ledger invariants, API contracts, tenancy/security and independent review.
3. **Platform foundation:** PLAT-T001 through PLAT-T014.
4. **Ingestion:** ING-T001 through ING-T009.
5. **Operational records/ledgers:** LED-T001 through LED-T018.
6. **First intelligence release:** F6 → F2 → F7 → F1 → F4.
7. **Second intelligence release:** F3 → F5 → F8.
8. **Recommendation release:** F9 → F10.
9. **Subscriptions:** prototype entitlements early; live billing only after commercial approval and platform readiness.
10. **Hardening and pilot:** QA-T001 through QA-T014.

## 28. Rules for updating task status

- Update the task row in this file when work starts, is blocked, enters review or is completed.
- For completed engineering tasks, add a commit/PR link or test evidence in a follow-up **Evidence** column.
- Do not mark a task DONE merely because code was generated; run the acceptance checks.
- Record blockers and decisions in the decision log under `docs/decisions/`.
- Keep this file as the single master backlog; feature-specific task files may be added later only if this master file links to them.
- Re-estimate priorities after the pilot vertical and commercial decisions are confirmed.

---

## 29. Current baseline status

All tasks in this initial backlog start as **BACKLOG**. Existing BRD, implementation plan, folder scaffold and P1 prototype are reference assets; they do not automatically complete the tasks above. The project is currently in design/prototype review. No production application, live billing or production database is claimed by this task list.


## 30. 100-persona review findings — implementation work package

**Source:** `docs/reviews/PROTOTYPE_100_AGENT_REVIEW_v1.md` and BRD §22. The U001–U100 prompts are synthetic scenario questions, not verbatim customer quotations. These tasks convert accepted concerns into implementation and test work. They do not mean the features have already been built. Keep every task BACKLOG until its acceptance evidence is available.

### 30.1 G1 UX and prototype tasks

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| UX-T018 | Add guided owner onboarding, business-type checklist and plain-language terminology | P1 | UX-T001, PROD-T001 | First-time owner can identify first upload and next action without unexplained jargon | BACKLOG |
| UX-T019 | Add upload wizard for camera, PDF and spreadsheet with preview, mapping and validation examples | P1 | UX-T003, ING-T001 | Prototype demonstrates capture/import, mapping, correction and confirmation states | BACKLOG |
| UX-T020 | Add resumable draft/review queue and visible upload/review progress states | P1 | UX-T003, CORE-T004 | User can identify pending work and resume a saved draft in prototype | BACKLOG |
| UX-T021 | Add inventory ageing, slow-moving, stock-count, returns and damage/wastage screens | P1 | UX-T004, LED-T001 | Distinguishes ledger quantity, physical count, variance and movement reasons | BACKLOG |
| UX-T022 | Add optional batch/lot and expiry/near-expiry workflow prototype | P2 | UX-T004, PROD-T004 | Expiry is captured from explicit batch data; absent expiry is never inferred | BACKLOG |
| UX-T023 | Add cashbook/bank reconciliation, unmatched transactions and partial-allocation prototype states | P1 | UX-T006, LED-T001 | Invoices, payments, receipts, allocations and bank lines are visibly distinct | BACKLOG |
| UX-T024 | Add multi-location context, branch filter and role-aware views | P1 | UX-T001, ARCH-T010 | Each metric shows location scope; branch access can be demonstrated | BACKLOG |
| UX-T025 | Add supplier comparison details for pack size, unit, tax, discount, landed cost, lead time and MOQ | P1 | UX-T007, F2/F9 | Non-comparable records are visibly blocked; reorder quantities remain advisory | BACKLOG |
| UX-T026 | Add customer identity review and complaint case workflow prototypes | P1 | UX-T008, F3/F8 | Ambiguous merges require review; complaint source and original text remain traceable | BACKLOG |
| UX-T027 | Add staff privacy, role/shift context and restricted employee insight states | P1 | UX-T009, ARCH-T040 | Team-first view, role restriction and missing-attribution states are demonstrated | BACKLOG |
| UX-T028 | Add AI evidence panel, confidence, assumptions, source links and insufficient-data response | P0 | UX-T010, F1–F10 | Every sample answer exposes evidence and abstains when inputs are inadequate | BACKLOG |
| UX-T029 | Improve accessibility and responsive prototype: keyboard, focus, screen-reader labels, zoom, contrast and touch targets | P1 | UX-T001 | Manual accessibility checklist passes at agreed viewport/zoom/device matrix | BACKLOG |
| UX-T030 | Add explicit demo/sample-data, unavailable-integration and offline/error/retry messaging | P0 | UX-T001, UX-T003 | No prototype screen implies live OCR, AI, billing, bank or messaging connection | BACKLOG |
| UX-T031 | Add multi-language-ready content patterns and locale-aware number/date presentation | P2 | UX-T001 | UI strings are localizable; date/number formatting follows selected locale | BACKLOG |
| UX-T032 | Add subscription downgrade/expiry, export-rights and data-preservation explanation to plan UX | P1 | UX-T013, BILL-T008 | User can understand what locks and what remains accessible after downgrade | BACKLOG |

### 30.2 Cross-cutting architecture, ledger and feature tasks

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| ARCH-T074 | Design location/branch tenancy dimensions and branch-scoped authorization | P1 | ARCH-T010, ARCH-T020 | ERD/API/permission model supports one or multiple locations without cross-branch leakage | BACKLOG |
| ARCH-T075 | Design inventory ageing and stock provenance rules for incomplete opening balances | P1 | ARCH-T020, ARCH-T056 | Age is exact only when supported by dated movements; estimates are labeled | BACKLOG |
| ARCH-T076 | Design optional batch/lot/expiry traceability and expiry alert rules | P2 | ARCH-T020, ARCH-T056 | Batch and expiry fields are optional, auditable and never AI-inferred | BACKLOG |
| ARCH-T077 | Specify stock-count sessions, variance approval and reason-coded adjustment movements | P0 | ARCH-T056, ARCH-T057 | Physical count never silently overwrites ledger; approved variance creates auditable movement | BACKLOG |
| ARCH-T078 | Specify sales/purchase return, supplier return and damage/wastage reversal accounting | P0 | ARCH-T056, ARCH-T057 | Each return/disposal has correct linked movement, cost effect and audit/reversal path | BACKLOG |
| ARCH-T079 | Specify bank statement/cashbook import, matching, unmatched queue and partial payment allocation | P0 | ARCH-T058, ARCH-T059 | Reconciliation supports partial/multiple matches, idempotency and manual review | BACKLOG |
| ARCH-T080 | Define lead-time, MOQ, pack-multiple and substitute-product data contracts for purchasing | P1 | ARCH-T020, ARCH-T035 | Reorder formula is reproducible; unknown constraints are not guessed | BACKLOG |
| ARCH-T081 | Define customer identity merge review, reversible merge and privacy-minimization rules | P1 | ARCH-T040, ARCH-T055 | No fuzzy auto-merge; every approved merge is attributable and reversible | BACKLOG |
| ARCH-T082 | Define staff shift/task attribution and employee-insight privacy controls | P1 | ARCH-T040, ARCH-T055 | No inferred attendance/productivity; individual metrics are role-restricted and contextualized | BACKLOG |
| ARCH-T083 | Define complaint case source retention, sensitive-data handling and low-sample safeguards | P1 | ARCH-T055, ARCH-T061 | Original complaint preserved, access restricted and unsupported themes suppressed | BACKLOG |
| ARCH-T084 | Define accessibility, localization, low-bandwidth and shared-device non-functional standards | P1 | ARCH-T001, ARCH-T069 | Standards and measurable acceptance matrix approved for web and Flutter | BACKLOG |
| ARCH-T085 | Define evidence provenance contract for every AI insight and assistant answer | P0 | ARCH-T061, ARCH-T062 | Claim links to authorized source IDs/calculation, date range, confidence and assumptions | BACKLOG |

### 30.3 Feature implementation tasks

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| F1-T006 | Add evidence-linked leakage alert lifecycle with acknowledgement, assignment, dismissal and resolution reason | P1 | ARCH-T085, LED-T001 | Every alert is reproducible and cannot be presented as a theft/fraud conclusion | BACKLOG |
| F2-T006 | Implement normalized supplier cost comparison including confirmed pack, tax, discount and landed cost | P1 | ARCH-T080, LED-T001 | Comparison withheld for non-equivalent or unconfirmed product/unit records | BACKLOG |
| F3-T006 | Implement reviewed customer identity candidates, anonymous-sales coverage and reversible merge | P1 | ARCH-T081, LED-T001 | No silent merge; repeat metrics disclose identity coverage | BACKLOG |
| F4-T006 | Implement bank reconciliation queue, unmatched lines and partial/multiple payment allocation | P0 | ARCH-T079, LED-T001 | Reconciliation is idempotent; invoices never become cash without recorded payment | BACKLOG |
| F5-T006 | Implement shift/role-aware productivity measures and employee privacy controls | P1 | ARCH-T082, LED-T001 | No inferred attendance; metrics show denominator, period and authorized audience | BACKLOG |
| F8-T006 | Implement complaint case intake/import, source preservation, access restrictions and small-sample safeguards | P1 | ARCH-T083, LED-T001 | Every theme traces to real cases; low evidence produces abstention/qualification | BACKLOG |
| F9-T006 | Implement reorder calculations with confirmed lead time, MOQ, pack multiples and owner approval | P1 | ARCH-T080, LED-T001 | Recommendation is reproducible and never automatically places an order | BACKLOG |
| F10-T006 | Implement evidence panel, source-linked answers, confidence and insufficient-data abstention | P0 | ARCH-T085, F1–F9 | Factual/numeric claims trace to authorized records; missing evidence yields abstention | BACKLOG |

### 30.4 QA, traceability and review-loop tasks

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| QA-T015 | Create U001–U100 question-to-BRD-to-task-to-screen traceability matrix | P0 | BRD §22, UX-T018–UX-T032 | Every persona prompt maps to requirement, solution, task, screen/workflow and test or documented defer decision | BACKLOG |
| QA-T016 | Create inventory ageing, stock count, returns, expiry and wastage golden test cases | P0 | ARCH-T075–T078 | Expected balances/ageing independently calculated; no silent overwrite or inferred expiry | BACKLOG |
| QA-T017 | Create payment, bank reconciliation, partial allocation and invoice-vs-cash tests | P0 | ARCH-T079, F4-T006 | No double count; unmatched items remain visible; invoice-only data cannot create cash balance | BACKLOG |
| QA-T018 | Create supplier normalization and reorder constraint tests | P1 | ARCH-T080, F2-T006, F9-T006 | Equivalent-unit calculations reproduce; unknown MOQ/lead time cannot be fabricated | BACKLOG |
| QA-T019 | Create customer identity, complaint privacy and employee attribution tests | P0 | ARCH-T081–T083 | No silent identity merge, inferred staff metrics or unauthorized sensitive-data access | BACKLOG |
| QA-T020 | Run desktop/mobile browser, Android device, keyboard, screen-reader, zoom and low-bandwidth validation | P1 | UX-T029, UX-T030, QA-T006, QA-T007 | Evidence captured for agreed test matrix; defects triaged and retested | IN PROGRESS |
| QA-T021 | Run second structured review loop against all 100 synthetic persona scenarios after implementation | P1 | QA-T015, UX-T018–UX-T032 | Each scenario marked PASS/FAIL/DEFER with evidence; no unresolved P0/P1 blocker for architect review | IN PROGRESS |
| QA-T022 | Conduct moderated validation with actual small-business owners and record consented findings | P1 | QA-T021, G1 prototype | Findings distinguish real participant feedback from synthetic scenarios; critical usability findings triaged | BACKLOG |
| QA-T023 | Conduct independent architect review of traceability closure and unresolved risks | P0 | QA-T015–QA-T022 | Architect records pass/conditional/fail with evidence; no self-certified closure | IN PROGRESS |

### 30.5 Rules for closing reviewer findings

1. A synthetic persona prompt is a scenario, not a customer quotation or validated market requirement.
2. Each prompt must map to a BRD requirement and one or more backlog tasks, or have a recorded reason for deferral/rejection approved by the product owner.
3. A task is not DONE because a screen or paragraph exists. The behavior must be implemented and acceptance evidence attached.
4. A reviewer scenario is PASS only when the relevant workflow has been exercised and evidence is recorded; source-code presence or JavaScript syntax checks alone are insufficient.
5. Re-run the same 100 scenarios after each material remediation round. Record regression results; do not change the scenario silently to make a failure pass.
6. Keep real-customer research separate from synthetic persona results.
7. G1 remains pending product-owner approval. Production coding remains prohibited until the owner approves the clickable prototype.


## 31. G1 revalidation and durability remediation (7 December 2026)

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| UX-T033 | Design resumable onboarding, upload and review states including interrupted, failed, retry and restored sessions | P0 | UX-T002, UX-T010, ING-T001 | User can understand how to resume safely; prototype demonstrates each state without implying persistence is already implemented | IN PROGRESS |
| UX-T034 | Complete stock movement UX with source, before/after balance, correction/reversal and audit-history views | P0 | UX-T011, LED-T001 | Purchase, sale, returns, damage and count adjustment show validated effects and traceability | IN PROGRESS |
| UX-T035 | Complete payment allocation and bank-reconciliation UX for partial, multiple, unmatched and reversed entries | P0 | UX-T012, F4-T006 | Invoice, receipt/payment and bank statement are visibly distinct; no double-counting path | IN PROGRESS |
| UX-T036 | Add feature-specific empty, loading, error, retry, insufficient-data and evidence drill-down states across F1–F10 | P1 | UX-T018–UX-T032 | Every intelligence feature has coherent normal and edge states; no generic placeholder presented as a finished workflow | BACKLOG |
| UX-T037 | Add workspace/branch context, role-aware navigation and approval states to the prototype | P1 | UX-T029, ARCH-T001, ARCH-T040 | Role and location context are visible; restricted actions explain why access is unavailable | BACKLOG |
| ARCH-T086 | Define durable upload/review workflow contract: content hashing, duplicate detection, idempotency, resumability, retries, quarantine and immutable audit events | P0 | ARCH-T010, ARCH-T030, ARCH-T061 | Architecture specifies state transitions, retry semantics, duplicate rules, recovery and auditability | BACKLOG |
| ARCH-T087 | Define durable ledger posting, correction/reversal and concurrency contract | P0 | ARCH-T035, ARCH-T036, LED-T001 | Atomic/idempotent posting, immutable movements, correction references and concurrent update handling are specified | BACKLOG |
| QA-T024 | Execute prototype durability matrix: refresh, reopen, retry, duplicate, interruption, back/forward and plan/data switching | P0 | UX-T033, UX-T034, UX-T035 | Reproducible steps, expected/actual results and evidence captured; no unsupported persistence claim | BACKLOG |
| QA-T025 | Run accessibility validation on desktop and Android Chrome: keyboard, screen reader, 200% zoom/reflow, contrast and touch targets | P1 | UX-T029, UX-T030, UX-T036 | Device/browser versions and evidence recorded; defects tracked and retested | BACKLOG |
| QA-T026 | Complete U001–U100 traceability and rerun unchanged scenarios after remediation | P0 | QA-T015, UX-T033–UX-T037 | Every scenario maps to requirement, screen, task and reproducible result; PASS requires evidence | BACKLOG |
| QA-T027 | Obtain independent human architect review and moderated small-business owner walkthrough | P1 | QA-T021–QA-T026 | Named reviewer/participant roles, consent, findings and signed decision recorded; synthetic simulation is not substituted | BACKLOG |

**Revalidation note:** The 7 December 2026 source-level revalidation is recorded in `docs/reviews/G1_REVALIDATION_ARCHITECT_100_PERSONA_v1.md`. It reported 23 PASS* (static concept only), 40 PARTIAL and 37 FAIL; no real browser/device or external human review was performed. This is a finding log, not a closure claim.


## 32. Account, login, business profile and 100,000-user scale work package

These are new requirements/tasks, not completed implementation. All start in BACKLOG. The account/profile screens in the mock UI are demonstration-only.

| Task ID | Task | Priority | Dependencies | Acceptance criteria | Status |
|---|---|---|---|---|---|
| AUTH-T001 | Design account lifecycle and identity model: person, credentials, verified contacts, sessions and recovery | P0 | ARCH-T074, ARCH-T086 | ERD and lifecycle cover registration, verification, login, logout, reset, recovery, session revocation and deletion; architect-reviewed | BACKLOG |
| AUTH-T002 | Design secure web and Flutter authentication contract using Laravel-supported session/SPA and mobile API authentication | P0 | AUTH-T001, ARCH-T074 | CSRF/session/cookie/token lifecycle, expiry, revocation, rate limits and error contracts documented; no secrets in localStorage | BACKLOG |
| AUTH-T003 | Specify and implement registration, email verification, sign-in, sign-out and password reset UI/API | P0 | AUTH-T002, UX-T033 | End-to-end tests prove valid/invalid, expired, throttled and recovery cases; email delivery verified in staging | BACKLOG |
| AUTH-T004 | Separate person profile from business/workspace profile in schema and API | P0 | AUTH-T001, ARCH-T075 | One person can join multiple workspaces; one workspace can contain multiple people; no duplicated owner identity as business data | BACKLOG |
| AUTH-T005 | Build progressive business onboarding with save/resume and optional fields | P0 | AUTH-T004, UX-T033 | Create workspace, select business type/industry, locale/currency/timezone/FY, location and data sources; skip optional fields; resume after refresh/device change | BACKLOG |
| AUTH-T006 | Implement business profile settings and validation | P0 | AUTH-T004, AUTH-T005 | Trading/legal names, type, industry, address, country, currency, timezone, FY and optional tax IDs are editable; changes audited and historical records preserved | BACKLOG |
| AUTH-T007 | Design workspace/tenant membership, switching and strict tenant isolation | P0 | AUTH-T004, ARCH-T086 | Every API/resource/job/cache/search path is tenant-scoped; cross-tenant negative tests pass; client-supplied tenant IDs cannot bypass membership checks | BACKLOG |
| AUTH-T008 | Implement branch/location model and branch-scoped access | P1 | AUTH-T007, ARCH-T087 | Multi-branch stock/transactions/users supported; explicit transfer ledger; authorized consolidated reporting only | BACKLOG |
| AUTH-T009 | Define role/permission matrix, invitations and approval limits | P0 | AUTH-T007 | Owner/Admin/Manager/Accountant/Inventory Operator/Viewer permissions enforced server-side; invitation lifecycle and audit tests pass | BACKLOG |
| AUTH-T010 | Implement profile, workspace, team, security, preferences and data-control settings | P1 | AUTH-T006, AUTH-T009 | User-level versus business-level settings separated; export/retention/deletion requests and audit evidence available | BACKLOG |
| AUTH-T011 | Define privacy/data-minimization and sensitive-field policy for personal details, GSTIN/PAN and uploaded records | P0 | AUTH-T004 | Purpose, necessity, optionality, access, retention and deletion defined for every personal/sensitive field; security/privacy review signed | BACKLOG |
| SCALE-T001 | Define 100,000 registered-user workload model and SLOs | P0 | ARCH-T074 | Registered/active/concurrent users, tenants, peak RPS, uploads/day, file sizes, retention, availability and latency targets quantified and approved | BACKLOG |
| SCALE-T002 | Design horizontal scaling, MySQL capacity, connection pooling, queue, object storage, cache and CDN topology | P0 | SCALE-T001, ARCH-T074 | Architecture includes failure domains, bottleneck assumptions, capacity estimates, cost model, backups and recovery objectives | BACKLOG |
| SCALE-T003 | Build tenant-isolation, authorization and security regression suite | P0 | AUTH-T007, AUTH-T009 | Automated negative tests cover all API/resource families, IDOR, role escalation, branch access and cache/job isolation | BACKLOG |
| SCALE-T004 | Run load, soak, spike, failover and backup-restore tests against approved workload | P0 | SCALE-T002, SCALE-T003 | Reproducible test report meets agreed SLOs at target workload; bottlenecks and remediation recorded; restore drill passes | BACKLOG |
| UX-T038 | Refine login/register/forgot-password prototype screens for desktop and mobile | P0 | AUTH-T003 | Clickable screens cover validation, loading, error, verification, recovery and session-expiry states; no real credentials collected | BACKLOG |
| UX-T039 | Refine personal profile and business information settings screens | P0 | AUTH-T005, AUTH-T006 | Personal and business details clearly separated; optional tax fields labelled; validation/help text and save/cancel states demonstrated | BACKLOG |
| UX-T040 | Prototype workspace switcher, branch management, team invitations and role settings | P1 | AUTH-T008, AUTH-T009 | User can navigate mock flows for multiple businesses/branches, invite roles, view access scope and understand permissions | BACKLOG |
| QA-T028 | Re-run synthetic persona review with account/onboarding/settings scenarios | P1 | UX-T038–UX-T040, AUTH-T005 | U001–U100 traceability updated; each new account scenario has evidence and outcome; synthetic review not represented as real users | BACKLOG |
| QA-T029 | Conduct independent authentication, privacy and multi-tenant security architecture review | P0 | AUTH-T001–AUTH-T011, SCALE-T001 | Human reviewer records threat model, tenant isolation review, security findings, severity and sign-off | BACKLOG |
| QA-T030 | Validate production capacity at the approved 100,000-user workload | P0 | SCALE-T001–SCALE-T004 | Load/soak/failover/restore evidence demonstrates approved SLOs; no scale claim before passing | BACKLOG |

**Implementation gate:** Do not treat a clickable login form or browser-local profile fields as real authentication, verified identity, secure tenant separation or durable business settings. Production account creation and customer onboarding remain blocked until the relevant architecture, implementation, security and scale acceptance criteria pass.


### Account & business profile prototype owner approval

On 7 December 2026, the product owner approved the visual direction and screen structure for the Account & Workspace prototype: personal profile, business information, workspace/branches, team/permissions, security/login and preferences/data. This is a design approval only. UX-T038 and UX-T039 remain BACKLOG until their complete acceptance criteria (including all required states and desktop/mobile interaction evidence) are demonstrated and tested. AUTH-T001–AUTH-T011 and SCALE-T001–SCALE-T004 remain BACKLOG; no production authentication, tenant isolation, server persistence or 100,000-user capacity is implied. Overall G1 remains IN PROGRESS.


## 33. G2 architecture execution — 7 December 2026

Initial G2 design documents have been created as drafts. The following work is IN PROGRESS, not DONE, until acceptance evidence and independent review exist.

| Task ID | Current deliverable / next work | Status |
|---|---|---|
| ARCH-T001 | Architecture principles and constraints drafted in G2 blueprint; review and approval pending | IN PROGRESS |
| ARCH-T002 | System context diagram and external actors/providers documented; diagram review pending | IN PROGRESS |
| ARCH-T003 | Runtime components and modular boundaries documented; component diagram refinement pending | IN PROGRESS |
| ARCH-T004 | Module ownership/dependency rules drafted; dependency matrix and review pending | IN PROGRESS |
| ARCH-T005 | Upload-to-post and insight data flows drafted; sequence/state diagrams pending | IN PROGRESS |
| ARCH-T006 | ADR-0001 and ADR-0002 created; remaining decisions and ADR review pending | IN PROGRESS |
| ARCH-T010–ARCH-T020 | Identity, tenancy, data model and security design to be reconciled against full BRD and reviewed | BACKLOG |
| ARCH-T035–ARCH-T036 | Posting, ledger and transactional invariants drafted; detailed state/concurrency review pending | IN PROGRESS |
| ARCH-T086 | Upload hashing, duplicate detection, idempotency, retry and review contract drafted at high level; detailed state machine pending | IN PROGRESS |
| ARCH-T087 | Posting, correction/reversal and concurrency invariants drafted; detailed transactional sequence/tests pending | IN PROGRESS |
| AUTH-T001–AUTH-T011 | Account and tenant design inputs documented; detailed identity schema, permission matrix and API implementation design pending | BACKLOG |
| SCALE-T001–SCALE-T004 | 100,000-user target acknowledged; workload model, topology, cost and test plan pending | BACKLOG |
| QA-T027 / QA-T029 | Independent human architecture/security review not yet performed | BACKLOG |

G2 documents: architecture blueprint, logical data model, ledger invariants, security/tenant design, initial REST API contracts, ADR-0001 and ADR-0002. See docs/G2_EXECUTION_STATUS.md.

**Gate rule:** No G3 production foundation coding until G2 exit criteria are met and the owner explicitly approves the architecture pack. A document draft or simulated review does not satisfy independent human review.


## 34. G2 architecture completion package — 7 December 2026

The detailed design work is now prepared for conditional review. This section supersedes the earlier G2 progress summary in §33 where task status differs. “Prepared” means the design artefact exists; it does not mean independently reviewed, implemented or production-tested.

| Task ID | Deliverable / acceptance evidence | Status |
|---|---|---|
| ARCH-T001–ARCH-T007 | Architecture principles, context/components, module boundaries, data flows and ADRs in G2 blueprint and decision register | REVIEW |
| ARCH-T009–ARCH-T028 | Logical model, tenancy/identity, domain entities, ledger relationships, money/time/unit conventions and MySQL physical constraints/index strategy | REVIEW |
| ARCH-T035–ARCH-T036 | Posting invariants, atomic transaction boundary, immutable movements, reversal, concurrency and idempotency contract | REVIEW |
| ARCH-T061 / ARCH-T086 | Upload security, content hashing, duplicate policy, resumability, retries, quarantine and extraction/review state machine | REVIEW |
| ARCH-T087 | Posting/reversal/outbox sequence, failure recovery and required concurrency tests | REVIEW |
| AUTH-T001–AUTH-T002, AUTH-T004, AUTH-T007, AUTH-T009, AUTH-T011 | Identity, workspace membership, role/branch authorization and privacy design contracts | REVIEW |
| SCALE-T001–SCALE-T002 | Provisional workload envelopes, deployment topology, cost inputs, observability, SLO proposals, backup and recovery design | REVIEW |
| API design | Detailed request/response examples, headers, idempotency, ETags, error mapping, pagination and contract-test requirements | REVIEW |
| Security design | Threat register, trust boundaries, minimum authorization policy and SEC-001–SEC-015 verification matrix | REVIEW |
| QA / review | Internal multi-lens document self-review and findings/disposition report | REVIEW — NOT INDEPENDENT |

### G2 artefacts added
- docs/architecture/G2_STATE_MACHINES_AND_SEQUENCES_v1.md
- docs/architecture/G2_DATABASE_PHYSICAL_DESIGN_v1.md
- docs/architecture/G2_API_SCHEMAS_v1.md
- docs/architecture/G2_THREAT_MODEL_AND_TEST_MATRIX_v1.md
- docs/architecture/G2_CAPACITY_AND_OPERATIONS_v1.md
- docs/architecture/G2_DECISION_REGISTER_v1.md
- docs/reviews/G2_ARCHITECTURE_SELF_REVIEW_v1.md

### Open decisions and exclusions
Pilot vertical/sample documents; accounting approval of weighted-average costing, tax/discount/freight/landed-cost and opening stock; multi-currency and precision; provider/region/budget; OCR/AI data terms; retention/privacy/legal review; real workload and SLO/RPO/RTO remain open. Proposed capacity scenarios are planning assumptions only.

Independent human architecture, application-security and accounting reviews remain outstanding. No migration, Laravel API, authentication, infrastructure, penetration test, browser/device test, load/soak/failover or restore drill has been completed.

**Gate:** G2 design pack is prepared for conditional review, but G2 is not formally closed. G3 production coding remains blocked until required owner decisions and independent reviews are accepted and the owner explicitly approves G2 (and the applicable G1 gate).

## 35. Ten-role G2 architecture review findings — 7 December 2026

Review report: `docs/reviews/G2_TEN_ROLE_ARCHITECTURE_REVIEW_v1.md`.

Ten simulated AI reviewer roles: Principal Architect; Data/Database Architect; Ledger/Accounting Architect; API/Backend Architect; Application Security Architect; Privacy/Data Governance Architect; Mobile/Web Architect; AI/Data Science Architect; DevOps/SRE/Scale Architect; QA/Reliability Architect.

These are role-based review passes performed in this session, not ten separately deployed agents or independent human sign-offs. Review was documentation-only; no code, migration, penetration, load or restore tests were executed.

**Overall: CONDITIONAL FAIL — G2 remains IN PROGRESS; G3 remains blocked.** Scorecard: 0 PASS, 5 CONDITIONAL FAIL, 5 FAIL.

| Finding | Priority | Remediation task |
|---|---|---|
| Operational BI vs accounting-ledger boundary; costing/COGS/returns/tax examples incomplete | P0 | G2R-001 — approved accounting/domain policy and golden examples |
| ERD lacks full implementable table/column/cardinality/FK/deletion specification | P0 | G2R-002 — complete data dictionary and relationship design |
| Exact duplicate hash uniqueness conflicts with reusing one source document in multiple contexts | P0 | G2R-003 — canonical blob/document occurrence/link model |
| Sale posting vs fulfilment stock deduction event unresolved | P0 | G2R-004 — approved sale and purchase state transitions |
| Complete workspace/business/branch role-action-resource matrix absent | P0 | G2R-005 — RBAC and scope authorization matrix |
| Auth/session/invitation/recovery and endpoint threat model incomplete | P0 | G2R-006 — authentication lifecycle and security verification |
| Privacy inventory, retention/deletion/legal hold and AI vendor terms unresolved | P0 | G2R-007 — data lifecycle and provider governance |
| API examples lack full schema; client-supplied posting policy and async command semantics need correction | P0 | G2R-008 — OpenAPI 3.1 command contract |
| Payments, credits, refunds, overpayments, FX and bank matching incomplete | P1 | G2R-009 — payment lifecycle scenarios |
| Outbox ordering, leases, retries, DLQ and poison-message handling incomplete | P1 | G2R-010 — queue/outbox operations design |
| Flutter offline capture and upload recovery not specified | P1 | G2R-011 — mobile offline/upload state model |
| Insight metric registry, formula versions, coverage and reproducibility incomplete | P1 | G2R-012 — metric contract and golden datasets |
| Workload/SLO/DR/deploy and migration strategy need operational evidence | P1 | G2R-013 — SRE and capacity evidence plan |
| Test scenarios not mapped to requirements/endpoints/automation/release thresholds | P1 | G2R-014 — QA traceability and release evidence |
| Module ownership/dependency enforcement and tenant lifecycle incomplete | P1 | G2R-015 — module contract and lifecycle matrix |
| OCR confidence calibration, abstention and matching thresholds undefined | P1 | G2R-016 — extraction/matching evaluation protocol |

All listed remediation tasks are OPEN/BACKLOG; no remediation is claimed complete. Re-run the ten role reviews after P0 closure. Obtain independent human architect, application-security and accounting reviews before G2 approval.

## 36. G2 architecture remediation — design disposition and validation gates

Remediation design: docs/architecture/G2_REMEDIATION_AND_DESIGN_ADDENDUM_v2.md. Canonical API draft: docs/architecture/openapi-v1.yaml. These artifacts provide a proposed design disposition for every G2R-001–G2R-016 finding. Design drafted does not mean approved, implemented or tested.

| Task ID | Remediation / acceptance evidence | Status |
|---|---|---|
| G2R-001 | Operational BI boundary, WAC/COGS/returns/tax examples; owner and independent accountant approval | DESIGN DRAFTED — APPROVAL PENDING |
| G2R-002 | Table dictionary, tenant composite FK/deletion rules; visual ERD, DDL and data architect review still required | DESIGN DRAFTED — REVIEW PENDING |
| G2R-003 | Canonical blob/document occurrence/link model; unique constraints and duplicate lifecycle tests still required | DESIGN DRAFTED — TEST PENDING |
| G2R-004 | Receipt and fulfilment state machines; owner must approve pilot sale stock trigger | DESIGN DRAFTED — OWNER DECISION PENDING |
| G2R-005 | Role/action/resource/branch scope matrix; independent security review and endpoint test mapping required | DESIGN DRAFTED — REVIEW PENDING |
| G2R-006 | Identity/session/recovery/upload threat controls; security review and implementation tests required | DESIGN DRAFTED — REVIEW PENDING |
| G2R-007 | Data inventory, proposed retention/deletion/hold and AI vendor checklist; legal/privacy approval required | DESIGN DRAFTED — APPROVAL PENDING |
| G2R-008 | Server-owned posting policy, immutable review revisions, command lifecycle and OpenAPI 3.1 draft; validator/contract tests required | DESIGN DRAFTED — VALIDATION PENDING |
| G2R-009 | Payment/credit/refund/overpayment/bank matching scenarios; accountant review; FX deferred | DESIGN DRAFTED — REVIEW PENDING |
| G2R-010 | Outbox lease/order/retry/DLQ/replay semantics; fault-injection tests required | DESIGN DRAFTED — TEST PENDING |
| G2R-011 | Flutter offline capture/upload state model; mobile implementation and interruption tests required | DESIGN DRAFTED — TEST PENDING |
| G2R-012 | Metric registry, versioning, coverage and reproducibility; golden fixtures required | DESIGN DRAFTED — TEST PENDING |
| G2R-013 | Workload/SLO/DR/deploy proposal; owner approval and load/restore evidence required | DESIGN DRAFTED — APPROVAL/TEST PENDING |
| G2R-014 | Requirements-to-test traceability and release gates; CI evidence required | DESIGN DRAFTED — IMPLEMENTATION PENDING |
| G2R-015 | Module ownership and dependency matrix; static boundary tests required | DESIGN DRAFTED — TEST PENDING |
| G2R-016 | Confidence calibration and matching thresholds; labelled corpus and evaluation results required | DESIGN DRAFTED — DATA/TEST PENDING |

**No G2R finding is marked production-closed.** All P0 design gaps have a proposed disposition, but P0 approvals and validation remain open. P1 design dispositions are drafted, with tests/evidence outstanding. The original review score is retained as the historical result; a fresh review must be performed after validation. Independent human architect, application-security and accounting reviews remain mandatory. G3 production implementation remains blocked.


## 37. G2 remediation re-review Round 2 — blocking work

Review report: docs/reviews/G2_REMEDIATION_REREVIEW_ROUND2_v1.md. Result FAIL (0 PASS, 4 CONDITIONAL FAIL, 6 FAIL). This was ten simulated AI role lenses in one session, not independent agents or human sign-off.

| Task ID | Required work | Priority | Status |
|---|---|---|---|
| G2R2-001 | Fix OpenAPI global security inheritance on login/public auth endpoints; validate OpenAPI 3.1 | P0 | PATCHED — VALIDATION PENDING |
| G2R2-002 | Complete auth lifecycle: reset, refresh rotation/reuse, MFA, device/session revoke, invite accept, recovery | P0 | API DESIGN DRAFTED — SECURITY REVIEW/IMPLEMENTATION PENDING |
| G2R2-003 | Complete API contracts, response/error catalogue, upload protocol, receipt/fulfilment command lifecycle | P0 | OPEN |
| G2R2-004 | Produce complete ERD + per-table columns/PK/FK/nullability/index/unique/check/cardinality and executable MySQL DDL | P0 | OPEN |
| G2R2-005 | Define WAC edge cases: negative stock, opening stock, branch transfers, backdating, returns, rounding and unit precision; accountant approval | P0 | OPEN |
| G2R2-006 | Convert RBAC to machine-readable action/resource/field/scope/condition/threshold/dual-control matrix | P0 | OPEN |
| G2R2-007 | Replace polymorphic financial/document references with enforceable typed references and transaction invariants | P1 | OPEN |
| G2R2-008 | Complete field-level privacy inventory, legal basis, vendor/subprocessor terms, retention and deletion evidence | P1 | OPEN |
| G2R2-009 | Quantify workload envelopes, approve budget/SLO/RPO/RTO and run capacity/DR tests | P1 | OPEN |
| G2R2-010 | Specify outbox/inbox event envelope, lease/sequence/replay and fault-injection matrix | P1 | OPEN |
| G2R2-011 | Deliver metric registry and requirement-to-test/evidence traceability matrix | P1 | OPEN |
| G2R2-012 | Build labelled OCR corpus and calibration benchmark; keep unverified fields in review | P1 | OPEN |
| G2R2-013 | Define resumable upload/chunk/status/abort protocol and mobile recovery tests | P1 | OPEN |
| G2R2-014 | Owner decision and state model for workspace/business/branch lifecycle | P1 | OPEN |

**Gate:** G2 FAIL / REMEDIATION REQUIRED. G3 BLOCKED. No item above is marked complete based only on prose.



## 38. G2 remediation round 3 — all-file design pass (7 December 2026)

| Task ID | Deliverable / acceptance evidence | Status |
|---|---|---|
| G2R2-001 | OpenAPI public login/auth security override; structural text check only; OpenAPI parser/linter + generated-client tests still required | PATCHED — VALIDATION PENDING |
| G2R2-002 | Auth lifecycle endpoints and schemas; token/MFA/session integration and human security review pending | DESIGN DRAFTED — REVIEW/IMPLEMENTATION PENDING |
| G2R2-003 | OpenAPI repaired to one root paths/components section; 36 unique path keys, unique operationIds; upload part/status/abort, receipt lifecycle and fulfilment command response drafted | DESIGN PATCHED — FORMAL VALIDATION PENDING |
| G2R2-004 | MySQL schema contract with typed references and composite tenant FKs | DRAFTED — MYSQL EXECUTION/ERD REVIEW PENDING |
| G2R2-005 | Conservative inventory/WAC edge-case proposal and golden fixture list | PROPOSED — OWNER/ACCOUNTANT APPROVAL PENDING |
| G2R2-006 | Machine-readable RBAC role/scope matrix | DRAFTED — ENDPOINT BINDING/SECURITY REVIEW PENDING |
| G2R2-007 | Typed receivable/payable and inventory source references; credit note, refund, bank-line/match tables and typed audit subjects added to SQL draft | DRAFTED — CHARGEBACK/INVARIANT TESTS AND MYSQL EXECUTION PENDING |
| G2R2-008 | Privacy data inventory, provider and retention checklist | DRAFTED — COUNSEL/DPO/PROVIDER EVIDENCE PENDING |
| G2R2-009 | Quantified workload and SLO planning hypotheses | DRAFTED — OWNER APPROVAL AND LOAD/DR TESTS PENDING |
| G2R2-010 | Outbox/inbox envelope, lease, ordering, retry and DLQ contract | DRAFTED — IMPLEMENTATION/FAULT TESTS PENDING |
| G2R2-011 | Metric registry and starter requirement-to-test map | DRAFTED — FULL TRACEABILITY/GOLDEN FIXTURES PENDING |
| G2R2-012 | OCR corpus, calibration and abstention protocol | DRAFTED — LABELLED DATASET/BENCHMARK PENDING |
| G2R2-013 | Resumable upload API part/status/abort contract | DRAFTED — FLUTTER OFFLINE/INTERRUPTION TESTS PENDING |
| G2R2-014 | Workspace/business/branch lifecycle proposal | DRAFTED — OWNER CARDINALITY/RECOVERY DECISIONS PENDING |

All new files are design artifacts, not implementation evidence. Keep G3 blocked until formal OpenAPI validation, MySQL 8 execution/migration tests, complete endpoint/requirement traceability, owner/accountant/legal/security decisions, independent human specialist reviews and explicit owner approval.



## 39. G2 remediation re-review Round 3 — blocking findings (7 December 2026)

Review: docs/reviews/G2_REMEDIATION_REREVIEW_ROUND3_v1.md. Ten simulated AI specialist lenses; not deployed autonomous agents or human sign-offs. Result: FAIL (0 PASS, 3 CONDITIONAL FAIL, 7 FAIL).

| Task ID | Finding / acceptance evidence | Priority | Status |
|---|---|---|---|
| G2R3-001 | Add upload abort and goods-receipt draft edit; complete endpoint schemas; OpenAPI 3.1 parser/linter + generated-client tests | P0 | OPEN |
| G2R3-002 | Complete MySQL domain schema/ERD, typed source tables for all inventory movement types, deletion/cardinality/index contracts; execute MySQL 8 migrations and tests | P0 | OPEN |
| G2R3-003 | Resolve sale stock trigger and negative-stock policy contradictions; model WAC/transfer/returns/adjustments; owner/accountant approval and golden fixtures | P0 | OPEN |
| G2R3-004 | Convert RBAC to executable endpoint/action/resource/field/branch/condition matrix; deny-by-default automated policy tests | P0 | OPEN |
| G2R3-005 | Add credit allocations, refund/reversal/chargeback and bank-match invariants; concurrent over-allocation/over-refund tests | P1 | OPEN |
| G2R3-006 | Field-level data inventory, legal basis, processor/subprocessor and retention evidence; counsel/DPO review and deletion tests | P1 | OPEN |
| G2R3-007 | Reconcile workload assumptions, approve cost/SLO/RPO/RTO and run load/soak/spike/failover/restore tests | P1 | OPEN |
| G2R3-008 | Align outbox/inbox DDL with event contract; lease/heartbeat/failure/DLQ/replay/sequence fields and fault-injection tests | P1 | OPEN |
| G2R3-009 | Complete BRD/API/entitlement traceability and create/execute golden metric fixtures | P1 | OPEN |
| G2R3-010 | Permissioned labelled OCR corpus, adjudication, calibration and field/language benchmark | P1 | OPEN |
| G2R3-011 | Flutter offline/resumable upload state machine, encrypted local queue, retry/abort/device recovery tests | P1 | OPEN |
| G2R3-012 | Owner decisions and persisted workspace/business/subscription/owner-transfer/closure lifecycle | P1 | OPEN |

**Gate:** G2 FAIL / REMEDIATION REQUIRED. G3 BLOCKED. Do not mark any R3 item complete until acceptance evidence exists. Independent human architecture, application-security/privacy and accounting reviews remain required.


---

## 37. G2 Round 3 remediation closure — 7 December 2026

| Task ID | Task | Priority | Acceptance / evidence required | Status |
|---|---|---:|---|---|
| G2R3-T001 | Validate OpenAPI 3.1 lifecycle contracts incl. upload abort and receipt draft edit | P0 | Parser/linter, endpoint audit, generated-client and contract tests | BLOCKED — tool/test evidence pending |
| G2R3-T002 | Complete physical ERD/SQL for fulfilments, balances, transfers, counts, adjustments, supplier returns, expenses, parties, extraction versions, auth, subscription and entitlement entities | P0 | ERD/DDL parity; MySQL 8 execution, migration/rollback/FK/CHECK tests | BLOCKED |
| G2R3-T003 | Approve and align fulfilment/no-negative-stock/WAC policy | P0 | Owner + qualified accountant approval and golden calculation fixtures | BLOCKED — approval pending |
| G2R3-T004 | Implement executable RBAC endpoint/action/resource/field policy | P0 | YAML validation, every operationId mapped, fail-closed and branch/threshold/dual-control tests; security sign-off | BLOCKED |
| G2R3-T005 | Enforce payment, allocation, credit-note, refund, chargeback and bank-match invariants | P1 | MySQL concurrency tests; no over-allocation/refund/match; reversal evidence | BLOCKED |
| G2R3-T006 | Complete field-level privacy/vendor/legal register | P1 | Counsel/DPO review, provider DPA/region/retention evidence, deletion/restore tests | BLOCKED |
| G2R3-T007 | Approve workload, SLO, DR and monthly cost envelope | P1 | Owner approval; measured load/soak/spike/failover/PITR/restore reports | BLOCKED |
| G2R3-T008 | Align outbox/inbox SQL to envelope, lease, heartbeat, DLQ and sequence contract | P1 | DDL parity and duplicate/out-of-order/lease-expiry/replay fault tests | BLOCKED |
| G2R3-T009 | Complete BRD/API/metric/entitlement/test traceability and golden fixtures | P1 | Every requirement/operation mapped; deterministic expected outputs executed | BLOCKED |
| G2R3-T010 | Run permissioned OCR benchmark and calibration | P1 | Approved corpus, double-label/adjudication, locked test metrics and abstention thresholds | BLOCKED |
| G2R3-T011 | Implement Flutter secure resumable upload/offline lifecycle | P1 | Android device tests for interruption, retry, network switch, logout and reinstall | BLOCKED |
| G2R3-T012 | Approve workspace/business/legal-entity/subscription cardinality and lifecycle | P1 | Written owner decisions and lifecycle migration/closure tests | BLOCKED |
| G2R3-T013 | Obtain independent human architecture, security/privacy and accounting reviews | P0 | Named reviewer reports and disposition of all critical findings | BLOCKED |

**Design artifacts updated:** `G2_REMEDIATION_CLOSURE_PACK_v4.md`, ledger invariants, RBAC matrix v2 and outbox/inbox contract. These are design updates, not implementation completion. G2 remains NOT APPROVED; G3 remains blocked.


---

## 38. G2 expert-lens re-review round 4 — 7 December 2026

Review report: `docs/reviews/G2_EXPERT_LENS_REREVIEW_ROUND4_v1.md`. Ten AI-assisted simulated role lenses, not deployed agents or independent human sign-off. Overall FAIL: 0 PASS, 3 CONDITIONAL FAIL, 7 FAIL.

| Task ID | Finding / task | Priority | Acceptance evidence | Status |
|---|---|---:|---|---|
| G2R4-T001 | Enforce composite workspace/business/branch FKs across all branch-scoped tables (R4-002, R4-008) | P0 | MySQL schema lint + cross-business negative fixtures | BLOCKED |
| G2R4-T002 | Correct partial fulfilment model and cumulative fulfilled quantity invariant (R4-003) | P0 | Partial/concurrent/retry integration tests | BLOCKED |
| G2R4-T003 | Connect fulfilment lines to typed immutable inventory movements (R4-004) | P0 | Exactly-one-source, idempotency, reversal and WAC tests | BLOCKED |
| G2R4-T004 | Consolidate base + extension into canonical executable migration set (R4-001) | P0 | Empty/prior schema MySQL 8 migration, rollback/forward-fix, FK/CHECK tests | BLOCKED |
| G2R4-T005 | Complete inventory projection rebuild and transfer/in-transit accounting (R4-005) | P0 | Ledger/projection reconciliation and partial/loss transfer fixtures | BLOCKED |
| G2R4-T006 | Map every OpenAPI operationId to exact RBAC action and policy (R4-006) | P0 | YAML parse + CI coverage; unmapped/duplicate operationId test | BLOCKED |
| G2R4-T007 | Align outbox/inbox DDL with lease/heartbeat/sequence/DLQ contract (R4-007) | P1 | Duplicate/order/lease-expiry/poison/replay fault tests | BLOCKED |
| G2R4-T008 | Implement financial allocation/credit/refund/chargeback invariants (R4-009) | P1 | Concurrent transactional tests and linked reversals | BLOCKED |
| G2R4-T009 | Complete privacy/provider/legal/deletion evidence (R4-010) | P1 | Counsel/DPO and provider approval plus deletion/restore evidence | BLOCKED |
| G2R4-T010 | Run permissioned OCR benchmark and calibration (R4-011) | P1 | Locked corpus, adjudication and field/language metrics | BLOCKED |
| G2R4-T011 | Validate workload, cost, SLO and disaster recovery (R4-012) | P1 | Owner-approved envelope, load/soak/failover/restore reports | BLOCKED |
| G2R4-T012 | Implement and device-test Flutter resumable upload (R4-013) | P1 | Android interruption/network/logout/reinstall tests | BLOCKED |
| G2R4-T013 | Complete metric and requirement traceability with executable fixtures (R4-014) | P1 | Every BRD/API operation linked to expected outputs and CI tests | BLOCKED |
| G2R4-T014 | Obtain independent human architecture, security/privacy and accounting reviews | P0 | Named independent reports and finding disposition | BLOCKED |

G2 remains NOT APPROVED; G3 remains BLOCKED.


---

## 39. G2 PDCA execution update — 7 December 2026

| Finding | PLAN / DO result | CHECK result | ACT / current status |
|---|---|---|---|
| R4-002 / R4-008 branch integrity | Added composite workspace+business+branch keys/FKs in base and extension DDL | Text presence checked; no MySQL FK execution | PATCHED IN DRAFT — VALIDATION PENDING |
| R4-003 partial fulfilment | Added serialized cumulative-quantity transaction rule | No concurrent transaction test | SPECIFIED — IMPLEMENTATION/TEST PENDING |
| R4-004 typed movement | Added fulfilment, return, adjustment and transfer source FK columns and exactly-one-source check | Text presence checked; no SQL parser/MySQL test | PATCHED IN DRAFT — VALIDATION PENDING |
| R4-001 schema consolidation | Added dependency-ordered canonical schema draft | 45 CREATE TABLE names scanned; no duplicates | PARTIAL — 17 domain tables still missing; not executable |
| R4-005 projection/transfers | No complete fix in this pass | Not validated | OPEN |
| R4-006 RBAC | Added 40 exact OpenAPI operationId inventory entries | 40/40 IDs covered; no policy parser; role semantics/wildcard legacy rules remain | PARTIAL — SECURITY REVIEW/TEST PENDING |
| R4-007 outbox/inbox | Added envelope, lease, heartbeat, failure, DLQ, replay and inbox state columns | Text presence checked; no MySQL/fault tests | PATCHED IN DRAFT — VALIDATION PENDING |
| R4-009 financial invariants | Existing design rules retained; no transactional implementation | No concurrency tests | OPEN |
| R4-010 privacy | No legal/provider evidence created | No counsel/DPO/vendor review | OPEN — OWNER/LEGAL INPUT |
| R4-011 OCR | No permissioned labelled corpus available | No benchmark | OPEN — DATASET REQUIRED |
| R4-012 scale/DR | No measured environment or approved budget | No load/restore evidence | OPEN — ENVIRONMENT/OWNER INPUT |
| R4-013 Flutter | API/design only; no Android implementation/device test | Not tested | OPEN — IMPLEMENTATION/DEVICE REQUIRED |
| R4-014 metrics | No complete executable golden fixtures | Not tested | OPEN |
| Independent sign-off | No independent human reviewers engaged | No sign-off | OPEN — REQUIRED BEFORE G2 APPROVAL |

This is a status/evidence record, not a declaration that G2 passed. G3 remains blocked.


---

## 40. G2 PDCA cycle — schema v3 / validation automation

| Finding | Action | Check | Status |
|---|---|---|---|
| Missing 17 domain tables | Added all 17 plus opening-stock and auth lifecycle tables | 69 unique table names in canonical authoring scan | DDL ADDED; MySQL CI PENDING |
| Projection/transfer accounting | Added projection watermark/rebuild state, in-transit quantities and separate received/lost/damaged disposition rows | DDL execution and movement reconciliation tests pending | DESIGN PATCHED; INTEGRATION TEST PENDING |
| RBAC | Exact route bindings with roles/scope/conditions/DENY default; wildcard endpoint routes removed | OpenAPI validator + policy test workflow | CI PENDING |
| Financial concurrency | Added transactional locking/allocation/refund/credit/bank-match rules and PAY-001..PAY-012 cases | Requires Laravel services + two-connection MySQL tests | SPECIFIED; IMPLEMENTATION PENDING |
| OCR | Added corpus manifest, field metrics, calibration and abstention gate | No permissioned corpus supplied | PROTOCOL READY; DATASET/EXECUTION BLOCKED |
| Privacy | Added field-level minimization register | Legal basis, provider DPA, region and retention require owner/counsel/vendor | DESIGN READY; LEGAL EVIDENCE BLOCKED |
| Scalability | Reconciled intake/OCR workload and cost measurement plan | Requires approved budget/region and provisioned load/DR environment | PLAN READY; MEASUREMENT BLOCKED |
| Flutter | Secure upload lifecycle is specified; no Flutter production client yet | Requires implementation and Android devices | SPECIFIED; IMPLEMENTATION/DEVICE TEST BLOCKED |
| Independent approvals | No approval has been fabricated | Named human reviewer reports required | BLOCKED — EXTERNAL HUMAN INPUT |



---

## 41. G2 PDCA check — CI run 47861507708 (7 December 2026)

| Area | Verified result | Status |
|---|---|---|
| Canonical schema | 69-table consolidated DDL executed successfully on MySQL 8.0.46 against an empty CI database | PASS — CLEAN INSTALL ONLY |
| Workspace/business/branch integrity | Composite FK exists; deliberately mismatched business/branch insert rejected by MySQL | PASS — TARGETED FIXTURE |
| Inventory movement sources | Exactly-one-source CHECK exists in MySQL information_schema | PASS — DDL CHECK ONLY |
| OpenAPI | OpenAPI 3.1 validator passed | PASS |
| RBAC route coverage | 40/40 exact operationId + method + path bindings, no duplicate/missing/extra operation IDs | PASS |
| RBAC reference cases | Role, membership, self-resource, branch scope, tenant mismatch and unknown route cases passed | PASS — REFERENCE TEST, NOT LARAVEL |
| Upgrade/rollback migrations | No prior-version upgrade or rollback path exercised | OPEN |
| Fulfilment/WAC/payment concurrency | No Laravel command services or two-connection tests yet | OPEN |
| Projection/transfer/outbox fault tests | DDL exists; rebuild, reconciliation, sequence, lease, retry and replay tests not executed | OPEN |
| OCR benchmark | Permissioned labelled corpus unavailable | BLOCKED — DATASET/CONSENT |
| Privacy/provider legal approval | DPA, region, legal basis and retention schedule not signed | BLOCKED — OWNER/COUNSEL/VENDOR |
| Scale/SLO/DR | No approved budget/region or measured deployment environment | BLOCKED — OWNER/INFRA |
| Flutter upload | No production Flutter client or Android device test in G2 | BLOCKED — IMPLEMENTATION/DEVICE |
| Independent specialist reviews | No independent human reviewers engaged | BLOCKED — HUMAN REVIEW REQUIRED |

The CI workflow is now a repeatable guardrail. It does not close implementation or external evidence tasks by implication. G2 and G3 gate statuses remain unchanged.


## 42. Account, business profile, plans, feature access and prompt governance — 7 December 2026

Requirements: `docs/requirements/ACCOUNT_BUSINESS_FEATURE_PROMPT_REQUIREMENTS_v1.md`  
Schema draft: `docs/architecture/G2_ACCOUNT_BUSINESS_FEATURE_PROMPT_EXTENSION_v4.sql`

| Task ID | Task | Priority | Acceptance evidence | Status |
|---|---|---:|---|---|
| ACC-T001 | Implement encrypted email/phone fields and keyed lookup hashes; stage existing email migration | P0 | Backfill, uniqueness, key rotation and privacy tests | BACKLOG |
| ACC-T002 | Implement email OTP challenge and verification lifecycle | P0 | Purpose binding, expiry, attempt/rate limit, replay and delivery tests | BACKLOG |
| ACC-T003 | Implement login/logout/auth event history and session/device revocation | P0 | Login/logout/failure/reuse/revoke integration tests | BACKLOG |
| BIZ-T001 | Implement 30+ field business profile and profile version/audit | P1 | CRUD, validation, authorization and profile history tests | BACKLOG |
| BIZ-T002 | Implement multiple business addresses and primary-address rules | P1 | Address type, tenant isolation and primary uniqueness tests | BACKLOG |
| BIZ-T003 | Implement encrypted business contact and social link records | P1 | Phone/WhatsApp/email/website/YouTube/Facebook/Instagram URL validation and privacy tests | BACKLOG |
| PLAN-T001 | Implement feature catalogue and plan catalogue | P0 | Seeded F1–F10 + shared features and versioned plan records | BACKLOG |
| PLAN-T002 | Implement plan-to-feature quota matrix and workspace plan assignment | P0 | Plan changes, expiry, quota and billing lifecycle tests | BACKLOG |
| PLAN-T003 | Implement business overrides and evaluated user-business-feature access | P0 | Role/plan/override/data-readiness precedence and invalidation tests | BACKLOG |
| UX-ACC-T001 | Map UI routes/menu items to feature keys on web and Android | P1 | Navigation matches entitlement; direct API requests remain denied | BACKLOG |
| OBS-T001 | Implement user activity, auth events and redacted application error logging | P1 | Append-only audit, redaction and retention tests | BACKLOG |
| MSG-T001 | Implement email queue and in-app notifications | P1 | Outbox, idempotent retry, bounce/failure and read-state tests | BACKLOG |
| AI-PROMPT-T001 | Implement versioned system/workspace/user prompt registry | P0 | Scope isolation, approval, versioning and rollback tests | BACKLOG |
| AI-PROMPT-T002 | Map prompt versions to feature/task keys and record safe execution telemetry | P0 | Exact mapping, prompt selection, safety and provenance tests | BACKLOG |

**Important:** These are requirements and DDL design artifacts only. No production authentication, billing, notification delivery, activity telemetry, error monitoring or prompt runtime is claimed implemented. Reconcile and execute the extension against the canonical MySQL schema in CI before considering it validated.


## Historical G3 bootstrap snapshot — 7 December 2026 (superseded)

> The status statements in this dated snapshot describe the initial bootstrap moment only. They are retained for audit history and must not be used as current task status. The current PLAT-T001–T014 status and latest evidence are in §12 above and `docs/G3_EXECUTION_PLAN_v1.0.md`.

- PR #1: https://github.com/mgpwagle/ProfitLens/pull/1 (draft; branch `g3/p0-platform-foundation`).
- Implemented Laravel 12 / PHP 8.3 project skeleton, API liveness/readiness routes, MySQL 8 configuration, first identity/tenant-root migration (workspaces, users, memberships, businesses, branches), PHPUnit feature tests and G3 API CI workflow.
- At this historical snapshot PLAT-T001 and PLAT-T002 were IN PROGRESS. They were subsequently accepted DONE after their CI/migration evidence passed.
- Authentication/session revocation (PLAT-T006), tenant authorization/membership enforcement (PLAT-T007), audit implementation (PLAT-T008), private local object storage (PLAT-T012) and the implemented database queue/retry/health foundation (PLAT-T013) are present; production S3/KMS, malware scanning, outbox/inbox and external alerting remain release hardening.
- The first migration is a limited foundation baseline; it is not the full 69-table design and has not passed upgrade/rollback or full constraint parity testing.


## Architect remediation findings — 8 December 2026

| Finding | Status | Implemented disposition | Remaining release boundary |
|---|---|---|---|
| D1 FILE-01 | VERIFIED DONE | Private object cleanup compensates for metadata/audit transaction failure; regression test passed API #132. | Storage provider outage and object deletion observability remain operational concerns. |
| D2 QUEUE-01 | VERIFIED DONE | Queue health reads configured queue connection, queue name, jobs table and failed-job driver/table; tests passed API #132. | Production monitoring/alert delivery remains external. |
| D3 CI-01 | VERIFIED DONE | API CI is contents: read; removed post-validation source/lockfile mutation; API #133 passed. | Keep all validation workflows read-only. |
| D4 DOC-01 | FIXED | README, architecture index, G3 plan, backlog, review report and context log reconciled; historical snapshots labelled. | Keep canonical status synchronized after each phase gate. |
| D5 TENANT-01 | IMPLEMENTED FOR CURRENT API SURFACE; CI VERIFIED | Deny-by-default role grants, explicit permission middleware on all current workspace routes, audited business/branch access grant/revoke endpoints, composite tenant/business/branch FKs, business filtering and branch allow-list middleware. | Feature-specific routes/jobs/cache/exports/analytics do not yet exist; apply the same scope checks as those modules are built. |
| D6 QUEUE-02 | LOCAL OUTBOX/INBOX FOUNDATION IMPLEMENTED; CI VERIFIED | Transaction-only outbox append, per-aggregate sequence, leased publisher with SKIP LOCKED, bounded retries/DLQ, inbox dedupe/order/backoff/dead-letter, scheduled publisher and queue-health metrics. | Provider-specific idempotency, authorized two-person replay, external DLQ/sequence-gap alerts and production worker supervision remain. |
| D7 FILE-02 | APPLICATION FOUNDATION IMPLEMENTED; CI VERIFIED | Locked Flysystem S3 adapter, private S3/KMS configuration guard, ClamAV INSTREAM fail-closed scanning, quarantine, owner deletion request and scheduled retention purge. | Real bucket/KMS key policy/IAM/public-access/TLS/lifecycle deployment, live cloud integration test and deployed ClamAV service/signature monitoring remain. |

Evidence: API workflow run #48060351454 passed PHPStan, syntax, Pint, feature tests, MySQL migration smoke and feature tests, API image build and Docker Compose readiness. API #132 verifies D1/D2; API #133 verifies D3. No production cloud deployment, independent penetration test or owner manual app walkthrough is claimed.


---

## 18. G3 P2 — platform hardening tasks (opened 8 December 2026)

These tasks are separate from the P1 local owner smoke test. P1 remains IN PROGRESS until the owner can run the Docker stack and complete the browser/database checks.

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| AUTH-01 | Email verification and password recovery challenges | P0 | Existing identity/session foundation | Hashed, short-lived, single-use challenges; enumeration-resistant responses; attempt limits/throttling; session revocation after reset; audit events; provider-neutral mail adapter; feature and MySQL tests | IN PROGRESS — automated CI pass; owner-local email-flow verification deferred |
| AUTH-02 | Harden session lifecycle and client expiry handling | P1 | AUTH-01, approved session design | Explicit revocation/rotation policy; replay/concurrency tests; web and Android behavior documented; no refresh token without rotation design | IN PROGRESS — API CI pass; client implementation and replay/concurrency verification pending |
| TENANT-02 | Extend authorization coverage to new resources and async paths | P0 | Existing D5 scope middleware | Deny-by-default coverage for resource APIs, jobs, cache, exports and analytics; automated route and cross-scope negative tests | IN PROGRESS — corrected-code API CI #220 passed; final scope review and future resource-family controls remain open |
| OPS-01 | Backup/restore runbook and isolated restore drill | P0 | Environment and key-management decisions | Encrypted backup procedure, isolated restore evidence, integrity checks, RPO/RTO assumptions | IN PROGRESS — encrypted MySQL scripts/runbook added; workflow #224 (`48370027414`, commit `fdea9f68`) SUCCESS: Bash syntax/ShellCheck, PHP/static and feature checks, MySQL migrations/integration, API image build, Docker Compose readiness, encrypted backup, isolated restore, restored sentinel verification and checksum all passed; production-like isolated restore drill and operational recovery decisions remain pending |
| OPS-02 | Operational observability and alert routing | P1 | Queue/file health foundations | Redacted structured logs, correlation IDs, queue/file/health alert signals, actionable runbooks | BACKLOG |
| SEC-01 | Production security configuration and independent review | P0 | AUTH-01, TENANT-02, OPS-02, cloud deployment choices | Security headers/CORS/CSRF/rate-limit review, key rotation and storage controls, independent human review with findings disposition | BACKLOG |

**Current execution:** AUTH-01 is the first P2 implementation target. No task is accepted without implementation, regression tests, successful CI and an evidence entry in the project context log.

**AUTH-01 implementation note (8 December 2026):** Challenge migration, recovery service, queued/encrypted security mailable, API endpoints, rate limits, Mailpit local SMTP, setup notes and feature tests are committed on main. CI is pending; task acceptance is not claimed.

### AUTH-01 CI verification and AUTH-02 start — 8 December 2026

- **AUTH-01 automated CI: PASS.** API workflow run #201 (`48083069891`) completed successfully after isolating the recovery feature tests from shared IP throttle counters. PHPStan, PHP syntax, Pint, feature tests, MySQL migration/integration tests, API image build and Docker Compose API readiness all passed.
- AUTH-01 remains **IN PROGRESS for full owner acceptance** because local Mailpit email-delivery and browser verification are deferred until the owner's system is available. No live email provider/deliverability claim is made.
- **AUTH-02 — Session lifecycle hardening: IN PROGRESS.** Added a 7-day idle timeout alongside the existing 30-day absolute expiry, periodic last-used timestamp updates (5-minute write interval), automatic revocation of idle sessions, and a revoke-other-sessions endpoint that preserves the current session. Added feature tests for idle expiry and multi-session revocation.
- AUTH-02 CI is running on main: API runs #204 (`48084339251`) and #205 (`48084348034`); no pass is claimed until the workflow completes. No refresh-token endpoint has been added.


### AUTH-02 CI result and TENANT-02 start — 9 December 2026

- AUTH-02 API implementation workflow #206 (`48084355196`) completed SUCCESS. It verifies session idle expiry/revocation and revoke-other-sessions behavior alongside the API foundation suite. Earlier rapid-push runs #203–#205 were cancelled/superseded; #206 is the successful run on the final AUTH-02 code commit `61500f03a76acb1dd3bd682ff27c6de4c63523a1`.
- Added `docs/AUTH_SESSION_CLIENT_CONTRACT.md` defining required web/Android 401 handling, secure token storage expectations, logout/revocation behavior and explicit remaining release checks. This is a contract, not implemented client behavior. AUTH-02 remains IN PROGRESS pending client implementation, replay/concurrency tests and owner walkthrough.
- Started TENANT-02. `OutboxService` now rejects events without an active workspace; `InboxProcessor` refuses to run consumer effects for suspended/missing workspaces. Added regression tests proving suspended workspace effects are not run.
- Strengthened `WorkspaceRoutePolicyCoverageTest` so every workspace route must include authenticated-session middleware and workspace-resolution middleware in addition to an explicit permission/business-branch policy.
- These TENANT-02 commits are on main: `0b62cb8d`, `dea557f1`, `c501da1a`, `bd8cf670`. API workflow run #210 (`48364131404`) is pending at log time; no CI pass is claimed for TENANT-02 yet.
- Cache, export and analytics resource paths are not yet implemented; they must adopt tenant-scoped keys/queries and explicit policies before being exposed. Do not infer coverage from the absence of those routes.
- P1 owner-local Docker/web/MySQL smoke testing remains deferred. No production-readiness claim is made.


**TENANT-02 execution note — 9 December 2026 (latest):** Added row-locking reads for active workspace context inside producer/inbox transactions to reduce suspension-vs-processing race windows. The final code commits are `f2f31f0b61045d06732f9d26c459ab2c258ae04b` (outbox) and `5482d89e3841671390c9e5c16c9f95cdd51ed176` (inbox). API run #207 (`48364106411`) was still executing feature tests; final code run #214 (`48364368834`) was queued. Intermediate runs were superseded while commits were being pushed. Do not treat TENANT-02 as CI-passed until the final run completes.


**TENANT-02 correction — 9 December 2026:** Final run #214 (`48364368834`) failed PHPStan parsing in `InboxProcessor.php` (incorrectly escaped `InvalidArgumentException` namespace); review also found the active-workspace guard condition had an incorrect negation. Corrected the active-workspace null checks and exception namespace in `OutboxService.php` and `InboxProcessor.php`. Fix commits: `79226f55` and `215eb687`. A new API CI run is expected from the final fix commit; TENANT-02 remains IN PROGRESS pending green CI and remaining scope review.


**TENANT-02 follow-up — 9 December 2026:** Workflow #218 (`48365204161`) passed PHPStan but failed the repository PHP syntax sweep because the earlier route-policy test edit contained literal escaped newline text and omitted middleware imports. Rebuilt `WorkspaceRoutePolicyCoverageTest.php` with valid PHP and explicit imports (commit `cace84ec`). Also added a cross-workspace file deletion regression test proving another tenant cannot mark a file for deletion or remove its stored object (commit `3e101d00`). A new final-code CI run is required; TENANT-02 remains IN PROGRESS.


### TENANT-02 CI verification — 9 December 2026

- Final corrected-code API workflow #220 (`48365561401`, commit `cace84ec`) completed SUCCESS. This run includes PHP/static checks, formatting, feature tests, MySQL migration smoke, MySQL feature/transactional integration tests, API container build, and Docker Compose API readiness validation.
- This closes the earlier syntax/namespace/guard defects for the tested code and validates the route-policy coverage test plus cross-workspace file-delete regression test in CI.
- TENANT-02 remains IN PROGRESS pending final scope review and additional tests for any implemented async/resource paths. Cache, export and analytics resource APIs are not present; their tenant-scoped policy/key/query requirements remain release gates before those features are exposed. Do not claim coverage for absent endpoints.
- P1 owner-local Docker/web/MySQL smoke testing remains deferred. AUTH-02 web/Android session lifecycle integration and replay/concurrency coverage remain separately open. No production-readiness claim is made.


### OPS-01 implementation start — 9 December 2026

- Added `scripts/backup-mysql.sh`: consistent logical MySQL dump streamed through gzip and age encryption, temporary-file handling, restrictive local permissions and SHA-256 sidecar. Requires an operator-provided age recipient; no keys are committed.
- Added `scripts/restore-mysql.sh`: checksum-required, age-decrypted streaming restore into a validated target database name, guarded by explicit `--confirm`; operator must target an isolated database/instance.
- Added `docs/operations/MYSQL_BACKUP_RESTORE.md` with prerequisites, backup, isolated restore, verification, limitations and recovery safety rules. It explicitly excludes private object storage and key material from the database-only backup.
- Extended API CI triggers and added Bash syntax plus ShellCheck validation for both scripts. CI and an isolated MySQL restore drill are still pending; OPS-01 remains IN PROGRESS. Production off-site replication, retention, key escrow and approved RPO/RTO are not claimed.


---

## Continuous execution addendum — 9 December 2026

### OPS-02 observability implementation (IN PROGRESS)
Implemented in the current execution slice:
- API request correlation middleware with safe caller ID validation, generated fallback UUID, response `X-Request-ID`, sanitized completion/failure events and per-request log-context cleanup.
- JSON stderr logging default.
- Structured queue-health events, unsupported-configuration critical events, threshold-based failure exit and five-minute scheduler check.
- Operations runbook: `docs/operations/OBSERVABILITY.md`.
- Regression tests cover correlation ID validation/response propagation/context cleanup and JSON formatter configuration; queue health tests cover queue configuration and payload non-disclosure.

Still required before OPS-02 is DONE:
- Latest API CI run must pass against the final code.
- Production log/metrics destination, alert routing, paging/on-call ownership and alert acknowledgement workflow.
- Production-like alert delivery and incident drill, including worker/scheduler absence, queue backlog, dead letters, storage/backup signals.
- Operational ownership and thresholds approved by the owner.

This addendum is the current OPS-02 status; older historical backlog snapshots remain unchanged.

### SEC-01 / ingestion carry-forward (9 December 2026)
- API baseline security response headers and API no-store response policy implemented with regression test; HSTS only on secure production requests. Production CORS origins, proxy topology, web-origin CSP, secret/key operations and independent review remain open.
- Workspace upload allowlist now includes legacy XLS; content parsing, extraction, human review and deterministic posting remain unimplemented.
- Owner decisions recorded in `docs/CONTINUOUS_EXECUTION_LOG.md`: production origins/TLS proxy, observability provider/on-call, OCR provider and representative redacted input files.
- These items are IN PROGRESS / BACKLOG as applicable; no security or ingestion gate is marked DONE.



### 2026-12-09 — Source-file workflow and catalogue foundation (IN PROGRESS)
**Backend**
- Added tenant-scoped source-file listing. Owners/admins see workspace files; other roles are restricted to explicitly assigned business IDs. Storage paths and storage disks are not returned.
- Added a read-only CSV preview endpoint: verifies workspace/business access and AVAILABLE file state; accepts CSV only; strips UTF-8 BOM; rejects blank/duplicate headers and excessive columns; returns up to 25 rows with row-level shape flags. Preview is explicitly marked `preview_only=true` and `posting_enabled=false`. No financial or inventory posting occurs.
- Added regression tests for file listing tenant isolation, no storage-path disclosure, CSV preview tenant isolation, duplicate headers and no persistence side effects.
- Added initial catalogue schema for workspace units, business products and manually confirmed aliases, with composite tenant foreign keys, scoped unique keys and creator/audit metadata.
- Added unit/product/alias API endpoints with active-workspace/business checks, normalized uniqueness, workspace/business row locks and audit events.
- Added catalogue tests for creation, duplicate unit/SKU/alias rejection, cross-workspace unit reference rejection and business isolation.

**Web and Android**
- Added owner account registration/sign-in, workspace creation/selection, business profile creation and multipart source-file upload workflows.
- Added recent source-file listing and read-only CSV preview panel/dialog in both clients.
- Added native Android document picker dependency; Android upload path uses multipart requests and workspace authorization.
- Client state is cleared immediately on workspace switch/sign-out to avoid showing previous tenant files during transitions.
- Web job passed on the latest observed client workflow; Android static analysis and widget tests passed in that run; APK build was still running at last check. Do not call Android CI complete until the workflow concludes successfully.
- API CI passed feature tests and MySQL migration/integration tests on an earlier candidate but failed the Docker readiness/CORS step because the workflow incorrectly checked `Access-Control-Expose-Headers` on a preflight response. The assertion was corrected to inspect an actual CORS GET response; latest API workflow remains pending.
- Catalogue migration/controllers/tests and CSV preview code have not yet received final green CI on the latest combined commit.

**Internal specialist review**
- Architecture/domain: no posting from preview; catalogue records are workspace/business scoped.
- Data: composite foreign keys prevent cross-workspace product/unit/alias references; SKU and alias normalization plus transaction locks guard duplicates.
- Security: file list/preview return no storage keys; preview checks business access; client clears previous-tenant state before loading another workspace.
- API: all new workspace routes have explicit permission middleware; CSV parser is bounded to 25 preview rows and 100 columns.
- Web/mobile: both clients use multipart uploads without setting a manual Content-Type boundary.
- QA: automated tests added; final combined CI still pending. These are internal review passes, not independent external agent reviews.

**Remaining ingestion/catalogue work**
- XLS/XLSX parsing; image/PDF OCR provider adapter and extraction provenance/confidence.
- Document versioning, deterministic arithmetic/schema validation, human correction/review/approve/reject and idempotent posting.
- Product aliases linked to supplier scope, confirmed unit conversion factors, supplier/customer master, purchase/receipt/return, sales/fulfilment/return, inventory movement ledger and weighted-average cost.
- No product/purchase/sales/inventory ledger postings are implemented by this slice.


### Catalogue extension status — 9 December 2026
- `LED-T001` remains IN PROGRESS: workspace units, business products, manual aliases, supplier/customer masters and confirmed unit conversions are implemented with API tests; latest combined CI still pending.
- Supplier/customer contact PII is intentionally deferred. Unit conversions require explicit owner confirmation and are revocable/audited; no automatic conversion inference.
- Next dependent work: supplier-product association and price history, purchase/receipt/return workflow, sales/fulfilment/return workflow, immutable stock movement ledger and costing. These are not implemented yet.


### 2026-12-09 — F2 supplier price intelligence foundation (IN PROGRESS)
- Added immutable supplier price observation records linked to workspace, business, supplier, product and measurement unit.
- Price observations require positive decimal-string prices, workspace base currency, explicit tax-inclusive flag, matching measurement dimension and a non-future observation timestamp (5-minute clock-skew allowance).
- Added request fingerprint uniqueness so exact duplicate submissions return the existing observation rather than duplicating price history.
- Added history endpoint with normalization to product base unit only when a confirmed unit conversion exists. Prices with no conversion are marked `UNIT_CONVERSION_REQUIRED`, not ranked as comparable.
- Lowest observed prices are grouped separately by tax-inclusive and tax-exclusive basis. FX conversion is explicitly not applied.
- Added web and Android unit/product setup and manual supplier price observation/history screens. Current client UI records prices in the product base unit; unit conversions are available via API and still need a polished UI workflow.
- Added API regression coverage for conversion-based price normalization, tax-basis separation, currency rejection, tenant isolation and duplicate idempotency. Web/mobile API client tests cover the new endpoints.
- Latest combined API and client CI are running. Prior client candidate web build exposed two TypeScript issues; both were corrected and a new workflow was started. The previous Android APK build was blocked by Maven Central HTTP 429; retry is pending.
- Not yet complete: supplier invoice linkage, quantity/pack history, freight/discount/tax treatment policy, trend/outlier detection, feature entitlement enforcement and independent acceptance review.



### 2026-12-10 — Immutable document revision history (implementation awaiting CI)
- Added tenant/business-scoped `business_document_revisions` with monotonically numbered immutable snapshots for intake, extraction, manual review, rejection and recording transitions.
- Added a read-only revisions endpoint guarded by the same business-access policy as document detail/history.
- Added a regression test asserting the intake, reviewed and recorded snapshots remain separately available and the recorded snapshot contains the final invoice number/status.
- No claim of task completion until the new migration, API, test suite and MySQL CI all pass.
- ING-T008 remains explicitly open: current approval creates a source-document record, not a purchase/sales/expense ledger or inventory movement. Those require the operational ledger domain model and must not silently change stock.


- Approval safety refinement: extraction/review re-check lifecycle state under row lock; approval requires a saved human review and blocks duplicate-linked invoices. Regression tests added; CI pending.


## 2026-12-10 — ING-T008 transaction posting implementation update
- Candidate implementation creates structured PURCHASE / SALE / EXPENSE transaction headers and normalized transaction lines from human-reviewed documents, with one transaction per source document.
- Posting is atomic with source-document recording and idempotent on repeated approval. No stock movement is generated by invoice approval.
- CI and MySQL migration validation are pending; keep ING-T008 IN PROGRESS until those pass and the remaining goods receipt, fulfilment and reversal workflows are implemented.

- Follow-up implementation: business transaction listing/read API now returns transaction headers and line details under workspace/business authorization; pagination and type/date filters included. CI pending.

- Transaction posting follow-up: tenant/business-scoped transaction listing and line-detail read API implemented; type/date filters and pagination added. Review readiness now reports missing required fields/line items and unsupported document types; duplicate invoice matching includes document type. CI and database migration execution are still unverified. ING-T008 remains IN PROGRESS pending full goods receipt, fulfilment, inventory and accounting workflows.


## 2026-12-10 — XLSX parser security follow-up
- ZIP parsing now rejects duplicate entry names, per-entry expansion above 20 MB, compression ratios above 200:1 for entries larger than 1 MB, archive expansion above 100 MB, macro/embedding/external-link entries and unsafe worksheet relationships.
- XML DTD/entity declarations are rejected. Added unit tests for compressed archive abuse, entity declarations and external worksheet links; configured PHPUnit to discover `tests/Unit` as well as feature tests.
- **Status: IN PROGRESS / NOT CI-VERIFIED.** The connected GitHub Actions interface reports no push workflow runs or commit statuses for the current API commits. Do not treat the tests as executed until CI or a local API environment runs them.


## 2026-12-10 — Inventory receipt foundation
- Added goods receipt header/line tables and immutable movement rows; exposed partial purchase receipt posting and current stock aggregation endpoints.
- Guardrails: purchase transaction only; source line must belong to purchase; product must be active in the same business; source unit must equal product base unit; cumulative receipts cannot exceed ordered quantity; idempotency key required; same-purchase receipt checks serialized by purchase-header lock.
- Added feature regression test for partial receipt, idempotent replay, over-receipt and stock balance.
- **Status: IMPLEMENTED, NOT EXECUTED / NOT CI-VERIFIED.** Runtime test, MySQL migration, static analysis and CI remain pending. This is only the first inventory slice; reversals, unit conversions, branches/warehouses, sales fulfilment, returns and concurrency verification remain open.


## 2026-12-10 — Inventory correction controls
- Added audited full goods-receipt reversal by appending compensating negative inventory movements. Original stock movement remains unchanged; one reversal per original movement is enforced. Reversal is blocked if current stock would become negative; repeated requests return the already-reversed result.
- Regression test now covers partial receipts, replay, excess receipt rejection, full reversal replay and recomputed on-hand stock.
- **Not CI-verified.** Migration alteration/foreign keys and feature test require execution on SQLite and MySQL 8. Next inventory work: verified unit conversions, stock movement history, sales fulfilment/stock-out and return workflows.


## 2026-12-10 — Stock movement history
- Added tenant/business-scoped paginated movement history with optional product and date filters; includes source receipt-line and reversal references. Regression test asserts the posted and compensating movement rows are visible.
- **Validation pending:** workflow #372 was cancelled before jobs became available; no pass claim. Re-run API CI on the latest code and verify both SQLite and MySQL migrations.


- Concurrency follow-up: receipt and reversal operations now lock affected product rows in deterministic ID order. MySQL multi-connection race tests remain required; do not treat SQLite tests as evidence of row-lock correctness.

- Latest API workflow run #376 (`48590206732`) for stock-mutation locking is pending; earlier run #372 was cancelled. Await #376 and fix any reported failure before treating this inventory slice as accepted.


## 2026-12-10 — Unit-aware inventory and sales fulfilment
- Purchase goods receipts apply confirmed product-specific purchase-unit → base-unit conversion and store source/base quantities separately.
- Sales fulfilment posts stock-out movements only against SALE transactions, supports partial fulfilment and idempotent retries, validates remaining ordered quantity and available stock under product locks, and supports audited compensating reversal.
- Added regression test for partial fulfilment, duplicate retry, over-fulfilment and reversal stock restoration.
- **Status: IMPLEMENTED / NOT EXECUTED.** PHP/PHPUnit/MySQL and CI evidence is pending. Returns, warehouse locations, cost layers/COGS, and concurrency verification remain outstanding.


## Provider-neutral AI and payment gateway workstream — owner-approved 13 December 2026

Canonical requirements: `docs/architecture/PROVIDER_ABSTRACTION_CONTRACT_v1.md`. These tasks are **BACKLOG** until implementation begins; this section records planned work, not completion evidence. No fixed AI or payment vendor is selected.

| Task ID | Task | Priority | Dependencies | Acceptance / deliverable | Status |
|---|---|---:|---|---|---|
| ARCH-T088 | Define canonical AI Gateway interface, request/response DTOs, capability declarations and normalized errors | P0 | Provider abstraction contract | Feature modules depend only on internal interface; fake-adapter contract tests pass | BACKLOG |
| ARCH-T089 | Implement provider/model registry and database-managed routing profiles | P1 | ARCH-T088 | Authorized operator can configure, validate, activate/deactivate and roll back providers/models without feature-code edits | BACKLOG |
| ARCH-T090 | Implement secure provider credential references, encryption/secret-manager integration, rotation and redacted audit | P0 | ARCH-T089; key-management controls | Secrets are write-only, never returned/logged/client-exposed; rotation and access tests pass | BACKLOG |
| ARCH-T091 | Implement AI adapter contract suite, first vendor adapter(s), capability-aware routing, approved fallback and resilience controls | P1 | ARCH-T088–090 | Fake and vendor sandbox contract tests pass; no unapproved fallback; bounded timeout/retry/rate/circuit-breaker behavior verified | BACKLOG |
| ARCH-T092 | Implement AI usage/cost telemetry, per-workspace quotas and provider health/operations controls | P1 | ARCH-T089–091 | Usage, latency, failures and available cost data are tracked without sensitive payloads; quota enforcement tested | BACKLOG |
| ARCH-T093 | Define canonical Payment Gateway interface and provider adapter contract suite | P0 | Provider abstraction contract; subscription domain model | Gateway-neutral checkout/status/refund/webhook DTOs and fake-adapter tests pass | BACKLOG |
| ARCH-T094 | Implement database-managed payment gateway registry, secure credentials and privileged activation controls | P1 | ARCH-T090; ARCH-T093 | Test/live config separated; secrets protected; activation and rollback audited | BACKLOG |
| ARCH-T095 | Implement provider-independent subscription/payment ledger integration, signed idempotent webhook inbox and reconciliation | P0 | ARCH-T093–094; plan/entitlement catalogue | Duplicate/replayed/out-of-order webhooks cannot duplicate/regress financial effects; gateway switch preserves subscriptions and entitlements | BACKLOG |

**Architecture rule:** F1–F10 and subscription modules must not call vendor SDKs/endpoints directly. They use the shared AI Gateway or Payment Gateway. Adding a provider should normally require a new adapter plus configuration, not edits to feature/domain code. Provider activation remains blocked until security, privacy/data-processing, operational monitoring and rollback gates pass.
