### 2026-12-13 — F10 deterministic evidence retrieval foundation (IN PROGRESS)

- Added `DecisionAssistantController` and `GET /api/v1/workspace/businesses/{businessId}/decision-assistant/context`, gated by the F10 entitlement and `records.read` permission. It verifies active business access and applies workspace + business filters to every source query.
- Initial adapters expose only aggregate record counts for entitled F6 product fulfilments, F7 posted expenses and F8 complaint cases. Unentitled sources return LOCKED; absent tables return NEEDS_SETUP; empty periods return NOT_ENOUGH_DATA. The endpoint returns explicit period-scoped aggregate evidence references and does not expose customer/staff/document content.
- F9 is explicitly returned as UNVERIFIED and never queried because it remains parked. Model/provider generation remains disabled; recommendations remain empty until grounded answer generation and numeric verification are implemented.
- Added F10 feature tests for fail-closed entitlement, F9 exclusion, provider-disabled contract and reporting-period validation. The latest commit has no associated workflow run visible yet; tests are NOT claimed passed.
- F10 remains IN PROGRESS. Next: run API CI, correct any failures, add evidence-backed deterministic answer/abstention contract and conversation/feedback persistence, then web/mobile experience and quota enforcement.

### 2026-12-13 — F10 AI Business Decision Assistant started (IN PROGRESS)

- F9 is parked at the owner's direction; no F9 completion claim is made and F9 outputs are not treated as trusted F10 inputs until F9 independently passes its acceptance gate.
- Started F10-T001 and created `docs/F10_AI_BUSINESS_DECISION_ASSISTANT.md` defining supported question families, prohibited actions, evidence-linked answer contract, permission-aware retrieval, freshness/readiness/abstention states, privacy controls and acceptance gates.
- F10 is read-only and advisory. It has no authority to purchase, message suppliers, pay, change prices/staff, post ledgers or modify inventory.
- No AI provider is assumed configured or approved. Deterministic evidence retrieval/ranking comes first; provider generation stays disabled until privacy/security and configuration approval.
- Next implementation slice: inspect actual available feature output APIs and permission services, then build the scoped evidence packet/retrieval contract before adding model generation or chat UI.

### 2026-12-12 — F7 Expense Leak Detector started (IN PROGRESS)
- Inspected the current schema and confirmed there is no distinct posted-expense ledger. Existing purchase/sales transactions and approved document snapshots are not safe substitutes for expense postings; F7 will not treat all purchases as expenses or analyze unposted documents.
- Added `docs/F7_EXPENSE_LEAK_DETECTOR.md` with category taxonomy, audited correction workflow, conservative duplicate rules, comparable-period spike criteria, recurring-series evidence, entitlement boundaries and acceptance tests.
- F7-T001 is IN PROGRESS. Remaining F7 tasks stay pending until the canonical expense source ledger and lifecycle exist. No expense alerts are claimed live yet.

### 2026-12-12 — F6 Product Profitability Analysis implementation complete (OWNER ACCEPTANCE PENDING)

- Implemented immutable base-unit cost snapshots on purchase receipts, historical weighted-average COGS on sales fulfilment, exact original-COGS return reversals (including final partial-return rounding residual), and cost-preserving compensating inventory movements.
- Added tenant/business-scoped product categories and assignment endpoints, plus the entitlement-protected profitability API and web dashboard. The report includes gross sales, discounts, returns, net sales, COGS, gross profit, margin, contribution share, monthly trends, category grouping, cost coverage, readiness, calculation timestamp and fulfilment/transaction source references.
- Correctness fixes: fulfilment COGS uses inventory movements available on the fulfilment date; returns are attributed to the original fulfilment cohort even when posted after the report period; reversed records are excluded; mixed currencies and out-of-range periods are rejected; incomplete cost evidence suppresses profit.
- Added golden integration scenarios covering receipt → fulfilment → late return with discounts and separately recorded tax (net sales 90.00, COGS 10.00, gross profit 80.00), plus zero-margin and negative-margin outcomes across dated cost changes. Category grouping, contribution share, monthly trend, duplicate categories and period bounds are asserted.
- API CI run #502 (`48926335542`, commit `d751c432`) passed PHPStan, syntax/Pint, all 88 feature tests, MySQL migration smoke, MySQL transactional integration, API container build, Docker Compose readiness and encrypted backup/isolated restore. Web/Android run #165 (`48924367508`, commit `43911862`) passed web contract tests/build, Flutter analysis/widget tests, Android debug APK and Docker-emulator smoke.
- F6-T001 through F6-T007 are marked DONE. Remaining gate is owner-local acceptance with real business records and browser/device feedback; no production-readiness or capacity claim is made.


### 2026-12-10 — CSV/XLSX parser validation evidence (IN PROGRESS)
- XLSX parser was hardened to normalize ZIP entry separators and use bounded, non-network XML parsing while preserving worksheet cell references and inline-string handling. An attempted stricter namespace child traversal exposed empty cell references in the XLSX fixture; it was reverted to the verified SimpleXML element access path.
- Latest API run #349 (`48471810172`, commit `32139c5d`) passed PHPStan, PHP syntax/Pint, all feature tests including CSV/XLSX extraction and formula-free worksheet fixture, MySQL migration smoke, MySQL transactional integration, API container build, Compose readiness and encrypted backup/restore.
- Current deterministic formats: CSV and XLSX. Legacy XLS, PDF and images still require the configured external extraction provider. The provider remains disabled by default until owner approval and credentials are supplied.


### 2026-12-10 — Native XLSX invoice extraction (IN PROGRESS)
- Added `XlsxInvoiceParser` using bounded ZIP/XML parsing, first-sheet relationship resolution, shared/inline strings, Excel date-style conversion, and safe conversion into the common CSV invoice mapper. Formula cells, error cells, external links, embedded objects, macros, path traversal, oversized archives and excessive rows/columns are rejected; formulas are never executed.
- The document extraction endpoint now routes XLSX to the deterministic parser without requiring an external provider. CSV remains deterministic; image/PDF and legacy XLS use the configured provider adapter.
- Added a generated XLSX fixture test for invoice header/line extraction and no-auto-post. CI now installs the PHP zip extension. Latest XLSX parser candidate CI is pending.
- Remaining: legacy binary XLS parser/provider coverage, PDF/image OCR provider approval, multi-page and low-quality documents, malformed/zip-bomb corpus tests, mobile inline preview and actual accounting/inventory ledger posting.


### 2026-12-10 — Deterministic CSV invoice extraction (IN PROGRESS)
- Added `CsvInvoiceParser` for CSV invoice exports. It maps common supplier/invoice/date/currency/line-item/tax/total header aliases, strips UTF-8 BOM, rejects blank/duplicate headers and malformed row shapes, caps input at 20 MB/100 columns/500 line items, validates numeric strings without floating-point conversion, and records source row references.
- CSV extraction now uses the deterministic parser even when the external OCR provider is disabled. It stores values with confidence 1.0 for directly mapped fields, keeps the document in `NEEDS_REVIEW`, and does not create any business record. Non-CSV formats continue through the explicitly configured HTTP provider adapter.
- Added a feature test for CSV extraction, source row provenance and the no-auto-post boundary. Latest CSV parser commit and CI are pending.
- Still pending: native XLS/XLSX parsing, PDF/image OCR provider configuration and accuracy evaluation, multi-page/low-quality samples, and ledger integration.


### 2026-12-10 — Ingestion hardening and verified CI (IN PROGRESS)
- Invoice arithmetic now uses `Brick\\Math\\BigDecimal` with explicit HALF_UP 2-decimal rounding rather than binary floating point for line extensions, subtotal, tax and grand-total checks.
- Duplicate intake now recovers from a concurrent unique-fingerprint insert by returning the existing document. Rejection state changes and audit events now commit in one transaction under a row lock.
- Added inline PDF/image preview endpoint and web viewer; preview is limited to PDF/JPEG/PNG/WebP, checks workspace/business authorization, emits preview audit events, and sends private/no-store, nosniff and sandbox CSP headers.
- API run #344 (`48469048812`, commit `c7bfd92c`) passed PHPStan, PHP syntax/Pint, feature tests, MySQL migration smoke, MySQL transactional integration, API image build, Docker Compose readiness and encrypted backup/restore. Web/Android run #151 (`48468507029`, commit `3176640d`) passed web client tests/build, Flutter static analysis, widget tests, debug APK build and Docker-emulator smoke. The cache-header assertion initially failed because Laravel normalizes header order; the assertion was corrected and the current API run is green.
- Remaining Phase 2 blockers: provider approval/credentials and representative samples; deterministic CSV/XLS/XLSX parsing; OCR accuracy and multi-page/low-quality tests; mobile source preview; visual confidence/coordinate overlays; complete revision snapshots; and posting approved records into actual purchase/sales/expense/inventory ledgers. The current approved record is an immutable source-document snapshot, not an accounting or stock movement.


### 2026-12-10 — Original PDF/image preview for human verification (IN PROGRESS)
- Added tenant/business-authorized `GET /workspace/files/{fileId}/preview`, limited to PDF/JPEG/PNG/WebP, with private/no-store, nosniff, sandbox CSP and preview audit event. Unsupported file classes are rejected rather than rendered inline.
- Web review panel now fetches the original file through the authenticated API and displays PDF/image beside editable invoice fields; object URLs are revoked when the selected document changes or the panel unmounts.
- Added regression coverage for safe MIME allowlist and cross-workspace preview denial. API/web CI for this latest change is pending.
- Mobile inline preview is still pending; PDF/XLS/XLSX parsing, OCR provider selection, accuracy evaluation and ledger posting remain open.


### 2026-12-10 — Extraction trigger, confidence evidence and document activity history (IN PROGRESS)
- Added `GET /workspace/businesses/{businessId}/documents/{documentId}/history`, returning scoped audit activity for intake, extraction, review, rejection and recording. The API uses workspace/business authorization and exposes actor/time/event metadata only.
- Added web and Android client calls for extraction. The web review panel exposes a Run AI extraction action, confidence/source-reference evidence and activity history. Android review dialog exposes the extraction action and activity events. Extraction is still unavailable until the operator configures an approved provider.
- Added regression tests for same-file SHA-256 intake deduplication, document history tenant isolation, provider-fake extraction remaining unverified, review/approval idempotency and arithmetic mismatch blocking. API CI run #338 (`48467161562`, commit `76607360`) passed PHPStan, syntax/format, feature tests, MySQL migration and transactional tests, API image, Compose readiness and encrypted backup/restore.
- Current UI still lacks original-document inline preview and coordinate overlays; field confidence is shown as structured evidence, not visual bounding boxes. XLS/XLSX/CSV deterministic parsing and actual provider selection/accuracy testing remain incomplete.


### 2026-12-10 — Provider-neutral extraction adapter (IN PROGRESS)
- Added `DocumentExtractionService` and `config/document_extraction.php`; extraction is disabled by default. Enabling requires server-side endpoint/token configuration. Production endpoint must be HTTPS.
- Added `POST /workspace/businesses/{businessId}/documents/{documentId}/extract`. It sends the original file only to the explicitly configured provider, validates invoice.v1 output, persists field confidence/source references, recalculates arithmetic/duplicate warnings and leaves the document in `NEEDS_REVIEW` with `automatic_posting=false`. Provider errors return a safe 503 response and do not log source content.
- Added `docs/DOCUMENT_EXTRACTION_PROVIDER_CONTRACT.md` with the multipart and JSON schema contract. This is an adapter contract, not an active OCR service. No vendor or data-processing region is selected; owner approval, endpoint, credentials and representative redacted samples are still required.
- Added a provider-fake feature test to assert extracted data remains unverified and no business record is created. API CI for this change is pending.
- Remaining: deterministic CSV/XLS/XLSX parsing, PDF/image rendering/preview, OCR vendor integration and accuracy evaluation, field confidence/source-coordinate UI, document event-history view, and actual ledger posting.


### 2026-12-10 — Web and Android manual review clients (IN PROGRESS)
- Commit `4f89e02c10cc2043ab368e7a88cf70c3b471624b` adds web API contracts and a manual document review panel; commit `11980cc8db2a590151513218c0b5e8d9d2f25d5d` fixes import/nullable-state issues. Web CI run #146 (`48465013706`) passed API client tests and TypeScript/Vite production build.
- Commit `accb7aad7cc98eea824cd38fd888c033c37255a5` adds Android review form, correction payload, reject action and explicit approve confirmation. Commit `671ed4b929c21c44954e1f2531260759a11395fa` fixes PUT request syntax. Android CI run #148 (`48466215290`) passed Flutter static analysis, widget tests, debug APK build and Docker-emulator smoke test.
- API CI run #336 (`48465013708`, commit `11980cc8`) passed PHPStan, PHP syntax/format, feature tests, MySQL migration smoke, MySQL transactional integration, API image build and Docker Compose readiness.
- Current UI is a manual review experience: no provider-generated OCR values or source-page coordinates are available. User must manually verify the bill and line items. The web editor uses structured header fields plus JSON line-item editing; Android has a corresponding form. Side-by-side original document preview, better line-item grid and full document-history viewer remain open.
- Phase 2 remains IN PROGRESS. No XLS/XLSX/PDF/image parser or OCR provider is active. Approval creates an idempotent source-document snapshot only, not purchase/sales/expense or inventory-ledger movements.

\n### 2026-12-10 — G3 document intake/review foundation (IN PROGRESS)\n- Commit `930c6ef06b7a1bb87602fc8e3e94289b43fcce58` adds a tenant/business-scoped document intake lifecycle over existing private workspace uploads: document queue/detail, source-format classification by extension, SHA-256 duplicate intake detection, manual review/edit of invoice header and line items, deterministic line/subtotal/tax/grand-total checks, reject and approve actions.\n- Approval runs in a DB transaction under a row lock and creates one unique `business_document_records` source snapshot per document; retries return the existing record. Audit events are emitted for intake, review, reject and record creation. Cross-workspace access is constrained through workspace and business authorization.\n- Safety boundary: OCR is deliberately NOT represented as active. Intake payload reports `NOT_CONFIGURED`; all values must be manually entered/reviewed. Approved snapshots are not yet purchases, stock movements, sales ledger entries or expense postings. The financial/inventory ledger posting adapters remain blocked on ledger schema and accounting rules.\n- Added `DocumentIntakeWorkflowTest` for human-review requirement, approval idempotency and arithmetic mismatch blocking. API workflow #333 (`48464420424`) is validating this commit; no pass claim until it completes.\n- Remaining for full Phase 2: safe parsing of PDF/images/XLS/XLSX/CSV; actual OCR/extraction provider and field confidence/source coordinates; robust duplicate invoice normalization/concurrency; tax/rounding policy; web and Android review UX; immutable audit history view; integration to purchase/sales/expense/inventory ledgers; multi-page/low-quality/malformed test evidence. Owner inputs still needed: OCR provider approval and redacted representative documents.\n\n# ProfitLens — Continuous Execution & Blocker Log

**Repository:** mgpwagle/ProfitLens  
**Branch:** main  
**Owner directive:** 9 December 2026 — continue implementation across the complete product, including all ten feature modules; record every issue and owner decision required; do not stop at a design-only milestone.

## Operating rules

1. Work in small, verifiable slices. Inspect current code and contracts before changing files.
2. For each slice: plan → implement → run relevant automated checks → inspect failures → fix → rerun → update this log, task backlog and project context log.
3. Commit directly to `main`, consistent with the repository's solo-owner workflow. Do not overwrite concurrent changes or force-push.
4. Do not mark a task DONE without implementation, regression evidence, green relevant CI and documentation.
5. Never invent external architect-agent reviews. Where no independent agent integration is available, perform and label separate architecture, security, data, API, web/mobile and QA review passes as internal reviews.
6. Do not claim owner device/browser testing, live provider integration, legal approval, production deployment, production DR, penetration testing or 100k-user capacity without evidence.
7. If a missing owner decision blocks safe implementation, record it under **Owner input required** with a precise question and continue with independent, non-blocked work.
8. AI/OCR is untrusted; no financial or inventory posting without deterministic validation and human approval. Tenant isolation, immutable ledgers, idempotency and auditability are mandatory.

## Delivery sequence

### A. Platform and release blockers
- [ ] TENANT-02 — final current-surface scope review; route, file, queue, job and workspace-suspension negative tests.
- [ ] OPS-02 — structured redacted logs, correlation IDs, queue/file/readiness signals, alert routing and runbooks.
- [ ] SEC-01 — production security configuration, CORS/CSRF/headers/rate-limit review, key/storage controls, independent human review.
- [ ] AUTH-01 — owner email-flow acceptance after local environment is available.
- [ ] AUTH-02 — web and Android expiry/revocation integration plus replay/concurrency tests.
- [ ] OPS-01 — production-like isolated recovery drill and RPO/RTO, retention, off-site copy and key escrow decisions.
- [ ] P1 owner-local Docker/web/MySQL smoke test (deferred by owner; do not block independent work).

### B. Ingestion and trusted operational foundation
- [ ] Secure upload lifecycle and tenant-scoped private file access.
- [ ] Image/PDF/XLS/XLSX/CSV intake, fingerprinting, duplicate detection and safe parsing.
- [ ] OCR/provider adapter, extraction provenance/confidence, arithmetic and schema validation.
- [ ] Human review/correction/approve/reject workflow; idempotent posting.
- [ ] Product, aliases, units, pack conversions and supplier/customer masters.
- [ ] Purchase, goods receipt, purchase return and supplier price history.
- [ ] Sales fulfilment, sales returns and Z-report aggregate reconciliation.
- [ ] Immutable inventory movement ledger, stock counts, adjustments and costing.
- [ ] Expenses, payments, receipts, allocations, refunds, credits and bank matching.
- [ ] Customer, workforce/shift and complaint records with approved access controls.

### C. Ten feature modules — each requires API, UI, data readiness, evidence drill-down, tests and entitlement enforcement
- [ ] F1 AI Profit Leakage Detector
- [ ] F2 Supplier Price Intelligence
- [ ] F3 Customer Retention Analysis
- [ ] F4 Cash-Flow Analysis
- [ ] F5 Employee Productivity Analysis
- [ ] F6 Product Profitability Analysis
- [ ] F7 Expense Leak Detector
- [ ] F8 Customer Complaint Analysis
- [ ] F9 Smart Purchasing Assistant
- [ ] F10 AI Business Decision Assistant

### D. Shared product and release
- [ ] Account/business profile, workspace and branch workflows.
- [ ] Plans, feature catalogue, entitlements, quotas and usage metering; no live billing until owner decisions.
- [ ] Notifications, reports/exports, audit, privacy and data deletion.
- [ ] Web responsive QA and Flutter Android implementation/device QA.
- [ ] Performance, accessibility, localization, monitoring, backup/restore, support and pilot readiness.
- [ ] Close each feature against BRD acceptance criteria; no blanket completion claims.

## Current baseline (verified from repository at start of this directive)

- Current main HEAD: `043c7198d9ae9c65d1f0a7415343b4ac9fc0aa54`.
- G3 P1 hosted Docker/API/web/DB CI passed; owner-local smoke test deferred.
- AUTH-01 automated CI passed; local email-flow verification remains open.
- AUTH-02 backend CI passed; web/Android client integration and replay/concurrency evidence remain open.
- TENANT-02 API CI #220 passed; final scope review and future resource-family controls remain open.
- OPS-01 encrypted MySQL backup/isolated restore round-trip passed in hosted CI #224; production-like recovery drill and operational decisions remain open.
- OPS-02 and SEC-01 are backlog.
- G2 is owner-approved as a design gate, not independent specialist or production sign-off.
- No production deployment, production customer data, independent penetration test, OCR benchmark corpus, live payment integration or measured 100k-user capacity is established.

## Architect review protocol

For each meaningful slice, record findings under these lenses:
- Product/domain correctness and BRD alignment
- Data model, MySQL constraints and migration safety
- API/auth/RBAC/tenant isolation
- Financial and inventory ledger integrity/idempotency/concurrency
- AI/OCR trust boundaries, privacy and prompt-injection
- Web/mobile usability and client contract
- Test coverage, CI, operations and recoverability

These are internal review passes unless a named independent human reviewer or connected external agent actually supplies a report.

## Owner input required

No new blocking owner question has been confirmed at log creation. Add each question here with:
- ID and date
- exact decision needed
- why implementation is blocked
- safe interim assumption (if any)
- affected task IDs

## Execution entries

### 2026-12-09 — Owner's continuous-work directive
- Captured request to continue across the full product and all ten features, recording blockers for owner review.
- First active slice: TENANT-02 final scope review, then OPS-02 and SEC-01; continue into ingestion/ledger foundation and feature modules in dependency order.
- Limitation: this chat cannot run unattended or continue committing after the active session ends. Work can proceed while the session is active; no overnight/background execution is implied.
- No implementation task is marked complete by this log entry.

### 2026-12-09 — OPS-02 implementation slice: request correlation and queue signals
- Added global API request correlation middleware. It accepts only a bounded safe `X-Request-ID`, otherwise generates a UUID; returns the ID in the response header; logs method, path, status/workspace and duration without request bodies, query strings, credentials or exception messages; clears log context after each request to prevent cross-request leakage in long-lived workers.
- Configured JSON-formatted stderr logging by default.
- Extended `profitlens:queue-health` to emit structured operational log events, including critical events for unsupported monitor configuration and threshold failures. Added a five-minute scheduled check and a critical log event when the scheduled command fails.
- Added `docs/operations/OBSERVABILITY.md` describing request correlation, queue health, health endpoint boundaries and production alerting still required.
- Added feature tests for accepted/rejected correlation IDs, context cleanup and JSON formatter default. Existing queue health tests cover configured queue tables, unsupported drivers and payload non-disclosure.
- Internal review findings: request ID validation blocks newline/control injection; log payload intentionally excludes request/response bodies and exception messages; request context is explicitly cleared; queue summary is aggregate-only. Production log aggregation, metrics, alert delivery, paging ownership and real incident drills remain unimplemented.
- **Status: IN PROGRESS — CI evidence pending.** Do not close OPS-02 until the latest API workflow passes and a production-like alert-delivery drill is completed.
- Current execution HEAD when this entry was drafted: `527f53d2098446a14da6175f02dd64dc3cd8578f` (later commits may supersede this).


### 2026-12-09 — Ingestion and security hardening carry-forward
- Extended the secure workspace file upload allowlist to include legacy XLS spreadsheets and added a tenant-scoped upload regression test. This is upload acceptance only; spreadsheet parsing/import, OCR and review-to-ledger posting are not implemented by this change.
- Added API baseline response headers: `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`; API responses are marked `Cache-Control: no-store`; HSTS is emitted only for secure requests in production (without assuming subdomain policy).
- Exposed `X-Request-ID` through CORS so browser clients can read the correlation identifier; added a hosted CORS assertion.
- Added exception-response correlation propagation so handled API errors also return `X-Request-ID`; added a 500-response regression test.
- **Internal review:** no CSP is applied to API/download responses because this service does not serve the web UI and CSP on file responses may disrupt document handling. Production origin allowlist, TLS termination/proxy trust, CSP for the actual web origin, external monitoring and independent security review remain release requirements.
- **Owner input required (not blocking local implementation):**
  - `OPS02-OWNER-01`: choose production log/metrics provider, alert delivery destination and named on-call/incident owner. Safe interim assumption: no external provider or paging integration is enabled.
  - `SEC01-OWNER-01`: confirm production web/API origin domains and TLS termination/reverse-proxy topology so CORS, HSTS and trusted-proxy policy can be locked. Safe interim assumption: local origins only; production exposure remains disabled.
  - `INGEST-OWNER-01`: select OCR/AI provider or approve a provider-neutral adapter with a later provider choice; supply representative redacted image/PDF bills and XLS/XLSX/CSV samples. Safe interim assumption: no live OCR provider and no automatic posting.
- Current main HEAD when this entry was drafted: `e7022dc6b2694dd9ced04f22b67a75d270048088`.
- CI for the final combined code slice remains pending; no pass claim is made.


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


### 2026-12-09 — Catalogue extension: supplier/customer masters and confirmed unit conversions
- Added business-scoped supplier and customer master tables and APIs. The initial records contain code and display name only; contact email/phone are intentionally not collected in this first slice.
- Supplier/customer creation normalizes codes, serializes writes under active workspace/business locks, checks duplicate codes transactionally and emits audit events.
- List responses normalize code field names and expose only active business-scoped records.
- Added product unit conversion history with explicit owner confirmation: one `from_unit` equals a positive decimal factor of `to_unit`; both units must belong to the workspace and share the same measurement dimension. Conversion factor is accepted as a decimal string (up to 8 decimal places) to avoid float precision loss.
- Conversion replacement is audited: confirmed conversions cannot be overwritten; owner must revoke the existing conversion and add a replacement. Revoked records remain in history.
- Added tests for supplier/customer creation/listing, duplicate code rejection, cross-workspace business isolation, data minimization, conversion dimension checks, duplicate prevention, revoke/replacement and audit records.
- Added web and Android supplier/customer master setup forms and API clients; client regression tests cover list/create operations.
- **CI evidence:** API candidate commit `e7ee3557` passed the complete G3 API workflow, including PHP/static checks, feature tests, MySQL migrations/integration, API image build, Docker Compose startup/readiness and corrected actual-response CORS check. This candidate predates supplier/customer/unit-conversion extensions. Latest API workflow for the extensions is pending.
- **Android CI:** web job passed; Flutter analyze and widget tests passed on the latest client candidate. Android APK build failed during Gradle dependency download because Maven Central returned HTTP 429 (rate limit); not a source compilation error. Retry after rate-limit cooldown is required. The file-picker/secure-storage dependency conflict was resolved by upgrading file_picker to 12.3.0 and flutter_secure_storage to 11.2.0.
- Current extension status: implementation + tests added; latest API/client CI pending. Do not mark catalogue task DONE until current workflows pass.
- Owner input still needed later: approve canonical unit vocabulary, whether supplier/customer contact fields are needed, and any sector-specific supplier/customer identifiers. Safe interim: manually maintained code/name only, no personal contact data.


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


### 2026-12-09 — F2 trend, outlier and source-evidence extension
- Supplier price comparison now ranks the **latest observation per supplier and tax basis**, rather than selecting the lowest historical observation. Historical observations remain visible.
- Added per-supplier previous/latest normalized price and percentage direction (UP/DOWN/UNCHANGED).
- Added robust outlier screening using median absolute deviation (3× MAD), evaluated separately by tax basis and only when at least five comparable suppliers exist in that basis. Otherwise API explicitly returns `INSUFFICIENT_DATA`.
- Supplier price observations may optionally reference an AVAILABLE CSV source file and row number. The API validates workspace, business, file state, CSV type and row number; file identity and row are included in the idempotency fingerprint and audit metadata.
- Added composite workspace/file foreign key and file deletion guard: a CSV source file referenced by retained supplier price evidence cannot be deleted. History returns file name and source row, never storage paths.
- Web and Android supplier-price screens now support selecting a CSV source and row and show trend/outlier evidence. These are user-entered/confirmed observations; CSV values are not yet automatically extracted into prices.
- Regression tests added for source row provenance, cross-business file rejection, source-file retention, latest supplier ranking, trend calculation, tax-basis separation and outlier data sufficiency.
- Current implementation remains IN PROGRESS pending latest API/client CI. F2 acceptance still requires source invoice line extraction, quantity and pack-size history, discounts/freight/landed-cost basis, review notes/status and full BRD evidence drill-down.


### 2026-12-09 — F2 quantity, discount and evidence refinements
- Supplier price observations now retain observed quantity and gross quoted unit price plus explicit per-unit discount. Both use decimal-string API inputs; discount must be lower than gross price.
- Comparable net unit price is calculated as `(gross quoted unit price - discount per unit) / confirmed base units per quoted unit`, using DECIMAL SQL arithmetic. Quantity is retained as evidence context and does not multiply the per-unit price.
- Idempotency fingerprint now includes quantity, discount and optional source CSV row.
- Web and Android forms capture quantity and per-unit discount, and show gross, net normalized price, quantity, tax basis and source row.
- Regression tests cover discount normalization and reject a discount that erases the entire gross price.
- F2 remains IN PROGRESS: purchase invoice line ingestion, freight/landed cost, supplier-product history from approved invoices, data coverage/outlier interpretation and owner acceptance remain open.



### 2026-12-10 — Immutable document revision snapshots (awaiting CI)
- Added migration `2026_12_10_000012_create_business_document_revisions.php` with workspace/business/document foreign keys and a unique per-document revision number.
- Document intake, extraction, manual review, rejection and approval now capture immutable structured snapshots inside the same database transaction as the state change. Snapshots retain parsed fields, line items, confidence/source references, validation findings and review version; original file bytes are not copied.
- Added a tenant/business-authorized revisions endpoint, wired the web review panel to display immutable revision history, and added a regression test covering intake → review → recorded history.
- This is a code candidate only until CI validates PHP syntax/static analysis, feature tests and MySQL migration/transaction behavior. ING-T008 is not closed: source-document approval is not a purchase/sales/expense or stock ledger posting.


### 2026-12-10 — Review/approval race and invoice duplicate safeguards (awaiting CI)
- Extraction and manual review now re-lock the document row and re-check its lifecycle state inside the write transaction, preventing a delayed extraction/review request from restoring a document after it has been recorded.
- Supplier + invoice-number duplicate candidates are now linked through `duplicate_of_id`; a linked duplicate is blocked from approval until resolved.
- Approval now requires a saved human review (`reviewed_at`) and rejects duplicate-linked documents, in addition to existing arithmetic/required-field checks.
- Added regression tests for duplicate invoice linking/approval blocking and the human-review-before-approval gate.
- Prior revision-history candidate passed PHPStan, PHP syntax/formatting, feature tests, MySQL migration smoke and MySQL transactional integration; API image/Compose/backup steps were still running at the last check. This follow-up is not yet tested.


### 2026-12-10 — ING-T008 structured transaction posting candidate (CI pending)
- Added a dedicated business transaction header and line-item schema linked one-to-one to the approved source document. Transaction type is explicitly PURCHASE, SALE or EXPENSE; source document and transaction line records are tenant/workspace scoped with composite foreign keys and idempotent source-document uniqueness.
- Approval now writes structured transaction header and line rows in the same database transaction as the source-document record, audit event and immutable revision. Repeated approval returns the existing transaction identifier.
- Explicitly does not change inventory: purchase invoices are not goods receipts and sales invoices are not fulfilment. Stock movements remain blocked until separate receipt/fulfilment evidence and workflows exist.
- OTHER/unknown document types cannot be posted as operational transactions.
- Added regression assertions for transaction header and line persistence.
- **Status: IN PROGRESS — candidate not yet committed or CI-tested.** Expense receipt mapping currently uses the common counterparty field; accounting journal, payment allocation, goods receipt, fulfilment, returns and inventory movement ledger remain separate work.

- Follow-up: added a tenant/business-scoped, paginated transaction read endpoint with type/date filters and line details; regression test verifies a recorded purchase can be read back. The transaction migration namespace escaping was corrected after source inspection. CI validation is still required.

- Follow-up hardening: duplicate invoice matching is now scoped to the same document type as well as tenant/business/supplier/invoice number; review responses no longer report approval-ready when mandatory header fields, line items or a supported operational document type are missing.
- Transaction read endpoint is tenant/business scoped, paginated, supports transaction type/date filters, and returns normalized line details.
- Latest inspected main commit: b74f6ade150edecf29cf2d7e561cf2dd793f6727. GitHub Actions has not produced a run or status for the API-content commits through the connected GitHub workflow interface; no CI pass is claimed. Migration and test execution remain unverified.
- Remaining external acceptance gates: select/configure OCR provider and supply redacted representative PDF/image/XLS/XLSX/CSV bills. Legacy XLS binary parsing is not implemented in the local deterministic parser. Goods receipt, sales fulfilment, inventory movements, accounting journals, payment allocations and reversal workflows remain separate pending domains; invoice approval intentionally does not mutate stock.


### 2026-12-10 — XLSX parser security hardening (IN PROGRESS)
- Hardened ZIP inspection against duplicate/ambiguous entry names, oversized individual entries, excessive compression ratios, expanded archive size, external worksheet relationships and unsafe worksheet targets. XML parsing now rejects DTD/entity declarations and remains non-networked.
- Added three regression tests for zip-bomb-style compression, XML entity declarations and external worksheet relationships. Added `tests/Unit` to the PHPUnit test suites; before this change the new unit tests would not have been discovered by the configured test runner.
- **Validation status:** source and test files were re-fetched from GitHub after commit and visually inspected. No PHP runtime, PHPUnit, Pint, PHPStan, MySQL migration or CI workflow run is available for these latest commits. The connected GitHub Actions run lookup returns no push runs/statuses for the commits, so this slice is NOT marked passed.
- Next checks: execute `vendor/bin/phpunit`, Pint and PHPStan in API CI; inspect any failure and fix before closing. XLSX parsing remains limited to the first worksheet and 500 data rows/100 columns. Legacy XLS, PDF/image OCR, sample-based accuracy and owner/provider approval remain open.
- Latest code/config commit at this entry: `38b4a5e4af2390abea8055b12ae337240cfae597`.


### 2026-12-10 — Purchase goods receipt and stock ledger slice (IN PROGRESS)
- Added migration `2026_12_10_000014_create_goods_receipts_and_inventory_ledger.php` for goods receipt headers/lines and append-only inventory movement records. Receipt lines are linked to an approved purchase transaction line and a business product.
- Added `POST /workspace/businesses/{businessId}/transactions/{transactionId}/goods-receipts` and `GET /workspace/businesses/{businessId}/stock`. Posting accepts partial receipts, rejects non-purchase transactions, enforces tenant/business ownership, requires a product in the same business, requires purchase unit = product base unit (until a confirmed conversion is explicitly applied), prevents cumulative over-receipt, and uses a required idempotency key. Purchase-header row locking serializes partial-receipt quantity checks for the same purchase.
- Stock is calculated from signed inventory movement rows, not edited balances. A feature regression test covers two partial receipts, idempotent replay, over-receipt rejection and final on-hand quantity.
- **Validation status: NOT EXECUTED.** Source files and routes were re-fetched from GitHub after commits, but PHP/PHPUnit/MySQL runtime is not available in this session and GitHub Actions has not produced a run/status for these commits. Migration compatibility, tests and static analysis remain unverified.
- Important remaining controls before production: receipt reversal/correction workflow (append compensating movements), purchase-unit conversion application, branch/warehouse locations, sales fulfilment/stock-out, return handling, concurrency tests on MySQL, and an audit/report view for movement history. No claim of production inventory readiness.
- Latest implementation commit: `aa51ba199c71e7931eab8c4c4d2a0d86f74a8dfc`.


### 2026-12-10 — Inventory receipt reversal (IN PROGRESS)
- Added migration `2026_12_10_000015_add_inventory_movement_reversals.php`: inventory movement reversal references are unique and linked to the original movement; receipt headers retain reversal actor/time/reason; receipt-origin movement link is nullable for compensating rows.
- Added audited `POST /workspace/businesses/{businessId}/goods-receipts/{receiptId}/reverse`. Reversal appends negative compensating movements; it does not edit/delete the original ledger entries. It refuses reversal when current on-hand stock is insufficient, and repeated reversal requests are idempotent.
- Extended the goods-receipt feature test to verify reversal, replay and resulting stock quantity.
- **Validation remains NOT EXECUTED / NOT CI-VERIFIED.** In particular, migration 000015's foreign-key/column alteration needs execution against both MySQL 8 and the SQLite test database before acceptance. PHP/PHPUnit/static-analysis runs are still unavailable; GitHub Actions API workflow run #372 (`48589953074`) was created for commit `3d4d9a4d011e5f1482bf8dc86671a1e5f20f4075` and is **PENDING** at last check; no pass/fail claim yet.
- Latest code/test commit before migration-order fix: `f7de182340db3d9728c6d804caa7bd79c1ec385f`; latest API workflow candidate: `3d4d9a4d011e5f1482bf8dc86671a1e5f20f4075`.


### 2026-12-10 — Stock movement history and CI follow-up (IN PROGRESS)
- Added tenant/business-scoped, paginated `GET /workspace/businesses/{businessId}/stock/movements` with product/date filters and source/reversal movement identifiers. Added regression assertions for movement count and reversal movement type.
- API workflow run #372 (`48589953074`) was created for migration-order commit `3d4d9a4d011e5f1482bf8dc86671a1e5f20f4075` but GitHub later marked it **CANCELLED** before jobs were available. The subsequent controller/route/test commits do not currently show a completed run. No CI pass is claimed.
- Latest code/test commit: `24659cad15b5e53fff68208a1f0b3b42128255d9`. Run the API workflow against this final inventory slice and inspect SQLite + MySQL migration results before acceptance.


### 2026-12-10 — Stock mutation serialization follow-up (IN PROGRESS)
- Goods receipt posting and receipt reversal now lock affected product rows in sorted product-ID order before stock-affecting writes/checks. This serializes receipts from different purchase invoices and reversals touching the same product, reducing concurrent over-receipt/negative-stock races on MySQL.
- This concurrency guard still requires real MySQL integration tests; SQLite in-memory tests cannot establish row-lock behavior. Latest controller commit: `0c104e5bada1078504dc198f4ffd86cd48f2285e`.


- Follow-up CI observation: API workflow run #376 (`48590206732`) was created for controller commit `0c104e5bada1078504dc198f4ffd86cd48f2285e`; it remains **PENDING** at the latest check. Run #372 was cancelled and is superseded by #376. No successful validation claim until #376 completes.


### 2026-12-10 — Inventory unit conversions and sales fulfilment (IN PROGRESS)
- Fixed a missing `GoodsReceiptController` route import that would have prevented route class resolution; verified the import is present in the current routes file.
- Purchase receipts now resolve the invoice unit, apply only a confirmed product-specific conversion to the product base unit, persist both source and base quantities plus conversion reference, and post base-unit stock movements. Same-unit receipt uses a factor of one.
- Added sales fulfilment tables and endpoint: `POST /workspace/businesses/{businessId}/transactions/{transactionId}/fulfilments`. It only accepts SALE transactions, validates source transaction lines, serializes by sales transaction and product locks, supports partial fulfilment/idempotency, applies confirmed product unit conversions, aggregates requested quantities per product, checks stock availability, and posts negative base-unit inventory movements atomically.
- Added audited sales fulfilment reversal endpoint; it appends compensating positive movements and is idempotent. Added feature regression coverage for partial fulfilment, replay, over-fulfilment, stock deduction and reversal restoring stock once.
- **Validation: NOT EXECUTED.** Latest sources/routes/tests were fetched back from GitHub for inspection, but no PHP/PHPUnit/MySQL runtime was executed and no CI result is yet confirmed for these new commits. Do not mark these changes passed until CI or local API tests run.
- Open inventory controls: sales return/credit-note workflow, controlled opening-balance import, warehouse/location support, negative-stock policy decision, movement valuation/cost layers, concurrent MySQL integration tests, and review of new migration rollback paths. Inventory quantities are unit-aware but inventory valuation/COGS is not yet implemented.
- Latest implementation/test commit: `acd9243d99769a4139da370a70496cd38f74817c`.

### 2026-12-12 — PAY-01 to PAY-10 high-level implementation handoff
Owner decision: treat the payment feature set as implemented at the current high-level scope so the owner can begin end-to-end testing. Do not hold the whole feature set open for cosmetic refinements; collect concrete test feedback and tune in a follow-up pass.

| ID | Feature | Current high-level scope |
|---|---|---|
| PAY-01 | Customer receipts | Full/partial receipt capture and invoice allocation |
| PAY-02 | Supplier payments | Full/partial supplier payment capture and invoice allocation |
| PAY-03 | Payment allocation | One payment can be allocated across multiple invoices |
| PAY-04 | Advances | Unallocated payment balances and later allocation |
| PAY-05 | Credit-note adjustment | Apply/reverse sales-return credit against a sales invoice |
| PAY-06 | Refunds | Customer refund linked to an available posted sales-return credit; supplier refund can be recorded, but supplier-credit-note linkage is not yet implemented |
| PAY-07 | Outstanding balances | Invoice paid, credit-adjusted and outstanding balances |
| PAY-08 | Duplicate/reconciliation controls | Idempotency, duplicate bank-reference guard and manual bank reconciliation/unreconciliation |
| PAY-09 | Audit/reversal | Audited payment and credit-application reversal; reconciled payments must be unreconciled before reversal |
| PAY-10 | Tenant security | Workspace/business authorization and tenant-scoped invoice relationship constraint |

**Handoff status: HIGH-LEVEL IMPLEMENTATION READY FOR OWNER TESTING; NOT YET OWNER-ACCEPTED OR PRODUCTION-VERIFIED.**
- Owner will perform the end-to-end workflow test and provide observations/defects for a focused refinement pass.
- Latest code commit at handoff: `83ff42cfc9b9bc873bee18b26dd5af2827a2468a`.
- GitHub Actions for this final code candidate had not completed at the time of handoff. Automated test, MySQL migration/integration, concurrency, and production operational verification must not be represented as passed.
- Explicit known scope gap: supplier refunds are currently captured as refund payments but are not applied to a supplier credit-note/debit-adjustment record. Implement that linkage when the supplier return/credit-note domain workflow is added or after owner feedback.
- Other refinements (bank statement import/matching, richer refund workflows, accounting journal integration, reconciliation reports and UI polish) are follow-up scope, not blockers to beginning the agreed owner test.


### 2026-12-13 — F10 evidence panel implementation (IN PROGRESS)
- Added typed web API client for the tenant-scoped decision-assistant context endpoint.
- Added and mounted the F10 evidence-first panel in the business workspace. It supports reporting-period selection, source readiness/status, available record counts, evidence references and explicit limitations.
- The panel does not invent recommendations: it clearly states that current API mode is deterministic evidence availability only and provider generation is disabled.
- F10 remains incomplete: no grounded question/answer endpoint, calculation-backed source citations, confidence/abstention engine, owner-confirmed action workflow, conversation history, feedback capture, or complete Growth/Pro quota enforcement.
- CI evidence: API workflow run #610 failed at PHP syntax validation in the existing F9 migration `2026_12_12_000041_add_f9_source_idempotency.php` (unexpected fully qualified name `\\Database` at line 3). F9 remains parked; this blocker is recorded rather than silently changing F9. New API run #613 and web/Android run #190 are still running; no pass is claimed.
- Latest F10 web commits: `7692e3196f301cdb8f92cd3fab98b335f9b7b168`, `2de28965b29ec8cb05ae58cf90f32d02922e4dc2`, `3a92afb10f909b6680172e6ca853743a1d52d831`.


### 2026-12-13 — F10 grounded workflows and plan controls (IN PROGRESS)
- Added F10 schema for tenant/business-scoped conversations, messages, feedback, owner decision proposals and usage events; extended F10 feature entitlements with plan tier and monthly quota.
- Added deterministic F7 posted-expense total and F8 complaint count/status answers. Expense sums use exact decimal arithmetic and reject mixed-currency aggregation. Unsupported questions and missing data abstain with zero confidence and no fabricated citations.
- Added formula/version, source table/reference, business ID, period, freshness and confidence metadata to supported answers.
- Added server-side Growth/Pro policy: explicit tier assignment required; Growth is limited to posted-expense questions, Pro also permits complaint analytics. Default monthly question limits are 100 for Growth and 1,000 for Pro, overridable on the entitlement record. Usage reservation is serialized with an entitlement-row lock.
- Added conversation persistence/history, feedback, owner/admin proposal confirmation/dismissal (decision record only; no business action), secured routes and rate limits.
- Added web and Flutter F10 question/answer screens; web surfaces history and evidence, Flutter surfaces answers, citations, feedback and proposal review.
- Added feature tests for F7 calculation/citation, abstention, history, feedback, quota, missing tier and cross-workspace access. CI exposed and fixed escaped route newlines, PHP namespace escaping, and Flutter analyzer lint; latest API and mobile workflows are still running as of this log entry.
- Remaining gates: inspect actual latest CI results; resolve any PHPStan/API/MySQL failures; add role-restricted and concurrency tests; surface mobile conversation history; complete additional approved source adapters for sales/revenue, margins, cash flow, retention, supplier, inventory and employee analytics; complete owner end-to-end testing. Do not mark F10 done.
