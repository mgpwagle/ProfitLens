# Controller → BO → Repository Architecture Review

**Review date:** 2026-12-18  
**Reviewed branch:** `main`  
**Baseline source-review commit:** `bdfd829eaa5aeed2786eea03044a9caaf5ff9434`  
**Latest implementation checkpoint checked:** `20580d18dd042885d66ee105d0cab79fe4c6260e` (main)  
**Scope:** API V1 controllers, Business Objects, workflow BOs/handler, repositories, registries, architecture tests and tenant-scope tests.

## 1. Executive verdict

**Architecture sign-off: NOT APPROVED.** The current code has useful pieces of the intended layering, but the end-to-end mapping is incomplete. In particular:

- API V1 controllers generally contain no direct `DB::` / `Schema::` calls (source scan), but many simply delegate the entire `Request` to workflow BOs. This is not a clean controller boundary.
- Several workflow classes remain under `BusinessObjects/Features`, extend or import the HTTP Controller, accept `Illuminate\Http\Request`, validate input, and create HTTP responses. One F1 workflow was moved to `Http/Workflows/Api/V1`, but it still has HTTP responsibilities (which is appropriate for a handler) and is not a BO.
- Six transactional components have substantial direct database access in their BOs and need dedicated repositories: SalesReturn, SalesFulfilment, GoodsReceipt, BusinessPayment, SupplierPrice and DocumentIntake.
- Shared BOs also use Eloquent directly or contain HTTP abort/response behavior. This includes Platform, Product, BusinessParty, WorkspaceMembership, WorkspaceScope and feature BOs F1/F2/F6/F8/F9.
- `TableRepository` and generated table repositories provide useful tenant-scoped primitives, but a generic table adapter is not a substitute for dedicated, domain-specific repositories for complex workflows.
- Existing architecture tests mostly check class presence, declared table registration, and absence of direct DB calls in controllers. They do not enforce clean BO boundaries, controller validation ownership, dedicated repository query ownership, or end-to-end component migration.
- Existing tenant-scope tests cover a few generic repository guards, not the full cross-workspace and cross-business authorization matrix for each workflow.

This is a **source-level review of the code fetched from the stated commit**. It is not a claim that the full test suite, MySQL integration suite, or CI passed. No code migration is certified by this review.

## 2. Required target architecture

| Layer | Must own | Must not own |
|---|---|---|
| API Controller / HTTP Workflow Handler | Authentication and request context extraction; request validation; authorization invocation; HTTP status, headers and response serialization; mapping domain errors to HTTP errors | SQL, query builder, Eloquent persistence, transaction orchestration, business calculations |
| Business Object (BO) | Use-case orchestration, business rules, eligibility, calculations, state transitions, domain-level errors/results | `DB::`, `Schema::`, Eloquent models/query builder, `Request`, response helpers, `abort()`, Controller inheritance, HTTP status codes |
| Dedicated Repository | Domain-specific reads/writes, query construction, row locks, persistence, transaction execution, database concurrency primitives | Business eligibility, policy decisions, calculations, HTTP behavior, choosing status codes |
| Shared infrastructure services | Cross-cutting capabilities such as authorization policy, audit, storage and entitlement, behind explicit interfaces | Becoming a hidden route for unrelated domain SQL or HTTP response generation |

**Important distinction:** repository methods may expose persistence facts (for example, `findPostedFulfilmentLinesForUpdate`, `sumPostedReturnsForFulfilmentLine`, `lockProducts`). The BO decides what those facts mean and whether the use case is valid.

## 3. API V1 controller inventory

The source scan found no direct `DB::` or `Schema::` use in the 23 API V1 controllers. This is positive, but not sufficient: many controllers pass the raw Request to a BO/workflow object, and several controllers still perform transport work inconsistently.

| Controller | Current BO / handler mapping | Review | Required change |
|---|---|---|---|
| AuthController | IdentityBusinessObject + AuthWorkflowBusinessObject | 🔴 Workflow BO is HTTP-coupled; controller contains the full auth endpoint surface | Move auth workflow out of BusinessObjects; controller extracts identity/session context, validates, calls clean auth use cases, maps domain outcomes to HTTP |
| BranchController | PlatformBusinessObject + BranchWorkflowBusinessObject | 🔴 Workflow BO imports Request and Controller | Move workflow to HTTP handler or split; keep branch rules in BO and persistence in repository |
| BusinessController | PlatformBusinessObject + BusinessWorkflowBusinessObject | 🔴 Workflow BO is HTTP-coupled | Same split; validation in controller, business creation rules in BO, SQL in repository |
| BusinessPartyController | BusinessPartyBusinessObject + BusinessPartyWorkflowBusinessObject | 🔴 Workflow BO is HTTP-coupled; core BO also has Eloquent and HTTP exception coupling | Move workflow to handler; remove Eloquent from core BO through dedicated party repository; domain errors only |
| BusinessPaymentController | BusinessPaymentBusinessObject | 🔴 BO directly owns DB queries, transaction logic, Request and HTTP behavior | Dedicated BusinessPaymentRepository; move validation/HTTP to controller; BO retains allocation, reconciliation and balance rules |
| ComplaintAnalysisController | F8ComplaintAnalysisBusinessObject + ComplaintAnalysisWorkflowBusinessObject | 🔴 Workflow BO is HTTP-coupled; F8 BO contains HTTP aborts and Eloquent | Move workflow to handler; F8 repository for case/event persistence; domain-only F8 BO |
| DecisionAssistantController | F10DecisionAssistantWorkflowBusinessObject + F10DecisionAssistantBusinessObject | 🔴 Workflow BO is HTTP-coupled; repository and BO both appear to own query/use-case responsibilities | Handler owns request/response; BO owns decision rules; repository owns F10 SQL and transactions; remove HTTP aborts from F10 BO |
| DocumentIntakeController | DocumentIntakeBusinessObject | 🔴 DocumentIntake BO is a controller-like class: Request, Controller dependency, DB, Storage/Log, response/abort | Split HTTP handler, DocumentIntake BO, dedicated DocumentIntakeRepository, and storage/extraction services with explicit contracts |
| ExpenseLeakDetectorController | F7ExpenseLeakWorkflowHandler + F7ExpenseLeakBusinessObject + F7ExpenseLeakRepository | 🟡 Workflow was moved to an HTTP handler; latest commit `20580d1` moved F7 persistence from generic table BO access into a dedicated repository and made the F7 BO repository-backed | Verify handler/controller wiring and domain-only BO; add/execute F7 tests for tenant scope, alert actions, transactions and regression behavior; require full CI green before acceptance |
| GoodsReceiptController | GoodsReceiptBusinessObject | 🔴 BO has direct DB/transaction/Request/HTTP behavior | Dedicated GoodsReceiptRepository; split controller transport from BO use cases |
| ProductController | ProductBusinessObject + ProductWorkflowBusinessObject | 🔴 Workflow BO is HTTP-coupled; Product BO uses Eloquent and HTTP abort/validation | Move workflow to handler; ProductRepository owns Eloquent/query operations; Product BO has domain rules only |
| ProductProfitabilityController | F6ProductProfitabilityBusinessObject + ProductProfitabilityWorkflowBusinessObject | 🔴 Workflow BO is HTTP-coupled; F6 BO contains HTTP aborts; repository already exists but must be sole SQL owner | Handler validates dates/context; BO calculates report; ProductProfitabilityRepository owns all data retrieval |
| ProfitLeakageController | F1ProfitLeakageBusinessObject | 🟡 No direct DB in controller; BO contains Eloquent and HTTP exception behavior | Controller owns validation/response; F1 repository owns F1 persistence and related source reads; BO owns detection and threshold logic |
| SalesFulfilmentController | SalesFulfilmentBusinessObject | 🔴 BO has direct DB/transaction/Request/HTTP behavior | Dedicated SalesFulfilmentRepository and full vertical migration |
| SalesReturnController | SalesReturnBusinessObject | 🔴 BO has direct DB/transaction/Request/HTTP behavior | Dedicated SalesReturnRepository and full vertical migration; preserve idempotency, return quantity, COGS, inventory and reversal rules |
| SmartPurchasingController | F9SmartPurchasingBusinessObject + F9SmartPurchasingWorkflowBusinessObject | 🔴 Workflow BO is HTTP-coupled; F9 BO contains HTTP aborts | Handler owns validation/HTTP; dedicated F9 repository owns all SQL; BO owns replenishment/recommendation rules |
| SupplierPriceController | SupplierPriceBusinessObject + SupplierPriceWorkflowBusinessObject | 🔴 SupplierPrice BO has direct DB/Request/HTTP behavior; workflow BO is HTTP-coupled | Dedicated SupplierPriceRepository; handler owns validation/response; BO owns price history/business calculations |
| SupplierPriceIntelligenceController | F2SupplierPriceIntelligenceBusinessObject | 🔴 Controller itself performs access/validation/response work, while F2 BO contains HTTP aborts and persistence responsibilities | Standardize handler/controller boundary; F2 repository owns persistence; BO returns domain result and throws domain errors |
| UnitController | PlatformBusinessObject | 🟡 Controller validation/normalization is appropriately transport-side; Platform BO still has Eloquent/HTTP exception coupling | Keep request validation in controller; move unit persistence to PlatformRepository; domain errors from BO |
| WorkspaceController | PlatformBusinessObject + WorkspaceWorkflowBusinessObject | 🔴 Workflow BO is HTTP-coupled | Move workflow to handler; PlatformRepository owns workspace persistence |
| WorkspaceFileController | WorkspaceFileBusinessObject + WorkspaceFileWorkflowBusinessObject | 🔴 Workflow BO is HTTP-coupled and performs file/storage/response work | Move HTTP workflow to handler; retain file safety/storage in dedicated services; BO owns file use-case rules; repository owns metadata persistence |
| WorkspaceMembershipController | WorkspaceMembershipBusinessObject + WorkspaceMembershipWorkflowBusinessObject | 🔴 Workflow BO is HTTP-coupled; core membership BO uses abort helpers | Move workflow to handler; BO emits domain errors; WorkspaceMembershipRepository owns invitation/member persistence and transaction queries |
| WorkspaceScopeController | WorkspaceScopeBusinessObject | 🔴 Controller has validation/response (valid), but BO has HTTP aborts | Keep request/response in controller; BO uses domain errors; dedicated access repository owns grant persistence |

## 4. Six component BO → Repository migration register

These six are mandatory vertical migrations. A generic TableRepository wrapper does not satisfy this requirement.

| Component / BO | Current evidence at reviewed commit | Required dedicated repository ownership | BO changes required | Tests required |
|---|---|---|---|---|
| SalesReturnBusinessObject | 24 direct DB facade occurrences; Request and HTTP response/abort/validation in BO | SalesReturnRepository: sale/return lookups; idempotency lookup; fulfilment/source line reads and locks; returned quantity/COGS aggregates; product locks; return/line/movement writes; credit allocation checks; on-hand aggregates; reversal writes; list/currency reads; transaction execution | Remove Request, DB, response, abort and HTTP validation. Accept explicit workspace/business/user context and validated command DTO/array. Keep credit/quantity/COGS business calculations and eligibility decisions. | Partial return; over-return rejection; duplicate idempotency key; cross-business key collision; concurrent duplicate/over-return; reversal blocked by applied credit; reversal blocked by consumed stock; tenant isolation |
| SalesFulfilmentBusinessObject | 24 direct DB facade occurrences; Request and HTTP behavior in BO | SalesFulfilmentRepository: sale/source line reads and locks; product locks; fulfilment/idempotency reads; existing fulfilled quantity aggregates; fulfilment/line/movement writes; reversal and stock aggregates; transaction execution | Remove HTTP and DB dependencies; retain fulfillment quantity, inventory and cost rules in BO | Partial/full fulfilment; over-fulfilment; idempotency; concurrent fulfilment; reversal after stock consumption; cross-tenant |
| GoodsReceiptBusinessObject | 27 direct DB facade occurrences; Request and HTTP behavior in BO | GoodsReceiptRepository: receipt/source purchase reads and locks; receipt/idempotency reads; products and supplier-price reads; stock/cost aggregates; receipt/line/movement writes; reversal and movement queries; transaction execution | Remove HTTP and DB dependencies; retain receipt quantity/cost/status and reversal rules in BO | Receipt posting; duplicate receipt; quantity/cost invariants; stock reversal; concurrent posting; cross-tenant |
| BusinessPaymentBusinessObject | 45 direct DB facade occurrences; largest transport/HTTP coupling of six | BusinessPaymentRepository: payment/transaction/party lookups and locks; allocations; outstanding/available credit aggregates; balances; reconciliation records; payment/application/reversal writes; transaction execution | Remove Request, Controller/abort/response/validation and DB; retain allocation, reconciliation, overpayment, credit-note and reversal rules | Allocation limits; invoice/refund/credit-note application; reversal constraints; reconciliation lifecycle; concurrent allocations; duplicate/idempotency; cross-tenant |
| SupplierPriceBusinessObject | 16 direct DB facade occurrences; Request and HTTP validation/abort behavior | SupplierPriceRepository: product/supplier validation facts, supplier price history, inserts, percentile source rows and transaction execution where needed | Remove Request and DB; keep price normalization/percentile/business rules in BO; validation belongs to controller | Price history scope; valid supplier/product relationship; decimal precision; date ordering; percentile correctness; cross-tenant |
| DocumentIntakeBusinessObject | 41 direct DB facade occurrences; extends Controller and owns Request, HTTP, storage/log and extraction workflow | DocumentIntakeRepository: document metadata/status/history/revisions/transaction reads and writes, row locks, approval/rejection state persistence, transaction execution | Split into HTTP handler, clean DocumentIntake BO, repository and extraction/storage/scanning services. BO must not extend Controller or use Request/response/abort/DB/Storage facades. | upload lifecycle; duplicate intake; extraction failure/retry; review/approve/reject state machine; arithmetic validation; revision history; file ownership/tenant isolation; concurrency on approval |

**Ordering:** complete one row end-to-end and obtain passing targeted tests + full CI before beginning the next row. Recommended first component: SalesReturn (narrower business surface than BusinessPayment or DocumentIntake).

## 5. Workflow BO / HTTP handler migration

These classes currently live under `app/BusinessObjects/Features` but are transport/workflow handlers, not domain BOs.

| Current class | Current problem | Required destination / action |
|---|---|---|
| AuthWorkflowBusinessObject | Request + Controller dependency + HTTP response/validation | `app/Http/Workflows/Api/V1/AuthWorkflowHandler.php`; keep auth use cases in IdentityBusinessObject |
| BranchWorkflowBusinessObject | Request + Controller dependency | BranchWorkflowHandler; delegate business rules to Platform/Branch BO |
| BusinessPartyWorkflowBusinessObject | Request + Controller dependency | BusinessPartyWorkflowHandler; core party BO/repository own use case and persistence |
| BusinessWorkflowBusinessObject | Request + Controller dependency | BusinessWorkflowHandler; Platform BO/repository own workspace business creation |
| ComplaintAnalysisWorkflowBusinessObject | Request + Controller dependency | ComplaintAnalysisWorkflowHandler; F8 BO owns domain rules |
| F10DecisionAssistantWorkflowBusinessObject | Request + Controller dependency | DecisionAssistantWorkflowHandler; F10 BO owns assistant use cases |
| F7ExpenseLeakWorkflowHandler | HTTP request/response workflow belongs in HTTP layer | Keep handler in `app/Http/Workflows/Api/V1`; verify it delegates business decisions to F7 BO and does not duplicate persistence logic |
| F9SmartPurchasingWorkflowBusinessObject | Request + Controller dependency | SmartPurchasingWorkflowHandler; F9 BO owns planning rules |
| WorkspaceFileWorkflowBusinessObject | Request + Controller dependency and file/HTTP concerns | WorkspaceFileWorkflowHandler; use file services and WorkspaceFile BO |
| WorkspaceMembershipWorkflowBusinessObject | Request + Controller dependency | WorkspaceMembershipWorkflowHandler; membership BO owns membership rules |
| ProductWorkflowBusinessObject | Request + Controller dependency | ProductWorkflowHandler; Product BO owns product rules |
| ProductProfitabilityWorkflowBusinessObject | Request + Controller dependency | ProductProfitabilityWorkflowHandler; F6 BO owns report rules |
| SupplierPriceWorkflowBusinessObject | Request + Controller dependency | SupplierPriceWorkflowHandler; SupplierPrice BO owns price rules |
| WorkspaceWorkflowBusinessObject | Request + Controller dependency | WorkspaceWorkflowHandler; Platform BO owns workspace rules |
| F1ProfitLeakageWorkflowHandler | Already moved under HTTP workflows; currently accepts Request and returns HTTP responses | Keep as HTTP handler; move any remaining business rules out and ensure controller/route invokes handler consistently |

Do not rename a class and call the migration complete. Confirm the controller invokes the new handler, the handler calls BOs with explicit inputs, and no BO imports HTTP types.

## 6. Other BO findings

| BO | Current evidence | Required change |
|---|---|---|
| PlatformBusinessObject | Eloquent usage and HTTP abort/validation coupling | Add PlatformRepository for workspace/business/branch/unit persistence; replace HTTP aborts with domain exceptions/results |
| ProductBusinessObject | Eloquent usage and HTTP abort/validation coupling | Add ProductRepository; move all persistence; remove HTTP exceptions |
| BusinessPartyBusinessObject | Eloquent usage and ValidationException | Add BusinessPartyRepository; use domain exceptions/results |
| WorkspaceMembershipBusinessObject | Uses WorkspaceMembershipRepository but still contains abort helpers | Replace abort helpers with domain errors; preserve repository transaction/locking |
| WorkspaceScopeBusinessObject | HTTP abort helpers | Replace with domain errors; repository owns grant persistence |
| F1ProfitLeakageBusinessObject | Eloquent and HTTP exception dependency | Dedicated F1 repository for observation/settings/action/source data; BO retains detection and threshold logic |
| F2SupplierPriceIntelligenceBusinessObject | HTTP aborts; repository boundary not present for F2 persistence | Add F2SupplierPriceIntelligenceRepository; domain errors only |
| F6ProductProfitabilityBusinessObject | Uses ProductProfitabilityRepository but contains HTTP abort behavior | Remove HTTP coupling; ensure repository is sole SQL owner |
| F7ExpenseLeakBusinessObject | At `20580d1`, rewritten as a domain BO with injected `F7ExpenseLeakRepository`; generic table BO persistence removed | Implementation committed; still requires targeted tests, source-level boundary verification and full CI sign-off. Do not mark F7 accepted until those pass |
| F8ComplaintAnalysisBusinessObject | Eloquent and HTTP aborts | Add F8 repository for case/event persistence; domain errors only |
| F9SmartPurchasingBusinessObject | HTTP aborts; persistence currently via generic table BOs | Add dedicated F9 repository for query-heavy use cases; domain errors only |
| F10DecisionAssistantBusinessObject | Appears free of direct DB/HTTP dependencies; uses F10DecisionAssistantRepository | Repository HTTP abort helpers have been removed; quota denial is returned as persistence/use-case data and mapped to HTTP by the workflow handler. Architecture test added; CI validation remains unconfirmed |

## 7. Repository layer review

| Repository / abstraction | Current role | Review / required change |
|---|---|---|
| TableRepository | Generic fixed-table CRUD/query/transaction with tenant scope checks | Useful for simple tables; not sufficient as the only persistence API for transactional domain workflows. Keep tenant guards. Avoid placing business decisions here. |
| GeneratedTableRepositories | One-line table-name subclasses over TableRepository | Good table inventory/registration support, but these are generic adapters, not dedicated repositories for the six components. |
| QueryRepository + Repository contract | Generic workspace-scoped CRUD contract | Avoid using as a universal repository abstraction for domain workflows; consider limiting to simple table resources. |
| IdentityRepository | User/session/workspace identity persistence | Generally appropriate repository ownership; keep authentication/business policy in Identity BO/service, not SQL repository. |
| WorkspaceAccessRepository | Workspace, membership, business/branch access and entitlement queries | Appropriate persistence role; ensure authorization policy stays in WorkspaceBusinessAccess/domain policy layer. |
| WorkspaceMembershipRepository | Invitation token lock, member/grant reads and writes, invitation persistence, workspace-scoped transaction execution | Membership BO now delegates membership/invitation persistence to this repository instead of generic table BOs. Remaining HTTP abort/domain-error cleanup is tracked under shared BO cleanup; CI validation for this change is pending. |
| ProductProfitabilityRepository | Query-specific F6 data retrieval | Good direction; ensure it contains only SQL/data access and no HTTP aborts or business policy. |

## 8. Architecture test gaps

Existing `BusinessObjectArchitectureTest` checks:
- Registered table BO and repository classes exist.
- Feature BO table names match ArchitectureMap.
- Identity BO lacks Request and direct DB markers.
- API V1 controllers lack direct DB/Schema/Rule::unique/query markers.

These checks are too narrow. Add enforcement tests that fail if:

1. Any `app/BusinessObjects/**/*.php` file imports or references `Illuminate\Http\Request`, `Illuminate\Http\Response`, `App\Http\Controllers\Controller`, `response()->`, `abort()`, `abort_if()`, `abort_unless()`, or request validation methods.
2. Any BO uses `DB::`, `Schema::`, `Model::query()`, Eloquent persistence methods, or direct query builder access.
3. Any repository imports HTTP/controller classes, emits HTTP responses, uses abort helpers, or contains business-rule decisions.
4. Every controller's request validation is performed before calling the BO/handler, and no raw Request is passed into a BO.
5. Each complex component maps to its dedicated repository and no generic table repository is used to bypass domain query ownership.
6. Tenant scope is enforced for reads, writes, updates, deletes, joins, row locks and aggregate queries.
7. Controller → handler → BO → repository wiring is verified for every API route, not only class existence.
8. Each component has business-rule, integration, concurrency (where relevant), and cross-tenant tests.
9. API response shape/status and existing routes remain backward-compatible.

Static checks must be syntax-aware where possible. Simple substring checks can miss aliases, helper wrappers and indirect calls.

## 9. Tenant isolation and concurrency test matrix

| Area | Minimum required proof |
|---|---|
| Workspace boundary | A user/member in workspace A cannot read or mutate workspace B resources even with a valid resource UUID |
| Business boundary | A business-scoped operation cannot use a business from another workspace |
| Branch boundary | Branch access requires matching workspace + business + explicit branch grant according to policy |
| Joins | Every tenant-owned join includes matching tenant keys; joining on record ID alone is insufficient |
| Aggregates | Sums/counts for quantities, balances, allocations and stock are scoped to workspace + business + resource |
| Row locks | Lock queries are scoped before `lockForUpdate`; deterministic lock ordering is used for multi-product operations |
| Idempotency | Same key + same command returns the original result; same key + different tenant/resource is rejected |
| Concurrent writes | Simultaneous return/fulfilment/receipt/allocation cannot exceed quantities or balances |
| Reversal | Reversal cannot undo stock/credit/payment state that has already been consumed/applied |
| Authorization | OWNER/ADMIN still cannot access a business outside the selected workspace; member and branch allow-lists are tested |

## 10. Fix execution register

| Order | Work item | Exit criteria | Status at review |
|---:|---|---|---|
| 0 | Add architecture enforcement tests and tenant authorization regression tests | Tests fail on current violations and pass only after proper separation | 🔴 Open |
| 1 | SalesReturn vertical migration | Dedicated repository; clean BO; clean controller; business/integration/concurrency/tenant tests; full CI green | 🔴 Open |
| 2 | SalesFulfilment vertical migration | Same component exit criteria | 🔴 Open |
| 3 | GoodsReceipt vertical migration | Same component exit criteria | 🔴 Open |
| 4 | BusinessPayment vertical migration | Same component exit criteria, including allocation/reconciliation concurrency | 🔴 Open |
| 5 | SupplierPrice vertical migration | Same component exit criteria | 🔴 Open |
| 6 | DocumentIntake vertical migration | Same component exit criteria, including file safety and approval lifecycle | 🔴 Open |
| 7 | Move all workflow BOs to HTTP workflow handlers | All controller/handler responsibilities in HTTP layer; no workflow BOs remain under BusinessObjects | 🔴 Open |
| 8 | Clean shared BOs (Platform, Product, BusinessParty, Membership, Scope, F1/F2/F6/F8/F9/F10) | No DB/Eloquent/HTTP dependencies in BOs; dedicated repository boundaries | 🔴 Open |
| 9 | Complete repository audit and audit logging repository | SQL only in repositories; no HTTP/business policy in repositories | 🔴 Open |
| 10 | Route-to-layer mapping, full architecture tests and CI sign-off | All routes map correctly; all tests and CI jobs pass on the final main SHA | 🔴 Open |

**Rule:** Do not start the next numbered component while the current component's tests and full CI are not green. If a failure is caused by unrelated pre-existing code, document it and resolve it before claiming the component has passed CI.

## 11. Review limitations / validation evidence

- Source files were fetched from GitHub `main` at the commit recorded at the top of this document.
- Counts in this document are source-scan indicators, not test results. A count of zero direct DB calls in a controller does not prove a clean layer boundary.
- The six component BOs were inspected for direct DB, Request and HTTP coupling; the scan found material violations in all six.
- The controller inventory was scanned for DB/Schema usage, Request flow, HTTP helpers and BO imports.
- ArchitectureMap, feature/table registries, generic and dedicated repositories, and existing architecture/tenant-scope tests were inspected.
- **Not validated in this review:** runtime behavior, all route response contracts, actual MySQL locking behavior, full PHPStan/PHPUnit suite, Docker image/Compose/backup jobs, or full CI success.
- No component is approved for completion by this review.

## 12. Definition of done for each component

A component is complete only when all of the following are true:

- [ ] Controller/handler owns request parsing, authentication context, validation, HTTP status and response.
- [ ] Controller/handler does not perform SQL or persistence.
- [ ] BO has no Request, HTTP response, abort, Controller, DB facade, Schema facade, Eloquent model/query or direct persistence dependency.
- [ ] BO owns business rules and orchestration only.
- [ ] Dedicated repository owns component SQL, persistence, row locks and transaction execution.
- [ ] Repository contains no HTTP behavior and makes no business decisions.
- [ ] Tenant scope is present in every query/join/aggregate/write/lock.
- [ ] Business-rule tests pass.
- [ ] Integration tests pass against the configured test database.
- [ ] Concurrency/idempotency tests pass where relevant.
- [ ] Cross-tenant tests pass.
- [ ] API route and response compatibility tests pass.
- [ ] Full CI is green on the exact commit intended for completion.
- [ ] Evidence (commit SHA, CI run ID, job results and test names) is recorded.

---
**Final verdict: architecture migration remains open. Use this document as the fix register; do not treat it as an approval or completion certificate.**


## 13. Enforceable layer contracts and migration acceptance gate

The target architecture in Section 2 is normative for all API V1 features. Apply these rules to new code and every migration; do not treat them as guidance that can be waived by adding a wrapper.

### Controller / HTTP handler contract
- Extract authenticated user, workspace, membership and route identifiers from the HTTP request.
- Validate request shape and transport-level constraints before invoking the BO.
- Invoke authorization services and pass the resulting explicit actor/scope context to the BO.
- Pass validated scalar/array command data; never pass the Illuminate Request object into a BO.
- Map typed domain errors/results to the existing API status, headers and response body. Preserve existing route contracts unless an explicitly approved API change is required.
- No SQL, query builder, Eloquent persistence, transaction orchestration or business calculations.

### Business Object contract
- Be framework-independent at the transport and persistence boundaries.
- Accept explicit actor/scope identifiers and validated command data, not Request or HTTP objects.
- Orchestrate use cases and own eligibility, policy-independent business rules, calculations and state transitions.
- Consume repository facts and decide their business meaning. For example, compare requested return quantity with fulfilled quantity less posted returns; the repository only supplies the fulfilment rows and aggregate facts.
- Raise typed domain errors/results. Do not use HTTP status codes, validation/HTTP exceptions, abort helpers, response helpers, Controller inheritance, DB/Schema facades, Eloquent models or query builders.

### Repository contract
- Expose domain-specific persistence operations with explicit tenant/business scope in their inputs.
- Own query construction, joins, aggregates, row locks, writes, transaction boundaries and database concurrency primitives.
- Return persistence facts/records; do not decide eligibility, calculate credits/COGS, enforce business policy, map errors to HTTP or select status codes.
- Do not use generic TableRepository wrappers as a substitute for domain repositories for transactional workflows.

### Shared infrastructure contract
- Authorization, audit, storage, entitlement and similar cross-cutting services must be injected through explicit interfaces/contracts.
- Keep each service limited to its cross-cutting responsibility. A service must not become a hidden repository for unrelated domain tables or produce HTTP responses.

### Vertical migration is complete only when all gates pass
1. The controller/handler owns request extraction, validation, authorization invocation and HTTP mapping; it passes explicit validated inputs to the BO.
2. The BO contains no HTTP, framework request, database facade, schema facade, Eloquent or query-builder dependency.
3. The dedicated repository owns every database read/write, lock, aggregate query and transaction for that use case; repository methods expose facts rather than business decisions.
4. Existing route, response, permission, audit, accounting and idempotency behavior is preserved.
5. Tests cover success, invalid business states, duplicate/replay behavior, concurrency/locking, and cross-workspace/business/branch isolation as applicable.
6. Static architecture tests enforce the boundaries above, including negative assertions against forbidden imports/calls.
7. Targeted tests, MySQL integration tests and required CI jobs pass on the exact commit being certified.

**Baseline implementation status (from the source review):** the SalesReturn source rechecked on `main` at the baseline review still violated the BO and controller contracts: its BO accepts `Request`, calls `DB::`, performs HTTP validation/abort/response work, and its controller passes the raw request through. No SalesReturn vertical migration is certified by this document update. The other five transactional components and the workflow/shared-BO findings remain open until each is re-inspected and passes the same gates.


## 15. Live implementation checklist — updated 2026-12-18

This section is the operational fix list. Check a box **only after the code exists on `main` and the stated evidence has been verified**. A class/file being created is not completion. `[~]` means implementation is partially present but acceptance evidence is outstanding.

### A. F7 Expense Leak — implementation present, acceptance still open
- [x] Move F7 HTTP workflow out of the BusinessObjects layer into `F7ExpenseLeakWorkflowHandler` (implementation commit: `ff8e7b93162d003be3911dac6153bb4981006c67`).
- [x] Add `F7ExpenseLeakRepository` for tenant-scoped expense reads/writes, alert-action persistence and transaction/locking operations (commit: `20580d18dd042885d66ee105d0cab79fe4c6260e`).
- [x] Rewrite `F7ExpenseLeakBusinessObject` to use the dedicated repository rather than generic table persistence (same commit).
- [ ] Recheck the controller → handler → BO → repository call chain and confirm no stale workflow BO is referenced by routes/container bindings.
- [ ] Add/run tests for tenant isolation on every read/write/update/action, missing/inactive business, duplicate alert action, concurrent action updates and transaction rollback.
- [ ] Verify BO contains no Request/Controller/response/abort/DB/Schema/Eloquent/query-builder references; verify repository contains no HTTP behavior or business decisions.
- [ ] Run targeted F7 tests and record exact test names/results.
- [ ] Obtain green full CI on the exact final main SHA. Latest known run at this checkpoint: `50287432355`; PHPStan and PHP syntax steps completed successfully, feature tests were still running, and MySQL/transactional/Docker/backup steps were pending. **CI was not green/complete at the time checked.**
- [ ] Record final commit SHA, CI run/job conclusions and acceptance evidence before changing F7 to complete.

### B. Six mandatory transactional BO → dedicated repository migrations
Complete in order. Do not start the next component until the current component has targeted tests and full CI green, or a documented blocker is resolved.

#### 1. SalesReturnBusinessObject
- [ ] Create dedicated `SalesReturnRepository`; move all sale/return/source-line/idempotency reads and locks into it.
- [ ] Move returned-quantity and COGS source aggregates, product locks, credit-allocation checks and on-hand aggregates into repository queries.
- [ ] Move return, return-line, inventory-movement and reversal persistence plus transaction execution into the repository.
- [ ] Remove Request, DB/Schema, Eloquent/query builder, response/abort and HTTP validation from the BO.
- [ ] Make controller/handler validate and pass explicit actor/workspace/business/branch context and command data; never pass raw Request to BO.
- [ ] Preserve return eligibility, quantity/COGS/credit rules, idempotency and reversal safeguards in the BO.
- [ ] Add/run partial return, over-return, duplicate/replayed key, cross-business key collision, concurrent return, consumed-credit reversal, consumed-stock reversal and tenant-isolation tests.
- [ ] Verify route/response compatibility and full CI green on final SHA.

#### 2. SalesFulfilmentBusinessObject
- [ ] Create dedicated `SalesFulfilmentRepository` for source-line/product reads and locks, fulfilment/idempotency reads, fulfilled-quantity aggregates and stock/movement persistence.
- [ ] Move reversal/stock aggregates and transaction execution into the repository.
- [ ] Remove all DB/Request/HTTP/Eloquent/query-builder coupling from the BO; keep quantity, inventory and cost decisions in the BO.
- [ ] Make controller/handler pass explicit validated context/command data.
- [ ] Add/run partial and full fulfilment, over-fulfilment, replay/idempotency, concurrent fulfilment, cross-tenant and reversal-after-stock-consumption tests.
- [ ] Verify response compatibility and full CI green on final SHA.

#### 3. GoodsReceiptBusinessObject
- [ ] Create dedicated `GoodsReceiptRepository` for receipt/source-purchase reads and locks, idempotency, product/supplier-price facts and stock/cost aggregates.
- [ ] Move receipt/line/movement writes, reversal queries and transaction execution into the repository.
- [ ] Remove Request, DB/Schema, Eloquent/query builder and HTTP behavior from the BO; keep quantity/cost/status/reversal rules in the BO.
- [ ] Make controller/handler own validation, authorization invocation and HTTP mapping.
- [ ] Add/run posting, duplicate/replay, quantity/cost invariant, stock reversal, concurrent posting and cross-tenant tests.
- [ ] Verify response compatibility and full CI green on final SHA.

#### 4. BusinessPaymentBusinessObject
- [ ] Create dedicated `BusinessPaymentRepository` for payment/transaction/party reads and locks, allocations, outstanding/available-credit aggregates and balances.
- [ ] Move reconciliation reads/writes, payment/application/reversal persistence and transaction execution into the repository.
- [ ] Remove Request, Controller, DB/Schema, Eloquent/query builder and HTTP behavior from the BO.
- [ ] Keep allocation limits, reconciliation rules, overpayment/credit-note decisions and reversal eligibility in the BO.
- [ ] Add/run allocation-limit, invoice/refund/credit-note application, reversal constraints, reconciliation lifecycle, concurrent allocations, idempotency and tenant tests.
- [ ] Verify response compatibility and full CI green on final SHA.

#### 5. SupplierPriceBusinessObject
- [ ] Create dedicated `SupplierPriceRepository` for tenant-scoped product/supplier facts, price history, inserts and percentile source rows.
- [ ] Move transaction/persistence operations into the repository where required.
- [ ] Remove Request, DB/Schema, Eloquent/query-builder and HTTP coupling from the BO.
- [ ] Keep normalization, percentile calculations and domain decisions in the BO; keep transport validation in controller/handler.
- [ ] Add/run history scope, supplier/product relationship, decimal precision, date ordering, percentile correctness and tenant-isolation tests.
- [ ] Verify response compatibility and full CI green on final SHA.

#### 6. DocumentIntakeBusinessObject
- [ ] Replace controller inheritance and split HTTP responsibilities into `DocumentIntakeWorkflowHandler` (or consistently named HTTP handler).
- [ ] Make `DocumentIntakeBusinessObject` domain-only: no Request, Controller, response/abort, DB/Schema, Storage/Log facade or Eloquent/query builder.
- [ ] Create dedicated `DocumentIntakeRepository` for metadata, status, history, revisions, row locks, state writes and transaction execution.
- [ ] Extract storage, file scanning and document extraction behind explicit injected service contracts.
- [ ] Keep intake eligibility, extraction/review state transitions and arithmetic/business validation in the BO.
- [ ] Ensure file ownership is checked against workspace/business scope before read, download, extraction, replacement or deletion.
- [ ] Add/run upload lifecycle, duplicate intake, extraction failure/retry, review/approve/reject, arithmetic validation, revision history, cross-tenant file access and concurrent approval tests.
- [ ] Verify route/response compatibility and full CI green on final SHA.

### C. Workflow BOs that must live in the HTTP layer
For each item:
- [ ] Move/keep the request/response workflow in `app/Http/Workflows/Api/V1`.
- [ ] Update controller/route/container wiring to invoke the handler.
- [ ] Pass explicit validated values/context to BOs; do not pass raw Request.
- [ ] Remove the obsolete workflow BO class and stale imports/bindings.
- [ ] Add a wiring/architecture regression test and verify existing API response contracts.

Tracked handlers/workflows:
- [ ] Auth
- [ ] Branch
- [ ] Business
- [ ] Business Party
- [ ] Complaint Analysis (F8)
- [ ] Decision Assistant (F10)
- [ ] Expense Leak (F7) — handler exists; verify wiring and tests under Section A
- [ ] Smart Purchasing (F9)
- [ ] Product
- [ ] Product Profitability (F6)
- [ ] Supplier Price
- [ ] Workspace
- [ ] Workspace File
- [ ] Workspace Membership

### D. Shared BO cleanup and dedicated persistence boundaries
- [ ] **Identity/Auth:** remove framework validation exceptions and Eloquent model leakage from Identity BO; return domain results/errors and keep authentication policy in the appropriate service.
- [ ] **Platform (workspace/business/branch/unit):** use PlatformRepository for all persistence; remove Eloquent, Request and HTTP abort/validation from Platform BO.
- [ ] **Product:** create/use ProductRepository for all SQL/Eloquent; BO contains product rules only and emits domain errors.
- [ ] **Business Party:** use BusinessPartyRepository for persistence; remove Eloquent and ValidationException from BO.
- [ ] **Workspace Membership:** keep WorkspaceMembershipRepository as sole persistence owner; replace abort helpers with typed domain errors.
- [ ] **Workspace Scope:** move grant/access persistence to a dedicated repository; replace BO abort helpers with domain errors.
- [ ] **F1 Profit Leakage:** dedicated F1 repository owns observations/settings/actions/source reads; BO owns detection, thresholds and ranking rules only.
- [ ] **F2 Supplier Price Intelligence:** add/use F2 repository; remove HTTP aborts and persistence from BO.
- [ ] **F6 Product Profitability:** ProductProfitabilityRepository is sole SQL owner; remove HTTP aborts from BO.
- [ ] **F8 Complaint Analysis:** F8 repository is sole case/event persistence owner; remove Eloquent and HTTP aborts from BO.
- [ ] **F9 Smart Purchasing:** add/use dedicated F9 repository; remove generic table BO persistence and HTTP aborts from BO.
- [ ] **F10 Decision Assistant:** verify repository/BO separation, quota-denial domain result mapping, no BO HTTP coupling, and tests/CI on current main.
- [ ] **Audit:** confirm audit writes go through an explicit audit repository/service boundary and preserve tenant context; no unrelated domain SQL hidden in the audit service.

### E. Architecture enforcement and tenant/concurrency test coverage
- [ ] Add syntax-aware architecture test: no BusinessObjects import/reference Request, Response, Controller, response(), abort helpers or HTTP validation.
- [ ] Add architecture test: no BO DB/Schema facade, Eloquent model/query, persistence methods or direct query builder.
- [ ] Add repository boundary test: no HTTP imports/responses/abort and no business eligibility/calculation policy in repositories.
- [ ] Add controller/handler test: raw Request is never passed to a BO; validated command/context is passed instead.
- [ ] Add route wiring test for every API V1 route: controller → handler → BO → dedicated repository.
- [ ] Require dedicated repositories for complex transactional features; prevent generic TableRepository/generated adapters from bypassing this rule.
- [ ] Test workspace A cannot read/write workspace B resources even with a valid UUID.
- [ ] Test business/workspace mismatch and branch allow-list enforcement for all applicable reads and writes.
- [ ] Test tenant keys on joins and tenant-scoped aggregates (quantity, stock, balance, allocation, count/sum).
- [ ] Test row locks are tenant-scoped before lock acquisition and multi-row locks use deterministic ordering.
- [ ] Test idempotency key replay, changed-command replay rejection and cross-tenant key collision.
- [ ] Test concurrent return/fulfilment/receipt/payment allocation cannot exceed stock, quantity or balance.
- [ ] Test reversal cannot undo consumed stock, applied credit or reconciled/consumed payment state.
- [ ] Test OWNER/ADMIN do not bypass selected-workspace boundaries; test member and branch grants.
- [ ] Add API route/response compatibility tests for status, headers and payload shape.
- [ ] Run targeted PHPUnit tests, MySQL migration/integration tests, PHPStan and PHP syntax/format checks.
- [ ] Run full CI and record successful job conclusions against the exact final main SHA.

### F. Final release / sign-off
- [ ] Re-scan every API V1 controller, workflow handler, BO and repository on the final main SHA.
- [ ] Confirm no workflow BO remains under `app/BusinessObjects`.
- [ ] Confirm no BO contains forbidden HTTP or persistence dependencies.
- [ ] Confirm each complex workflow has a dedicated repository and all SQL is owned there.
- [ ] Confirm tenant isolation, accounting invariants, idempotency and concurrency tests pass.
- [ ] Confirm all API routes and response contracts remain compatible.
- [ ] Confirm full CI (including MySQL, Docker Compose and backup/restore jobs) is green.
- [ ] Publish final evidence: main commit SHA, CI run URL/ID, job results, test names and any explicitly accepted residual risks.

**Status convention:** `[ ]` = not done / not evidenced; `[~]` = implementation exists but validation or acceptance is incomplete; `[x]` = implementation and required verification are complete. Do not convert a task to `[x]` based only on class/file creation or a passing syntax check.
