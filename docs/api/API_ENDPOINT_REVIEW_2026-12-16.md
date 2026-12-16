# ProfitLens API endpoint review — 16 December 2026

**Repository:** `mgpwagle/ProfitLens`  
**Branch:** `main`  
**Source of truth for registered routes:** `services/api/routes/api.php`  
**Review type:** Static route/controller/contract/security-boundary review. This is not a substitute for passing runtime integration tests.

## Route inventory

The current route file declares **124 controller endpoints across 101 distinct paths**, plus two closure-based health endpoints:

- `GET /api/v1/health/live` — public liveness.
- `GET /api/v1/health/ready` — public database readiness.

The controller routes include five public auth endpoints, authenticated session/workspace bootstrap endpoints, and workspace-scoped business endpoints. All workspace routes inherit authentication and `ResolveWorkspace`, then declare a route-level permission. **47 controller routes** also carry explicit feature entitlement middleware.

### Registered controller endpoints

| Method | Endpoint | Controller action | Boundary | Route-local middleware |
|---|---|---|---|---|
| POST | `/api/v1/auth/register` | `AuthController@register` | Public authentication | — |
| POST | `/api/v1/auth/login` | `AuthController@login` | Public authentication | — |
| POST | `/api/v1/auth/password/forgot` | `AuthController@forgotPassword` | Public authentication | 'throttle:5,1' |
| POST | `/api/v1/auth/password/reset` | `AuthController@resetPassword` | Public authentication | 'throttle:5,1' |
| POST | `/api/v1/auth/email/verify` | `AuthController@verifyEmail` | Public authentication | 'throttle:10,1' |
| POST | `/api/v1/auth/logout` | `AuthController@logout` | Authenticated session | — |
| POST | `/api/v1/auth/email/verification-notification` | `AuthController@sendVerification` | Authenticated session | 'throttle:5,1' |
| GET | `/api/v1/auth/sessions` | `AuthController@sessions` | Authenticated session | — |
| POST | `/api/v1/auth/sessions/revoke-others` | `AuthController@revokeOtherSessions` | Authenticated session | — |
| DELETE | `/api/v1/auth/sessions/{sessionId}` | `AuthController@revokeSession` | Authenticated session | — |
| GET | `/api/v1/me` | `AuthController@me` | Authenticated session | — |
| GET | `/api/v1/workspaces` | `AuthController@workspaces` | Authenticated session | — |
| POST | `/api/v1/auth/invitations/accept` | `WorkspaceMembershipController@acceptInvitation` | Authenticated session | — |
| POST | `/api/v1/workspaces` | `WorkspaceController@store` | Authenticated session | — |
| GET | `/api/v1/workspace/businesses` | `BusinessController@index` | Authenticated + workspace + permission | 'workspace.permission:business.read' |
| GET | `/api/v1/workspace/branches` | `BranchController@index` | Authenticated + workspace + permission | 'workspace.permission:business.read' |
| POST | `/api/v1/workspace/branches` | `BranchController@store` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| POST | `/api/v1/workspace/businesses` | `BusinessController@store` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| GET | `/api/v1/workspace/units` | `UnitController@index` | Authenticated + workspace + permission | 'workspace.permission:business.read' |
| POST | `/api/v1/workspace/units` | `UnitController@store` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| GET | `/api/v1/workspace/businesses/{businessId}/products` | `ProductController@index` | Authenticated + workspace + permission | 'workspace.permission:business.read' |
| GET | `/api/v1/workspace/businesses/{businessId}/product-categories` | `ProductController@categories` | Authenticated + workspace + permission | 'workspace.permission:business.read' |
| POST | `/api/v1/workspace/businesses/{businessId}/product-categories` | `ProductController@storeCategory` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| PUT | `/api/v1/workspace/businesses/{businessId}/products/{productId}/category` | `ProductController@assignCategory` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| POST | `/api/v1/workspace/businesses/{businessId}/products` | `ProductController@store` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| POST | `/api/v1/workspace/businesses/{businessId}/products/{productId}/aliases` | `ProductController@addAlias` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| GET | `/api/v1/workspace/businesses/{businessId}/products/{productId}/unit-conversions` | `ProductController@unitConversions` | Authenticated + workspace + permission | 'workspace.permission:business.read' |
| POST | `/api/v1/workspace/businesses/{businessId}/products/{productId}/unit-conversions` | `ProductController@storeUnitConversion` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| POST | `/api/v1/workspace/businesses/{businessId}/products/{productId}/unit-conversions/{conversionId}/revoke` | `ProductController@revokeUnitConversion` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| GET | `/api/v1/workspace/businesses/{businessId}/suppliers` | `BusinessPartyController@suppliers` | Authenticated + workspace + permission | 'workspace.permission:business.read' |
| POST | `/api/v1/workspace/businesses/{businessId}/suppliers` | `BusinessPartyController@storeSupplier` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| GET | `/api/v1/workspace/businesses/{businessId}/customers` | `BusinessPartyController@customers` | Authenticated + workspace + permission | 'workspace.permission:business.read' |
| POST | `/api/v1/workspace/businesses/{businessId}/customers` | `BusinessPartyController@storeCustomer` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| GET | `/api/v1/workspace/businesses/{businessId}/products/{productId}/supplier-prices` | `SupplierPriceController@history` | Authenticated + workspace + permission | ['workspace.permission:business.read', 'feature:supplier_price_intelligence'] |
| POST | `/api/v1/workspace/businesses/{businessId}/products/{productId}/supplier-prices` | `SupplierPriceController@store` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| GET | `/api/v1/workspace/businesses/{businessId}/supplier-price-intelligence` | `SupplierPriceIntelligenceController@dashboard` | Authenticated + workspace + permission | ['workspace.permission:business.read', 'feature:supplier_price_intelligence'] |
| POST | `/api/v1/workspace/businesses/{businessId}/supplier-price-reviews/actions` | `SupplierPriceIntelligenceController@action` | Authenticated + workspace + permission | ['workspace.permission:business.manage', 'feature:supplier_price_intelligence'] |
| GET | `/api/v1/workspace/businesses/{businessId}/documents` | `DocumentIntakeController@index` | Authenticated + workspace + permission | 'workspace.permission:records.read' |
| GET | `/api/v1/workspace/businesses/{businessId}/transactions` | `DocumentIntakeController@transactions` | Authenticated + workspace + permission | 'workspace.permission:records.read' |
| GET | `/api/v1/workspace/businesses/{businessId}/product-profitability` | `ProductProfitabilityController@index` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:product_profitability_analysis'] |
| GET | `/api/v1/workspace/businesses/{businessId}/profit-leakage/observations` | `ProfitLeakageController@index` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:profit_leakage_detector'] |
| POST | `/api/v1/workspace/businesses/{businessId}/profit-leakage/observations` | `ProfitLeakageController@store` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:profit_leakage_detector'] |
| POST | `/api/v1/workspace/businesses/{businessId}/profit-leakage/import` | `ProfitLeakageController@importCsv` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:profit_leakage_detector'] |
| POST | `/api/v1/workspace/businesses/{businessId}/profit-leakage/import-xlsx` | `ProfitLeakageController@importXlsx` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:profit_leakage_detector'] |
| GET | `/api/v1/workspace/businesses/{businessId}/profit-leakage/settings` | `ProfitLeakageController@settings` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:profit_leakage_detector'] |
| PUT | `/api/v1/workspace/businesses/{businessId}/profit-leakage/settings` | `ProfitLeakageController@updateSettings` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:profit_leakage_detector'] |
| GET | `/api/v1/workspace/businesses/{businessId}/profit-leakage/dashboard` | `ProfitLeakageController@dashboard` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:profit_leakage_detector'] |
| GET | `/api/v1/workspace/businesses/{businessId}/profit-leakage/alerts/{alertKey}/history` | `ProfitLeakageController@history` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:profit_leakage_detector'] |
| POST | `/api/v1/workspace/businesses/{businessId}/profit-leakage/alerts/{alertKey}/actions` | `ProfitLeakageController@action` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:profit_leakage_detector'] |
| GET | `/api/v1/workspace/businesses/{businessId}/decision-assistant/context` | `DecisionAssistantController@context` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:ai_business_decision_assistant'] |
| POST | `/api/v1/workspace/businesses/{businessId}/decision-assistant/ask` | `DecisionAssistantController@ask` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:ai_business_decision_assistant', 'throttle:20,1'] |
| GET | `/api/v1/workspace/businesses/{businessId}/decision-assistant/conversations` | `DecisionAssistantController@history` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:ai_business_decision_assistant'] |
| GET | `/api/v1/workspace/businesses/{businessId}/decision-assistant/conversations/{conversationId}` | `DecisionAssistantController@showConversation` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:ai_business_decision_assistant'] |
| POST | `/api/v1/workspace/businesses/{businessId}/decision-assistant/messages/{messageId}/feedback` | `DecisionAssistantController@feedback` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:ai_business_decision_assistant', 'throttle:30,1'] |
| POST | `/api/v1/workspace/businesses/{businessId}/decision-assistant/proposals/{proposalId}/decision` | `DecisionAssistantController@decideProposal` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:ai_business_decision_assistant', 'throttle:10,1'] |
| GET | `/api/v1/workspace/businesses/{businessId}/purchasing/settings` | `SmartPurchasingController@settings` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:smart_purchasing_assistant'] |
| PUT | `/api/v1/workspace/businesses/{businessId}/purchasing/settings` | `SmartPurchasingController@updateSettings` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:smart_purchasing_assistant'] |
| GET | `/api/v1/workspace/businesses/{businessId}/purchasing/items` | `SmartPurchasingController@index` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:smart_purchasing_assistant'] |
| POST | `/api/v1/workspace/businesses/{businessId}/purchasing/import` | `SmartPurchasingController@importCsv` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:smart_purchasing_assistant'] |
| POST | `/api/v1/workspace/businesses/{businessId}/purchasing/items` | `SmartPurchasingController@storeItem` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:smart_purchasing_assistant'] |
| POST | `/api/v1/workspace/businesses/{businessId}/purchasing/items/{itemId}/demand` | `SmartPurchasingController@storeDemand` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:smart_purchasing_assistant'] |
| POST | `/api/v1/workspace/businesses/{businessId}/purchasing/items/{itemId}/stock-snapshots` | `SmartPurchasingController@storeStock` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:smart_purchasing_assistant'] |
| POST | `/api/v1/workspace/businesses/{businessId}/purchasing/items/{itemId}/inbound-supplies` | `SmartPurchasingController@storeInbound` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:smart_purchasing_assistant'] |
| POST | `/api/v1/workspace/businesses/{businessId}/purchasing/items/{itemId}/supplier-constraints` | `SmartPurchasingController@storeSupplierConstraint` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:smart_purchasing_assistant'] |
| GET | `/api/v1/workspace/businesses/{businessId}/purchasing/items/{itemId}/recommendation` | `SmartPurchasingController@recommendation` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:smart_purchasing_assistant'] |
| POST | `/api/v1/workspace/businesses/{businessId}/purchasing/items/{itemId}/recommendation-snapshots` | `SmartPurchasingController@generateRecommendation` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:smart_purchasing_assistant'] |
| GET | `/api/v1/workspace/businesses/{businessId}/purchasing/items/{itemId}/recommendation-history` | `SmartPurchasingController@recommendationHistory` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:smart_purchasing_assistant'] |
| POST | `/api/v1/workspace/businesses/{businessId}/purchasing/items/{itemId}/recommendation-snapshots/{snapshotId}/decisions` | `SmartPurchasingController@recordDecision` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:smart_purchasing_assistant'] |
| GET | `/api/v1/workspace/businesses/{businessId}/complaints` | `ComplaintAnalysisController@index` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:customer_complaint_analysis'] |
| POST | `/api/v1/workspace/businesses/{businessId}/complaints` | `ComplaintAnalysisController@store` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:customer_complaint_analysis'] |
| POST | `/api/v1/workspace/businesses/{businessId}/complaints/import` | `ComplaintAnalysisController@importCsv` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:customer_complaint_analysis'] |
| GET | `/api/v1/workspace/businesses/{businessId}/complaint-dashboard` | `ComplaintAnalysisController@dashboard` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:customer_complaint_analysis'] |
| GET | `/api/v1/workspace/businesses/{businessId}/complaints/{caseId}` | `ComplaintAnalysisController@show` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:customer_complaint_analysis'] |
| PUT | `/api/v1/workspace/businesses/{businessId}/complaints/{caseId}` | `ComplaintAnalysisController@update` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:customer_complaint_analysis'] |
| POST | `/api/v1/workspace/businesses/{businessId}/complaints/{caseId}/actions` | `ComplaintAnalysisController@action` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:customer_complaint_analysis'] |
| GET | `/api/v1/workspace/businesses/{businessId}/expenses` | `ExpenseLeakDetectorController@index` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:expense_leak_detector'] |
| POST | `/api/v1/workspace/businesses/{businessId}/expenses` | `ExpenseLeakDetectorController@store` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:expense_leak_detector'] |
| POST | `/api/v1/workspace/businesses/{businessId}/expenses/import` | `ExpenseLeakDetectorController@importCsv` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:expense_leak_detector'] |
| GET | `/api/v1/workspace/businesses/{businessId}/expense-leak-dashboard` | `ExpenseLeakDetectorController@dashboard` | Authenticated + workspace + permission | ['workspace.permission:records.read', 'feature:expense_leak_detector'] |
| PUT | `/api/v1/workspace/businesses/{businessId}/expenses/{expenseId}` | `ExpenseLeakDetectorController@correct` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:expense_leak_detector'] |
| POST | `/api/v1/workspace/businesses/{businessId}/expenses/{expenseId}/post` | `ExpenseLeakDetectorController@post` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:expense_leak_detector'] |
| POST | `/api/v1/workspace/businesses/{businessId}/expenses/{expenseId}/reverse` | `ExpenseLeakDetectorController@reverse` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:expense_leak_detector'] |
| POST | `/api/v1/workspace/businesses/{businessId}/expense-alerts/{alertKey}/actions` | `ExpenseLeakDetectorController@alertAction` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'feature:expense_leak_detector'] |
| GET | `/api/v1/workspace/businesses/{businessId}/payments` | `BusinessPaymentController@index` | Authenticated + workspace + permission | 'workspace.permission:records.read' |
| POST | `/api/v1/workspace/businesses/{businessId}/payments` | `BusinessPaymentController@store` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| POST | `/api/v1/workspace/businesses/{businessId}/payments/{paymentId}/allocate` | `BusinessPaymentController@allocate` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| POST | `/api/v1/workspace/businesses/{businessId}/payments/{paymentId}/reverse` | `BusinessPaymentController@reverse` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| POST | `/api/v1/workspace/businesses/{businessId}/payments/{paymentId}/reconcile` | `BusinessPaymentController@reconcile` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| POST | `/api/v1/workspace/businesses/{businessId}/payments/{paymentId}/unreconcile` | `BusinessPaymentController@unreconcile` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| POST | `/api/v1/workspace/businesses/{businessId}/returns/{returnId}/apply-credit` | `BusinessPaymentController@applyCreditNote` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| POST | `/api/v1/workspace/businesses/{businessId}/credit-note-applications/{allocationId}/reverse` | `BusinessPaymentController@reverseCreditNoteApplication` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| GET | `/api/v1/workspace/businesses/{businessId}/balances` | `BusinessPaymentController@balances` | Authenticated + workspace + permission | 'workspace.permission:records.read' |
| POST | `/api/v1/workspace/businesses/{businessId}/transactions/{transactionId}/goods-receipts` | `GoodsReceiptController@store` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| POST | `/api/v1/workspace/businesses/{businessId}/transactions/{transactionId}/fulfilments` | `SalesFulfilmentController@store` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| POST | `/api/v1/workspace/businesses/{businessId}/transactions/{transactionId}/returns` | `SalesReturnController@store` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| GET | `/api/v1/workspace/businesses/{businessId}/transactions/{transactionId}/returns` | `SalesReturnController@index` | Authenticated + workspace + permission | 'workspace.permission:records.read' |
| POST | `/api/v1/workspace/businesses/{businessId}/returns/{returnId}/reverse` | `SalesReturnController@reverse` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| POST | `/api/v1/workspace/businesses/{businessId}/fulfilments/{fulfilmentId}/reverse` | `SalesFulfilmentController@reverse` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| POST | `/api/v1/workspace/businesses/{businessId}/goods-receipts/{receiptId}/reverse` | `GoodsReceiptController@reverse` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| GET | `/api/v1/workspace/businesses/{businessId}/stock` | `GoodsReceiptController@stock` | Authenticated + workspace + permission | 'workspace.permission:records.read' |
| GET | `/api/v1/workspace/businesses/{businessId}/stock/movements` | `GoodsReceiptController@movements` | Authenticated + workspace + permission | 'workspace.permission:records.read' |
| POST | `/api/v1/workspace/businesses/{businessId}/documents/{fileId}/intake` | `DocumentIntakeController@intake` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| POST | `/api/v1/workspace/businesses/{businessId}/documents/{documentId}/extract` | `DocumentIntakeController@extract` | Authenticated + workspace + permission | ['workspace.permission:records.create', 'throttle:5,1'] |
| GET | `/api/v1/workspace/businesses/{businessId}/documents/{documentId}/history` | `DocumentIntakeController@history` | Authenticated + workspace + permission | 'workspace.permission:records.read' |
| GET | `/api/v1/workspace/businesses/{businessId}/documents/{documentId}/revisions` | `DocumentIntakeController@revisions` | Authenticated + workspace + permission | 'workspace.permission:records.read' |
| GET | `/api/v1/workspace/businesses/{businessId}/documents/{documentId}` | `DocumentIntakeController@show` | Authenticated + workspace + permission | 'workspace.permission:records.read' |
| PUT | `/api/v1/workspace/businesses/{businessId}/documents/{documentId}/review` | `DocumentIntakeController@review` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| POST | `/api/v1/workspace/businesses/{businessId}/documents/{documentId}/approve` | `DocumentIntakeController@approve` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| POST | `/api/v1/workspace/businesses/{businessId}/documents/{documentId}/reject` | `DocumentIntakeController@reject` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| GET | `/api/v1/workspace/files` | `WorkspaceFileController@index` | Authenticated + workspace + permission | 'workspace.permission:records.read' |
| POST | `/api/v1/workspace/files` | `WorkspaceFileController@store` | Authenticated + workspace + permission | 'workspace.permission:records.create' |
| GET | `/api/v1/workspace/files/{fileId}/csv-preview` | `WorkspaceFileController@csvPreview` | Authenticated + workspace + permission | 'workspace.permission:records.read' |
| GET | `/api/v1/workspace/files/{fileId}/preview` | `WorkspaceFileController@preview` | Authenticated + workspace + permission | 'workspace.permission:records.read' |
| GET | `/api/v1/workspace/files/{fileId}` | `WorkspaceFileController@download` | Authenticated + workspace + permission | 'workspace.permission:records.read' |
| DELETE | `/api/v1/workspace/files/{fileId}` | `WorkspaceFileController@destroy` | Authenticated + workspace + permission | 'workspace.permission:records.delete' |
| GET | `/api/v1/workspace/members` | `WorkspaceMembershipController@members` | Authenticated + workspace + permission | 'workspace.permission:workspace.read' |
| POST | `/api/v1/workspace/invitations` | `WorkspaceMembershipController@invite` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| DELETE | `/api/v1/workspace/invitations/{invitationId}` | `WorkspaceMembershipController@revokeInvitation` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| PUT | `/api/v1/workspace/members/{userId}/role` | `WorkspaceMembershipController@changeRole` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| DELETE | `/api/v1/workspace/members/{userId}` | `WorkspaceMembershipController@revokeMember` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| POST | `/api/v1/workspace/members/{userId}/business-access` | `WorkspaceScopeController@grantBusinessAccess` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| DELETE | `/api/v1/workspace/members/{userId}/business-access` | `WorkspaceScopeController@revokeBusinessAccess` | Authenticated + workspace + permission | 'workspace.permission:business.manage' |
| POST | `/api/v1/workspace/members/{userId}/branch-access` | `WorkspaceScopeController@grantBranchAccess` | Authenticated + workspace + permission | 'workspace.permission:branch.manage' |
| DELETE | `/api/v1/workspace/members/{userId}/branch-access` | `WorkspaceScopeController@revokeBranchAccess` | Authenticated + workspace + permission | 'workspace.permission:branch.manage' |

## Boundary and contract findings

### Fixed in this review

1. **Invitation identity verification:** invitation acceptance now requires the invited account's email to be verified, preventing an attacker from registering an unverified account using another person's email address and accepting that person's workspace invitation. Regression test added.
2. **F1 XLSX error disclosure:** parser exceptions are logged by class only; raw parser messages/paths are no longer returned to API clients. The endpoint now returns the standard validation error envelope.
3. **HTTP 422 consistency:** generic HTTP 422 exceptions now map to `VALIDATION_FAILED`, matching the API conventions.
4. **F9 error envelope consistency:** Smart Purchasing conflict/validation responses now use the standard top-level `error` envelope instead of ad-hoc `message` objects.
5. **F2 dashboard resource bound:** supplier-price intelligence now evaluates a bounded latest 500 observations and separately reports total observation count.
6. **F2 review action integrity:** review keys must match the supplied product, supplier and supported alert/tax-basis combination; assignees must be active, non-revoked workspace members; review updates and audit records now commit in one transaction without replacing the original review ID/creation time.
7. **Route contract tests:** tests now check that controller actions referenced by routes exist and that feature-specific controller routes have the expected entitlement middleware.

### Remaining high-priority API gaps

1. **Branch-level authorization is not wired into business APIs.** `RequireBusinessBranchScope` exists, but no registered route currently uses it. Branch access assignment endpoints exist, while most inventory, sales, purchase, payment, document and analytics endpoints are business-scoped. The current domain API does not expose branch-specific resource routes/filters consistently. Do not treat a branch assignment as proof that branch-level data isolation is complete. This requires branch identifiers and composite business/branch ownership checks across the affected domain records and endpoint contracts.
2. **OpenAPI drift:** `docs/architecture/openapi-v1.yaml` is still labelled a G2 draft and describes endpoints/contracts that do not match the Laravel routes (including unimplemented refresh/MFA paths and different auth path names). It must not be used as the current client contract until regenerated/reconciled. The route inventory above records what is actually registered.
3. **Runtime status:** route/controller static checks and feature tests are being run through GitHub Actions. This review must not be marked fully validated until the latest API workflow, MySQL migration checks and web-client compatibility checks complete successfully.

## Security model verified at route level

- Public routes are limited to health and the explicit registration/login/password-recovery/email-verification endpoints.
- Protected routes inherit opaque bearer-session authentication.
- Workspace endpoints require an active workspace membership resolved from `X-Workspace-ID`.
- Workspace endpoints declare an explicit permission middleware.
- Feature-specific routes fail closed through `feature:<feature_key>`.
- Business ownership and workspace scoping are additionally enforced in controller/service queries; route middleware alone is not considered sufficient.
- API error rendering standardizes validation, authentication, authorization, not-found and unexpected server errors. Binary file download/preview responses are intentional exceptions to JSON success envelopes.

## Review acceptance

This API review can be closed only after:
- [ ] Latest API PHPUnit and route-policy coverage tests pass.
- [ ] MySQL fresh migration, rollback/reapply and feature integration tests pass.
- [ ] Every controller action referenced by a route exists.
- [ ] Cross-workspace and cross-business negative tests pass for every business resource family.
- [ ] Branch-level isolation is either implemented end-to-end or explicitly excluded from the supported API/product contract before branch access is granted to operational users.
- [ ] OpenAPI is reconciled with the actual route inventory and current auth/session contract.

