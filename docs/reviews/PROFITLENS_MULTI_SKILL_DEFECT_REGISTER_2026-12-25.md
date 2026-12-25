# ProfitLens Multi-Skill Defect Register

**Review date:** 2026-12-25  
**Reviewed branch:** `main`  
**Reviewed source revision:** `18084a713593b17f211713d2249685e9d1e09570`  
**Application code revision exercised by latest CI:** `7e6e84ce0a9af02cafd3e4405ee26fee3f48a6fb`  
**Review lenses:** Architect, Security, QA, authorized Ethical Hacker (static/code review only)  
**Status:** Findings recorded; no application defects fixed in this review.

## Executive summary

The repository is **not release-ready**. The latest G3 API CI run inspected (#51728496430) failed its feature-test step with **3 failing tests** (182 tests, 3,243 assertions). PHPStan, PHP syntax, formatting and the MySQL migration smoke test passed in that run; MySQL feature/transaction integration tests, container build, Compose readiness and backup/restore checks were skipped because feature tests failed.

The clearest blockers are:
- Two domain BOs still violate the required HTTP/persistence separation.
- F2's repository contract test fails.
- F3 tenant-scoped API test expects 404 but receives 403.
- The legacy payment/document flows still need full workflow + repository migration.

The ethical-hacker pass was limited to source review and existing CI evidence. No live endpoint scanning, production access, destructive testing or real-data testing was performed.

## Findings

### PL-ARCH-001 — DocumentIntake BO contains HTTP, controller and database responsibilities
- **Severity:** High (architecture / security boundary)
- **Status:** Confirmed
- **Evidence:** `services/api/app/BusinessObjects/DocumentIntakeBusinessObject.php` imports and extends the HTTP Controller, accepts `Request`, returns HTTP responses, uses `abort*`, and performs direct `DB::table` queries and transactions. Its controller delegates almost every operation directly to this BO.
- **Impact:** HTTP transport, authorization orchestration, file storage, audit and persistence are coupled to the domain object; difficult to test independently and violates the required layer boundary.
- **Fix:** Introduce `DocumentIntakeRepository` for all SQL, transactions, locks and tenant predicates; a workflow handler for request validation, auth context, storage/extraction orchestration and HTTP mapping; convert the BO to domain rules only; reduce controller to delegation.
- **Required regression tests:** BO source architecture contract; repository workspace+business scope tests; upload/file ownership tests; extraction/review/approve/reject state and rollback tests; API response compatibility.

### PL-ARCH-002 — BusinessPayment BO contains HTTP and database responsibilities
- **Severity:** High (financial integrity / architecture)
- **Status:** Confirmed
- **Evidence:** `services/api/app/BusinessObjects/Features/BusinessPaymentBusinessObject.php` accepts `Request`, validates requests, returns `response()->json`, uses `abort*` and `DB::transaction/table`; controller delegates directly to it.
- **Impact:** Financial posting, allocation, reconciliation and reversal are coupled to HTTP and direct persistence. This prevents a domain-only BO and makes transaction ownership and regression proof harder.
- **Fix:** Add/complete `BusinessPaymentRepository` to own all SQL, locks, transactions and tenant scoping; add a workflow handler to own validation, authorization and HTTP mapping; BO retains domain invariants only. Preserve existing API routes and response shapes.
- **Required regression tests:** payment posting, allocation ceilings, duplicate/idempotency replay, concurrent allocation, reversal/unreconcile, cross-business IDs, rollback after mid-operation failure, decimal-safe amount comparisons.

### PL-QA-001 — Architecture contract test fails on the two legacy BOs
- **Severity:** High (release blocker)
- **Status:** Confirmed by CI
- **Evidence:** G3 API run `51728496430`, job `159911736788`, test `BusinessObjectArchitectureTest::test_domain_business_objects_do_not_depend_on_http_or_persistence_infrastructure`. Reported violations:
  - `Features/BusinessPaymentBusinessObject.php`: HTTP Request, HTTP response generation, database facade.
  - `DocumentIntakeBusinessObject.php`: HTTP Request, HTTP controller dependency, HTTP response generation, database facade.
- **Fix:** Resolve PL-ARCH-001 and PL-ARCH-002. Do not weaken, skip or delete this architecture test.
- **Acceptance:** The same test passes with the strict forbidden-dependency checks intact.

### PL-QA-002 — F2 repository contract test fails
- **Severity:** High (release blocker)
- **Status:** Confirmed by CI; exact failing assertion needs a focused rerun after inspection
- **Evidence:** G3 API run `51728496430`, job `159911736788`, test `F2BusinessObjectContractTest::test_f2_intelligence_bo_is_domain_only_and_uses_its_dedicated_repository` fails while checking the dedicated repository's explicit workspace/business predicates, lock and transaction contract.
- **Fix:** Inspect the complete `SupplierPriceIntelligenceRepository` query paths and align each tenant-owned read/write/lock with explicit workspace and business scoping. Keep transaction/locking in the repository. Retain the test's contract assertions.
- **Acceptance:** Focused F2 contract + tenant integration tests pass; full G3 API CI passes.

### PL-QA-003 — F3 tenant-isolation API test has an unexpected 403
- **Severity:** Medium (authorization behavior / contract mismatch)
- **Status:** Confirmed by CI
- **Evidence:** G3 API run `51728496430`, job `159911736788`, test `F3CustomerRetentionTest::test_retention_segments_drilldown_and_reversible_identity_merge_are_tenant_scoped`: expected HTTP 404, received 403 (test line 103).
- **Impact:** Current authorization/not-found behavior differs from the tested non-disclosure contract. A 403 may reveal that a target exists or that authorization was evaluated at a different layer; the exact route and identity setup need tracing before changing behavior.
- **Fix:** Trace route middleware → workspace resolution → business access → F3 workflow/repository for the failing request. Preserve the intended anti-enumeration contract; do not blindly convert all 403 responses to 404.
- **Acceptance:** Test passes for cross-tenant/cross-business access without leaking records; legitimate insufficient-permission cases remain correctly forbidden.

### PL-SEC-001 — Document extraction trusts filename extension for source format
- **Severity:** Medium (input validation; confirm against upload controls)
- **Status:** Confirmed code path; exploitability not established
- **Evidence:** `DocumentIntakeBusinessObject::intake()` selects IMAGE/PDF/CSV/XLS/XLSX from `pathinfo(original_name)`; `extract()` dispatches parsers using the stored format. The code shown does not independently verify file signature/content against the selected parser at this boundary.
- **Impact:** A renamed or malformed file may reach an inappropriate parser. Existing workspace upload controls may reduce risk, but the intake/extraction boundary should not rely on extension alone.
- **Fix:** Verify MIME/signature and parser compatibility on the stored object; reject mismatches and malformed/oversized content before parsing; preserve private storage and malware-scan fail-closed behavior.
- **Required tests:** extension/content mismatch, spoofed MIME, malformed PDF/image/spreadsheet, oversized and empty files, parser exception, tenant-owned file substitution.

### PL-FIN-001 — Payment idempotency comparison converts money to binary float
- **Severity:** Medium (financial correctness)
- **Status:** Confirmed code smell; impact depends on accepted amount precision/range
- **Evidence:** `BusinessPaymentBusinessObject::store()` compares existing and incoming amounts through `number_format((float) ..., 2)`, despite the project contract requiring decimal-safe money arithmetic.
- **Impact:** Binary floating-point conversion can create precision/large-value edge cases in idempotency payload comparison.
- **Fix:** Compare normalized `BigDecimal` values (and reject invalid scale/range) without float conversion; include currency and all material payload fields in replay-equivalence checks.
- **Required tests:** fractional boundary values, large supported amounts, same-key/same-payload replay, same-key/different-amount rejection, currency/date/type mismatch.

### PL-ARCH-003 — WorkspaceScope BO uses HTTP abort helpers
- **Severity:** Medium (architecture boundary)
- **Status:** Confirmed
- **Evidence:** `services/api/app/BusinessObjects/WorkspaceScopeBusinessObject.php` invokes `abort_unless(...)` in branch/member/business checks.
- **Impact:** Domain/business object raises HTTP transport exceptions rather than domain exceptions; callers outside HTTP cannot reuse it cleanly.
- **Fix:** Replace HTTP abort helpers with explicit domain exceptions/results and map them to HTTP responses in the workflow handler.
- **Required tests:** missing member/business/branch domain errors and API status mapping.

### PL-ARCH-004 — Generic Table BO facade remains a persistence escape hatch for feature BOs
- **Severity:** Medium (architecture maintainability)
- **Status:** Confirmed design exposure; scope must be inventoried
- **Evidence:** `AbstractFeatureBusinessObject` exposes generic list/find/create/update/delete/query/upsert table operations through `TableBusinessObjectRegistry`. Multiple feature BOs still depend on this facade.
- **Impact:** Feature BOs can coordinate persistence through generic table BOs instead of feature-owned repositories, weakening the stated repository boundary and hiding multi-table transaction rules.
- **Fix:** Inventory remaining feature BO call sites. Migrate complex/financial verticals to dedicated repositories first; retain generic table BOs only for genuinely simple CRUD tables. Update ownership maps and tests.
- **Acceptance:** Each complex vertical has a dedicated repository; no SQL/transaction ownership leaks into BOs; table registry coverage remains migration-derived.

## CI evidence

Latest observed G3 API run:
- Run: [51728496430](https://github.com/mgpwagle/ProfitLens/actions/runs/51728496430)
- Head: `7e6e84ce0a9af02cafd3e4405ee26fee3f48a6fb`
- PHPStan: passed
- PHP syntax: passed
- Pint formatting: passed
- Feature tests: failed — 3 failures / 182 tests / 3,243 assertions
- MySQL migration smoke test: passed
- MySQL feature/transaction integration tests: skipped
- API container build, Compose readiness, encrypted backup/restore: skipped

The review commit that added repository skills/instructions (`18084a713593b17f211713d2249685e9d1e09570`) changes documentation only; the PHP application code is unchanged from the CI-tested application revision above. A new full CI run is required after fixes.

## Prioritized fix plan

1. **P0 — Restore a green baseline:** reproduce the three current CI failures without modifying expected behavior.
2. **P1 — BusinessPayment migration:** dedicated repository → domain-only BO → workflow handler → thin controller; preserve all payment/credit-note/reconciliation APIs.
3. **P1 — DocumentIntake migration:** dedicated repository → domain-only BO → workflow handler; include secure file verification and tenant-scoped audit/revision history.
4. **P1 — F2 repository contract:** correct explicit workspace/business scoping and lock/transaction implementation; rerun F2 targeted tests.
5. **P1 — F3 authorization contract:** trace 403/404 mismatch and fix at the correct layer; add cross-tenant negative tests.
6. **P2 — WorkspaceScope domain exceptions:** remove HTTP abort helpers from BO.
7. **P2 — Generic table BO inventory:** migrate remaining complex verticals and update architecture map/tests.
8. **P2 — Financial idempotency precision:** remove float conversion and test replay equivalence.
9. **P2 — Document parser hardening:** validate content/signature and parser dispatch.
10. **Release gate:** run targeted tests, full G3 API + client CI as applicable, MySQL fresh-install/rollback/reapply and transactional integration tests, auth/tenant regression suite, then container/Compose and backup/restore checks.

## Work tracking

| ID | Priority | Status | Next action |
|---|---|---|---|
| PL-QA-001 | P1 | Open / CI confirmed | Fix BusinessPayment + DocumentIntake BO violations |
| PL-ARCH-001 | P1 | Open / confirmed | Migrate DocumentIntake |
| PL-ARCH-002 | P1 | Open / confirmed | Migrate BusinessPayment |
| PL-QA-002 | P1 | Open / CI confirmed | Fix F2 repository contract |
| PL-QA-003 | P1 | Open / CI confirmed | Trace and fix F3 403/404 behavior |
| PL-SEC-001 | P2 | Review required | Verify content signature and parser boundaries |
| PL-FIN-001 | P2 | Open / confirmed code smell | Replace float comparison with BigDecimal |
| PL-ARCH-003 | P2 | Open / confirmed | Replace HTTP aborts with domain exceptions |
| PL-ARCH-004 | P2 | Open / inventory required | Migrate remaining complex verticals off generic table facade |

**Completion rule:** No item is closed based only on code edits. Close only with regression evidence and the applicable full CI green. Do not create a PR; owner preference is direct commits to `main`.
