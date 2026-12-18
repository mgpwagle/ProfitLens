# ProfitLens — Repository-wide Code Review

**Review date:** 18 December 2026  
**Repository:** `mgpwagle/ProfitLens`  
**Branch:** `main`  
**Reviewed HEAD:** `66bae47af866ff5f1cd86ab16e7096cf3fe9e30c`  
**Review type:** Repository inventory plus focused source review of API architecture, persistence, tenancy/security, migrations, tests, web/mobile clients and local operations.  
**Status:** Findings recorded; this is not an acceptance or production-readiness sign-off.

## Executive verdict

**Overall: NOT READY FOR ACCEPTANCE.**

The repository has meaningful foundations: MySQL migrations, workspace-scoped records, role/entitlement middleware, private-file handling, deterministic business calculations, feature tests, web/mobile clients and CI workflows. However, the requested architecture is not consistently implemented, the generic persistence abstraction has tenant-scope weaknesses, some business objects still depend on HTTP or database facades, and the latest API CI run had not completed at the time of review.

The earlier controller scan showing no direct DB facade calls in the 23 API V1 controllers is not proof of the required architecture. It only establishes that those specific patterns were not found in those controller files.

## P1 — Must fix before acceptance

### 1. Generic table persistence does not enforce tenant scope on every write

**Evidence**
- `services/api/app/Repositories/TableRepository.php`
  - `insert()` accepts any non-empty attributes and does not require a workspace/business scope.
  - `upsert()` calls `updateOrInsert($identity, $values)` without requiring or validating a tenant scope.
- `services/api/app/BusinessObjects/AbstractFeatureBusinessObject.php`
  - `createTableRow()` forwards attributes directly.
  - `upsertTableRow()` checks table ownership but does not require tenant identifiers in the identity or values.

**Impact**

The generic layer can be called without a workspace/business boundary. Individual feature methods may currently pass scoped attributes, but the abstraction itself does not make tenant isolation mandatory. A future caller can accidentally create or update a row outside the intended tenant. This is a high-risk isolation defect in a multi-tenant application.

**Required fix**
- Define per-table scope metadata (workspace, business, branch where applicable).
- Require tenant scope for insert, update, delete, query and upsert.
- Reject conflicting tenant values in attributes/identity.
- Make upsert identity include the required tenant keys and rely on matching unique constraints.
- Add cross-tenant negative tests for each generic write operation.

### 2. Business Object layer still contains HTTP responsibilities

**Evidence**
- The 15 audited `*WorkflowBusinessObject.php` classes still extend `App\Http\Controllers\Controller`.
- They import/use `Illuminate\Http\Request`, validation, `abort()`/HTTP abort helpers and `response()->json()`.
- Examples: `F1ProfitLeakageWorkflowBusinessObject.php`, `F7ExpenseLeakWorkflowBusinessObject.php`, `F8 ComplaintAnalysisWorkflowBusinessObject.php`, `F9SmartPurchasingWorkflowBusinessObject.php`, `F10DecisionAssistantWorkflowBusinessObject.php`, `ProductProfitabilityWorkflowBusinessObject.php`.

**Impact**

These are controller/workflow adapters placed in the BO directory, not plain business-logic objects. The current extraction has moved methods but has not completed the separation of HTTP transport, business rules and persistence.

**Required fix**
- Controllers own Request parsing, validation and HTTP status/response envelopes.
- BOs accept typed input DTOs/primitives and return domain results or domain exceptions.
- Repositories own persistence and transactions.
- Keep response compatibility with contract tests while migrating one feature at a time.

### 3. Database access is not consistently behind repositories

**Evidence**
- `services/api/app/BusinessObjects/Features/IdentityBusinessObject.php` uses `DB::transaction()` and `DB::table()` directly for registration, login/session lifecycle and membership lookup.
- `services/api/app/Http/Middleware/ResolveWorkspace.php` queries workspaces with `DB::table()` and uses the Eloquent membership model.
- `services/api/app/Services/WorkspaceBusinessAccess.php` and `FeatureEntitlementService.php` query the database directly.
- `F10DecisionAssistantRepository.php` correctly owns most F10 SQL, but it also raises HTTP abort responses from the repository.

**Impact**

There is no single enforceable persistence boundary. Database operations are spread across repositories, business objects, middleware and services. Repository-level policy and testing cannot reliably govern all access.

**Required fix**
- Move identity/session persistence to dedicated repositories.
- Put workspace and entitlement reads behind repository/policy interfaces.
- Keep middleware limited to orchestration and HTTP denial.
- Replace HTTP aborts in repositories with typed persistence/domain exceptions.

### 4. Controller-to-BO migration is incomplete

**Evidence**
- The 23 API V1 controllers have no detected direct `DB::`, `Schema::`, `Rule::unique` or `->query()` calls in the earlier controller scan.
- However, several controllers still contain endpoint workflows, validation, response formatting or business decisions rather than being thin delegates. Examples include `AuthController`, `BusinessPaymentController`, `DocumentIntakeController`, `ProductController`, `SmartPurchasingController`, `WorkspaceMembershipController` and `WorkspaceScopeController`.
- Some routes use workflow BO wrappers while other routes call feature/platform BOs directly.

**Impact**

“No direct DB call” is a narrower condition than “controller delegates all business logic to BO”. The architecture request is not yet met consistently.

**Required fix**
- Complete a controller/action inventory.
- For every action, identify the owning use-case BO and repository.
- Keep only request validation/response mapping in controllers.
- Add architecture tests that fail when controllers contain DB access or feature business logic.

### 5. API CI is not yet green on the reviewed HEAD

**Evidence**
- Run `50264986758` failed PHPStan with three errors: two undefined `$bo` references in `F6ProductProfitabilityBusinessObject.php`, and a missing `BigDecimal` import in `ProductProfitabilityWorkflowBusinessObject.php`.
- Fixes were committed in `47e72c68` and `66bae47a`.
- The API run for reviewed HEAD `66bae47a`, run `50264998472`, was still **in progress** at review time.

**Impact**

The code changes have not yet earned a passing CI result. No claim is made that PHPStan, feature tests, MySQL migration/integration tests, Docker, or backup/restore passed on this HEAD.

**Required fix**
- Wait for run `50264998472` to finish.
- Fix any new failures and rerun against the final commit.
- Record the exact SHA, test counts, skipped steps and workflow conclusion.

## P2 — Important gaps

### 6. Persistence/HTTP coupling and exception boundaries need cleanup
`F10DecisionAssistantRepository.php` calls `abort_unless()`/`abort_if()`. `F1ProfitLeakageBusinessObject.php`, `F8ComplaintAnalysisBusinessObject.php`, `F9SmartPurchasingBusinessObject.php` and `F6ProductProfitabilityBusinessObject.php` also use HTTP abort helpers in business logic. Repositories/BOs should return domain outcomes or throw typed domain exceptions; HTTP translation belongs at the API boundary.

### 7. F3, F4 and F5 are schema foundations, not complete feature implementations
The migration `2026_12_17_000080_create_f3_f4_f5_and_feature_catalogue_tables.php` creates feature tables, and the feature registry contains generated BO entries. The current API controller/route inventory and web component inventory do not show complete F3/F4/F5 feature workflows or dashboards. Schema existence and generic table BO registration do not prove feature completion.

### 8. AI and payment provider gateways are not evidenced as implemented
The repository contains provider abstraction contracts and F10 deterministic evidence logic, but F10 explicitly reports provider generation as disabled. The API service inventory does not show a production-ready provider-neutral AI gateway or subscription/payment-provider gateway with DB-configured routing, webhook verification, idempotency, retries and provider switching. Treat these as design/contract work until implementation and tests are found.

### 9. Test coverage proves foundations, not full invariants
- There are focused feature tests for identity, tenant context, F1, F6, F7, F8, F9, F10, file access, queues and entitlements.
- `BusinessObjectArchitectureTest.php` checks class registration and table ownership, but does not enforce absence of HTTP/database dependencies or tenant-scoped writes.
- `WorkspaceRoutePolicyCoverageTest.php` checks route middleware presence; it does not prove every resource lookup is scoped to the same workspace/business/branch.
- `FeatureSchemaCoverageTest.php` verifies F3/F4/F5 tables, not feature calculations or API workflows.
- `tests/contract`, `tests/e2e` and `tests/integration` contain placeholders rather than a complete contract/E2E/integration suite.
- `TenantIsolationTest.php` contains a duplicated identical workspace-list assertion; replace it with a distinct negative case.

### 10. Web/mobile delivery and dependency reproducibility
- Web bearer-token storage is intentionally memory-only; a page refresh requires login again. This is documented in `apps/web/src/api/client.ts`, but it is a material user-experience limitation until an approved session strategy is implemented.
- The Flutter UI is concentrated in a large `main.dart` stateful onboarding flow; widget/integration smoke tests currently verify app launch/identity rather than full business workflow parity.
- No `apps/web/package-lock.json` or `apps/mobile/pubspec.lock` appeared in the tracked file inventory. Dependency resolution is therefore less reproducible than a lockfile-based build.

### 11. Local Docker Compose is not a production deployment definition
`infra/docker/docker-compose.yml` sets `APP_DEBUG=true`, runs migrations on API container startup and binds development ports to localhost. This is appropriate as a local stack, but it must not be treated as production deployment configuration. Production secrets, TLS/ingress, deployment/rollback, scaling, alerting and environment-specific config still need a separate release gate.

## Positive controls observed

- Workspace membership is required by `ResolveWorkspace`; revoked/inactive memberships are denied.
- Role grants use default-deny configuration; SUPPORT has no standing business permissions and STAFF is read-only.
- Feature entitlement middleware checks workspace feature state and validity windows.
- File scanning fails closed when the configured scanner is unavailable; disabling scanning is restricted to local/testing.
- Several business tables use composite workspace/business foreign keys and unique constraints.
- Decimal calculations use Brick Math in the reviewed profitability flow.
- The API and client CI workflows are present; the API workflow includes migration, MySQL, Docker and backup/restore stages.

These controls reduce risk but do not close the P1 findings above.

## Review disposition

| Area | Verdict |
|---|---|
| API V1 controller DB-facade scan | PASS for the scanned patterns only |
| Controller → BO migration | PARTIAL |
| BO → Repository → MySQL boundary | FAIL / PARTIAL |
| Tenant-safe generic table writes | FAIL — scope not enforced by abstraction |
| HTTP-free BO/repository layers | FAIL |
| Workspace/role/entitlement middleware | PARTIAL — focused controls exist; full resource coverage not proven |
| Migrations/schema inventory | PARTIAL — substantial schema exists; full rollback/reapply not revalidated on reviewed HEAD |
| Feature behavior (F1–F10) | PARTIAL — feature-by-feature acceptance still required; F9 remains owner-parked |
| F3/F4/F5 | SCHEMA FOUNDATION ONLY |
| AI/payment gateways | NOT EVIDENCED AS IMPLEMENTED |
| Web/mobile | PARTIAL |
| API CI on reviewed HEAD | PENDING at review time |
| Production readiness | NOT APPROVED |

## Recommended execution order

1. Close current API CI and preserve the exact passing SHA.
2. Fix tenant-scope enforcement in generic repository writes and add negative tests.
3. Refactor Identity persistence and remaining direct DB service/middleware access behind repositories.
4. Separate HTTP workflow adapters from plain BOs; do not rename/move classes without moving responsibilities.
5. Finish controller action delegation and add architecture enforcement tests.
6. Run the complete API/MySQL/contract suite; then web build/tests and Flutter analyze/widget/Android smoke.
7. Continue feature-by-feature acceptance, respecting the existing F9 PARKED decision.
8. Implement and validate provider gateways and production deployment controls only after shared architecture and feature contracts pass.

**No production-readiness or full-project completion claim is supported by this review.**
