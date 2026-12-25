<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BusinessController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\WorkspaceController;
use App\Http\Controllers\Api\V1\WorkspaceFileController;
use App\Http\Controllers\Api\V1\DocumentIntakeController;
use App\Http\Controllers\Api\V1\UnitController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\BusinessPartyController;
use App\Http\Controllers\Api\V1\SupplierPriceController;
use App\Http\Controllers\Api\V1\SupplierPriceIntelligenceController;
use App\Http\Controllers\Api\V1\F3CustomerRetentionController;
use App\Http\Controllers\Api\V1\F4CashFlowController;
use App\Http\Controllers\Api\V1\GoodsReceiptController;
use App\Http\Controllers\Api\V1\SalesFulfilmentController;
use App\Http\Controllers\Api\V1\SalesReturnController;
use App\Http\Controllers\Api\V1\BusinessPaymentController;
use App\Http\Controllers\Api\V1\ProductProfitabilityController;
use App\Http\Controllers\Api\V1\ProfitLeakageController;
use App\Http\Controllers\Api\V1\ExpenseLeakDetectorController;
use App\Http\Controllers\Api\V1\ComplaintAnalysisController;
use App\Http\Controllers\Api\V1\SmartPurchasingController;
use App\Http\Controllers\Api\V1\DecisionAssistantController;
use App\Http\Controllers\Api\V1\WorkspaceScopeController;
use App\Http\Controllers\Api\V1\WorkspaceMembershipController;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\ResolveWorkspace;
use App\Services\FeatureEntitlementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/v1/health/live', function () {
    return response()->json(['status' => 'ok', 'service' => 'profitlens-api']);
});

Route::get('/v1/health/ready', function () {
    try {
        DB::select('SELECT 1');

        return response()->json(['status' => 'ready', 'checks' => ['database' => 'ok']]);
    } catch (Throwable) {
        return response()->json(['status' => 'not_ready', 'checks' => ['database' => 'unavailable']], 503);
    }
});

Route::prefix('/v1/auth')->middleware('throttle:10,1')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');
    Route::post('/email/verify', [AuthController::class, 'verifyEmail'])->middleware('throttle:10,1');
});

Route::middleware(AuthenticateApiToken::class)->prefix('/v1')->group(function (): void {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/email/verification-notification', [AuthController::class, 'sendVerification'])->middleware('throttle:5,1');
    Route::get('/auth/sessions', [AuthController::class, 'sessions']);
    Route::post('/auth/sessions/revoke-others', [AuthController::class, 'revokeOtherSessions']);
    Route::delete('/auth/sessions/{sessionId}', [AuthController::class, 'revokeSession']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/workspaces', [AuthController::class, 'workspaces']);
    Route::post('/auth/invitations/accept', [WorkspaceMembershipController::class, 'acceptInvitation']);
    Route::post('/workspaces', [WorkspaceController::class, 'store']);

    Route::middleware(ResolveWorkspace::class)->group(function (): void {
        Route::get('/workspace/businesses', [BusinessController::class, 'index'])->middleware('workspace.permission:business.read');
        Route::get('/workspace/branches', [BranchController::class, 'index'])->middleware('workspace.permission:business.read');
        Route::post('/workspace/branches', [BranchController::class, 'store'])->middleware('workspace.permission:business.manage');
        Route::post('/workspace/businesses', [BusinessController::class, 'store'])->middleware('workspace.permission:business.manage');
        Route::get('/workspace/units', [UnitController::class, 'index'])->middleware('workspace.permission:business.read');
        Route::post('/workspace/units', [UnitController::class, 'store'])->middleware('workspace.permission:business.manage');
        Route::get('/workspace/businesses/{businessId}/products', [ProductController::class, 'index'])->middleware('workspace.permission:business.read');
        Route::get('/workspace/businesses/{businessId}/product-categories', [ProductController::class, 'categories'])->middleware('workspace.permission:business.read');
        Route::post('/workspace/businesses/{businessId}/product-categories', [ProductController::class, 'storeCategory'])->middleware('workspace.permission:business.manage');
        Route::put('/workspace/businesses/{businessId}/products/{productId}/category', [ProductController::class, 'assignCategory'])->middleware('workspace.permission:business.manage');
        Route::post('/workspace/businesses/{businessId}/products', [ProductController::class, 'store'])->middleware('workspace.permission:business.manage');
        Route::post('/workspace/businesses/{businessId}/products/{productId}/aliases', [ProductController::class, 'addAlias'])->middleware('workspace.permission:business.manage');
        Route::get('/workspace/businesses/{businessId}/products/{productId}/unit-conversions', [ProductController::class, 'unitConversions'])->middleware('workspace.permission:business.read');
        Route::post('/workspace/businesses/{businessId}/products/{productId}/unit-conversions', [ProductController::class, 'storeUnitConversion'])->middleware('workspace.permission:business.manage');
        Route::post('/workspace/businesses/{businessId}/products/{productId}/unit-conversions/{conversionId}/revoke', [ProductController::class, 'revokeUnitConversion'])->middleware('workspace.permission:business.manage');
        Route::get('/workspace/businesses/{businessId}/suppliers', [BusinessPartyController::class, 'suppliers'])->middleware('workspace.permission:business.read');
        Route::post('/workspace/businesses/{businessId}/suppliers', [BusinessPartyController::class, 'storeSupplier'])->middleware('workspace.permission:business.manage');
        Route::get('/workspace/businesses/{businessId}/customers', [BusinessPartyController::class, 'customers'])->middleware('workspace.permission:business.read');
        Route::post('/workspace/businesses/{businessId}/customers', [BusinessPartyController::class, 'storeCustomer'])->middleware('workspace.permission:business.manage');
        Route::get('/workspace/businesses/{businessId}/cash-flow', [F4CashFlowController::class, 'dashboard'])->middleware(['workspace.permission:business.read', 'feature:cash_flow_analysis']);
        Route::put('/workspace/businesses/{businessId}/invoices/{invoiceId}/due-date', [F4CashFlowController::class, 'setInvoiceDueDate'])->middleware(['workspace.permission:business.manage', 'feature:cash_flow_analysis']);
        Route::get('/workspace/businesses/{businessId}/cash-flow/forecast', [F4CashFlowController::class, 'forecastSummary'])->middleware(['workspace.permission:business.read', 'feature:cash_flow_analysis']);
        Route::post('/workspace/businesses/{businessId}/cash-flow/forecast-items', [F4CashFlowController::class, 'createForecast'])->middleware(['workspace.permission:business.manage', 'feature:cash_flow_analysis']);
        Route::get('/workspace/businesses/{businessId}/financial-accounts', [F4CashFlowController::class, 'accounts'])->middleware(['workspace.permission:business.read', 'feature:cash_flow_analysis']);
        Route::post('/workspace/businesses/{businessId}/financial-accounts', [F4CashFlowController::class, 'createAccount'])->middleware(['workspace.permission:business.manage', 'feature:cash_flow_analysis']);
        Route::get('/workspace/businesses/{businessId}/cash-transactions', [F4CashFlowController::class, 'transactions'])->middleware(['workspace.permission:business.read', 'feature:cash_flow_analysis']);
        Route::post('/workspace/businesses/{businessId}/cash-transactions', [F4CashFlowController::class, 'createTransaction'])->middleware(['workspace.permission:business.manage', 'feature:cash_flow_analysis']);
        Route::post('/workspace/businesses/{businessId}/cash-transfers', [F4CashFlowController::class, 'createTransfer'])->middleware(['workspace.permission:business.manage', 'feature:cash_flow_analysis']);
        Route::post('/workspace/businesses/{businessId}/cash-transfers/{transferGroupId}/reverse', [F4CashFlowController::class, 'reverseTransfer'])->middleware(['workspace.permission:business.manage', 'feature:cash_flow_analysis']);
        Route::post('/workspace/businesses/{businessId}/cash-transactions/{transactionId}/reverse', [F4CashFlowController::class, 'reverseTransaction'])->middleware(['workspace.permission:business.manage', 'feature:cash_flow_analysis']);
        Route::post('/workspace/businesses/{businessId}/payments/{paymentId}/record-cash', [F4CashFlowController::class, 'postBusinessPayment'])->middleware(['workspace.permission:business.manage', 'feature:cash_flow_analysis']);
        Route::get('/workspace/businesses/{businessId}/bank-statements', [F4CashFlowController::class, 'statements'])->middleware(['workspace.permission:business.read', 'feature:cash_flow_analysis']);
        Route::get('/workspace/businesses/{businessId}/bank-statements/{statementId}/lines', [F4CashFlowController::class, 'statementLines'])->middleware(['workspace.permission:business.read', 'feature:cash_flow_analysis']);
        Route::get('/workspace/businesses/{businessId}/reconciliation-matches', [F4CashFlowController::class, 'reconciliationMatches'])->middleware(['workspace.permission:business.read', 'feature:cash_flow_analysis']);
        Route::post('/workspace/businesses/{businessId}/bank-statements', [F4CashFlowController::class, 'importStatement'])->middleware(['workspace.permission:business.manage', 'feature:cash_flow_analysis']);
        Route::post('/workspace/businesses/{businessId}/bank-statements/{statementId}/reconcile', [F4CashFlowController::class, 'reconcile'])->middleware(['workspace.permission:business.manage', 'feature:cash_flow_analysis']);
        Route::post('/workspace/businesses/{businessId}/reconciliation-matches/{matchId}/reverse', [F4CashFlowController::class, 'reverseReconciliation'])->middleware(['workspace.permission:business.manage', 'feature:cash_flow_analysis']);
        Route::put('/workspace/businesses/{businessId}/sales/{transactionId}/customer', [F3CustomerRetentionController::class, 'assignCustomer'])->middleware(['workspace.permission:business.manage', 'feature:customer_retention_analysis']);
        Route::get('/workspace/businesses/{businessId}/customer-retention', [F3CustomerRetentionController::class, 'dashboard'])->middleware(['workspace.permission:business.read', 'feature:customer_retention_analysis']);
        Route::get('/workspace/businesses/{businessId}/customer-retention/customers/{customerId}', [F3CustomerRetentionController::class, 'customerDetail'])->middleware(['workspace.permission:business.read', 'feature:customer_retention_analysis']);
        Route::post('/workspace/businesses/{businessId}/customers/{customerId}/activity', [F3CustomerRetentionController::class, 'createActivity'])->middleware(['workspace.permission:business.manage', 'feature:customer_retention_analysis']);
        Route::post('/workspace/businesses/{businessId}/customer-segments', [F3CustomerRetentionController::class, 'createSegment'])->middleware(['workspace.permission:business.manage', 'feature:customer_retention_analysis']);
        Route::put('/workspace/businesses/{businessId}/customer-segments/{segmentId}', [F3CustomerRetentionController::class, 'updateSegment'])->middleware(['workspace.permission:business.manage', 'feature:customer_retention_analysis']);
        Route::delete('/workspace/businesses/{businessId}/customer-segments/{segmentId}', [F3CustomerRetentionController::class, 'deleteSegment'])->middleware(['workspace.permission:business.manage', 'feature:customer_retention_analysis']);
        Route::get('/workspace/businesses/{businessId}/customer-identity-reviews', [F3CustomerRetentionController::class, 'identityReviews'])->middleware(['workspace.permission:business.read', 'feature:customer_retention_analysis']);
        Route::post('/workspace/businesses/{businessId}/customer-identity-reviews', [F3CustomerRetentionController::class, 'createIdentityReview'])->middleware(['workspace.permission:business.manage', 'feature:customer_retention_analysis']);
        Route::post('/workspace/businesses/{businessId}/customer-identity-reviews/{reviewId}/reject', [F3CustomerRetentionController::class, 'rejectIdentityReview'])->middleware(['workspace.permission:business.manage', 'feature:customer_retention_analysis']);
        Route::post('/workspace/businesses/{businessId}/customer-identity-reviews/{reviewId}/merge', [F3CustomerRetentionController::class, 'mergeIdentity'])->middleware(['workspace.permission:business.manage', 'feature:customer_retention_analysis']);
        Route::post('/workspace/businesses/{businessId}/customer-identity-reviews/{reviewId}/reverse', [F3CustomerRetentionController::class, 'reverseIdentityMerge'])->middleware(['workspace.permission:business.manage', 'feature:customer_retention_analysis']);
        Route::get('/workspace/businesses/{businessId}/products/{productId}/supplier-prices', [SupplierPriceController::class, 'history'])->middleware(['workspace.permission:business.read', 'feature:supplier_price_intelligence']);
        Route::post('/workspace/businesses/{businessId}/products/{productId}/supplier-prices', [SupplierPriceController::class, 'store'])->middleware('workspace.permission:business.manage');
        Route::get('/workspace/businesses/{businessId}/supplier-price-intelligence', [SupplierPriceIntelligenceController::class, 'dashboard'])->middleware(['workspace.permission:business.read', 'feature:supplier_price_intelligence']);
        Route::post('/workspace/businesses/{businessId}/supplier-price-reviews/actions', [SupplierPriceIntelligenceController::class, 'action'])->middleware(['workspace.permission:business.manage', 'feature:supplier_price_intelligence']);
        Route::get('/workspace/businesses/{businessId}/documents', [DocumentIntakeController::class, 'index'])->middleware('workspace.permission:records.read');
        Route::get('/workspace/businesses/{businessId}/transactions', [DocumentIntakeController::class, 'transactions'])->middleware('workspace.permission:records.read');
        Route::get('/workspace/businesses/{businessId}/product-profitability', [ProductProfitabilityController::class, 'index'])->middleware(['workspace.permission:records.read', 'feature:product_profitability_analysis']);
        Route::get('/workspace/businesses/{businessId}/profit-leakage/observations', [ProfitLeakageController::class, 'index'])->middleware(['workspace.permission:records.read', 'feature:profit_leakage_detector']);
        Route::post('/workspace/businesses/{businessId}/profit-leakage/observations', [ProfitLeakageController::class, 'store'])->middleware(['workspace.permission:records.create', 'feature:profit_leakage_detector']);
        Route::post('/workspace/businesses/{businessId}/profit-leakage/import', [ProfitLeakageController::class, 'importCsv'])->middleware(['workspace.permission:records.create', 'feature:profit_leakage_detector']);
        Route::post('/workspace/businesses/{businessId}/profit-leakage/import-xlsx', [ProfitLeakageController::class, 'importXlsx'])->middleware(['workspace.permission:records.create', 'feature:profit_leakage_detector']);
        Route::get('/workspace/businesses/{businessId}/profit-leakage/settings', [ProfitLeakageController::class, 'settings'])->middleware(['workspace.permission:records.read', 'feature:profit_leakage_detector']);
        Route::put('/workspace/businesses/{businessId}/profit-leakage/settings', [ProfitLeakageController::class, 'updateSettings'])->middleware(['workspace.permission:records.create', 'feature:profit_leakage_detector']);
        Route::get('/workspace/businesses/{businessId}/profit-leakage/dashboard', [ProfitLeakageController::class, 'dashboard'])->middleware(['workspace.permission:records.read', 'feature:profit_leakage_detector']);
        Route::get('/workspace/businesses/{businessId}/profit-leakage/alerts/{alertKey}/history', [ProfitLeakageController::class, 'history'])->middleware(['workspace.permission:records.read', 'feature:profit_leakage_detector']);
        Route::post('/workspace/businesses/{businessId}/profit-leakage/alerts/{alertKey}/actions', [ProfitLeakageController::class, 'action'])->middleware(['workspace.permission:records.create', 'feature:profit_leakage_detector']);
        Route::get('/workspace/businesses/{businessId}/decision-assistant/context', [DecisionAssistantController::class, 'context'])->middleware(['workspace.permission:records.read', 'feature:ai_business_decision_assistant']);
        Route::post('/workspace/businesses/{businessId}/decision-assistant/ask', [DecisionAssistantController::class, 'ask'])->middleware(['workspace.permission:records.read', 'feature:ai_business_decision_assistant', 'throttle:20,1']);
        Route::get('/workspace/businesses/{businessId}/decision-assistant/conversations', [DecisionAssistantController::class, 'history'])->middleware(['workspace.permission:records.read', 'feature:ai_business_decision_assistant']);
        Route::get('/workspace/businesses/{businessId}/decision-assistant/conversations/{conversationId}', [DecisionAssistantController::class, 'showConversation'])->middleware(['workspace.permission:records.read', 'feature:ai_business_decision_assistant']);
        Route::post('/workspace/businesses/{businessId}/decision-assistant/messages/{messageId}/feedback', [DecisionAssistantController::class, 'feedback'])->middleware(['workspace.permission:records.read', 'feature:ai_business_decision_assistant', 'throttle:30,1']);
        Route::post('/workspace/businesses/{businessId}/decision-assistant/proposals/{proposalId}/decision', [DecisionAssistantController::class, 'decideProposal'])->middleware(['workspace.permission:records.create', 'feature:ai_business_decision_assistant', 'throttle:10,1']);
        Route::get('/workspace/businesses/{businessId}/purchasing/settings', [SmartPurchasingController::class, 'settings'])->middleware(['workspace.permission:records.read', 'feature:smart_purchasing_assistant']);
        Route::put('/workspace/businesses/{businessId}/purchasing/settings', [SmartPurchasingController::class, 'updateSettings'])->middleware(['workspace.permission:records.create', 'feature:smart_purchasing_assistant']);
        Route::get('/workspace/businesses/{businessId}/purchasing/items', [SmartPurchasingController::class, 'index'])->middleware(['workspace.permission:records.read', 'feature:smart_purchasing_assistant']);
        Route::post('/workspace/businesses/{businessId}/purchasing/import', [SmartPurchasingController::class, 'importCsv'])->middleware(['workspace.permission:records.create', 'feature:smart_purchasing_assistant']);
        Route::post('/workspace/businesses/{businessId}/purchasing/items', [SmartPurchasingController::class, 'storeItem'])->middleware(['workspace.permission:records.create', 'feature:smart_purchasing_assistant']);
        Route::post('/workspace/businesses/{businessId}/purchasing/items/{itemId}/demand', [SmartPurchasingController::class, 'storeDemand'])->middleware(['workspace.permission:records.create', 'feature:smart_purchasing_assistant']);
        Route::post('/workspace/businesses/{businessId}/purchasing/items/{itemId}/stock-snapshots', [SmartPurchasingController::class, 'storeStock'])->middleware(['workspace.permission:records.create', 'feature:smart_purchasing_assistant']);
        Route::post('/workspace/businesses/{businessId}/purchasing/items/{itemId}/inbound-supplies', [SmartPurchasingController::class, 'storeInbound'])->middleware(['workspace.permission:records.create', 'feature:smart_purchasing_assistant']);
        Route::post('/workspace/businesses/{businessId}/purchasing/items/{itemId}/supplier-constraints', [SmartPurchasingController::class, 'storeSupplierConstraint'])->middleware(['workspace.permission:records.create', 'feature:smart_purchasing_assistant']);
        Route::get('/workspace/businesses/{businessId}/purchasing/items/{itemId}/recommendation', [SmartPurchasingController::class, 'recommendation'])->middleware(['workspace.permission:records.read', 'feature:smart_purchasing_assistant']);
        Route::post('/workspace/businesses/{businessId}/purchasing/items/{itemId}/recommendation-snapshots', [SmartPurchasingController::class, 'generateRecommendation'])->middleware(['workspace.permission:records.create', 'feature:smart_purchasing_assistant']);
        Route::get('/workspace/businesses/{businessId}/purchasing/items/{itemId}/recommendation-history', [SmartPurchasingController::class, 'recommendationHistory'])->middleware(['workspace.permission:records.read', 'feature:smart_purchasing_assistant']);
        Route::post('/workspace/businesses/{businessId}/purchasing/items/{itemId}/recommendation-snapshots/{snapshotId}/decisions', [SmartPurchasingController::class, 'recordDecision'])->middleware(['workspace.permission:records.create', 'feature:smart_purchasing_assistant']);

        Route::get('/workspace/businesses/{businessId}/complaints', [ComplaintAnalysisController::class, 'index'])->middleware(['workspace.permission:records.read', 'feature:customer_complaint_analysis']);
        Route::post('/workspace/businesses/{businessId}/complaints', [ComplaintAnalysisController::class, 'store'])->middleware(['workspace.permission:records.create', 'feature:customer_complaint_analysis']);
        Route::post('/workspace/businesses/{businessId}/complaints/import', [ComplaintAnalysisController::class, 'importCsv'])->middleware(['workspace.permission:records.create', 'feature:customer_complaint_analysis']);
        Route::get('/workspace/businesses/{businessId}/complaint-dashboard', [ComplaintAnalysisController::class, 'dashboard'])->middleware(['workspace.permission:records.read', 'feature:customer_complaint_analysis']);
        Route::get('/workspace/businesses/{businessId}/complaints/{caseId}', [ComplaintAnalysisController::class, 'show'])->middleware(['workspace.permission:records.read', 'feature:customer_complaint_analysis']);
        Route::put('/workspace/businesses/{businessId}/complaints/{caseId}', [ComplaintAnalysisController::class, 'update'])->middleware(['workspace.permission:records.create', 'feature:customer_complaint_analysis']);
        Route::post('/workspace/businesses/{businessId}/complaints/{caseId}/actions', [ComplaintAnalysisController::class, 'action'])->middleware(['workspace.permission:records.create', 'feature:customer_complaint_analysis']);
        Route::get('/workspace/businesses/{businessId}/expenses', [ExpenseLeakDetectorController::class, 'index'])->middleware(['workspace.permission:records.read', 'feature:expense_leak_detector']);
        Route::post('/workspace/businesses/{businessId}/expenses', [ExpenseLeakDetectorController::class, 'store'])->middleware(['workspace.permission:records.create', 'feature:expense_leak_detector']);
        Route::post('/workspace/businesses/{businessId}/expenses/import', [ExpenseLeakDetectorController::class, 'importCsv'])->middleware(['workspace.permission:records.create', 'feature:expense_leak_detector']);
        Route::get('/workspace/businesses/{businessId}/expense-leak-dashboard', [ExpenseLeakDetectorController::class, 'dashboard'])->middleware(['workspace.permission:records.read', 'feature:expense_leak_detector']);
        Route::put('/workspace/businesses/{businessId}/expenses/{expenseId}', [ExpenseLeakDetectorController::class, 'correct'])->middleware(['workspace.permission:records.create', 'feature:expense_leak_detector']);
        Route::post('/workspace/businesses/{businessId}/expenses/{expenseId}/post', [ExpenseLeakDetectorController::class, 'post'])->middleware(['workspace.permission:records.create', 'feature:expense_leak_detector']);
        Route::post('/workspace/businesses/{businessId}/expenses/{expenseId}/reverse', [ExpenseLeakDetectorController::class, 'reverse'])->middleware(['workspace.permission:records.create', 'feature:expense_leak_detector']);
        Route::post('/workspace/businesses/{businessId}/expense-alerts/{alertKey}/actions', [ExpenseLeakDetectorController::class, 'alertAction'])->middleware(['workspace.permission:records.create', 'feature:expense_leak_detector']);
        Route::get('/workspace/businesses/{businessId}/payments', [BusinessPaymentController::class, 'index'])->middleware('workspace.permission:records.read');
        Route::post('/workspace/businesses/{businessId}/payments', [BusinessPaymentController::class, 'store'])->middleware('workspace.permission:records.create');
        Route::post('/workspace/businesses/{businessId}/payments/{paymentId}/allocate', [BusinessPaymentController::class, 'allocate'])->middleware('workspace.permission:records.create');
        Route::post('/workspace/businesses/{businessId}/payments/{paymentId}/reverse', [BusinessPaymentController::class, 'reverse'])->middleware('workspace.permission:records.create');
        Route::post('/workspace/businesses/{businessId}/payments/{paymentId}/reconcile', [BusinessPaymentController::class, 'reconcile'])->middleware('workspace.permission:records.create');
        Route::post('/workspace/businesses/{businessId}/payments/{paymentId}/unreconcile', [BusinessPaymentController::class, 'unreconcile'])->middleware('workspace.permission:records.create');
        Route::post('/workspace/businesses/{businessId}/returns/{returnId}/apply-credit', [BusinessPaymentController::class, 'applyCreditNote'])->middleware('workspace.permission:records.create');
        Route::post('/workspace/businesses/{businessId}/credit-note-applications/{allocationId}/reverse', [BusinessPaymentController::class, 'reverseCreditNoteApplication'])->middleware('workspace.permission:records.create');
        Route::get('/workspace/businesses/{businessId}/balances', [BusinessPaymentController::class, 'balances'])->middleware('workspace.permission:records.read');
        Route::post('/workspace/businesses/{businessId}/transactions/{transactionId}/goods-receipts', [GoodsReceiptController::class, 'store'])->middleware('workspace.permission:records.create');
        Route::post('/workspace/businesses/{businessId}/transactions/{transactionId}/fulfilments', [SalesFulfilmentController::class, 'store'])->middleware('workspace.permission:records.create');
        Route::post('/workspace/businesses/{businessId}/transactions/{transactionId}/returns', [SalesReturnController::class, 'store'])->middleware('workspace.permission:records.create');
        Route::get('/workspace/businesses/{businessId}/transactions/{transactionId}/returns', [SalesReturnController::class, 'index'])->middleware('workspace.permission:records.read');
        Route::post('/workspace/businesses/{businessId}/returns/{returnId}/reverse', [SalesReturnController::class, 'reverse'])->middleware('workspace.permission:records.create');
        Route::post('/workspace/businesses/{businessId}/fulfilments/{fulfilmentId}/reverse', [SalesFulfilmentController::class, 'reverse'])->middleware('workspace.permission:records.create');
        Route::post('/workspace/businesses/{businessId}/goods-receipts/{receiptId}/reverse', [GoodsReceiptController::class, 'reverse'])->middleware('workspace.permission:records.create');
        Route::get('/workspace/businesses/{businessId}/stock', [GoodsReceiptController::class, 'stock'])->middleware('workspace.permission:records.read');
        Route::get('/workspace/businesses/{businessId}/stock/movements', [GoodsReceiptController::class, 'movements'])->middleware('workspace.permission:records.read');
        Route::post('/workspace/businesses/{businessId}/documents/{fileId}/intake', [DocumentIntakeController::class, 'intake'])->middleware('workspace.permission:records.create');
        Route::post('/workspace/businesses/{businessId}/documents/{documentId}/extract', [DocumentIntakeController::class, 'extract'])->middleware(['workspace.permission:records.create', 'throttle:5,1']);
        Route::get('/workspace/businesses/{businessId}/documents/{documentId}/history', [DocumentIntakeController::class, 'history'])->middleware('workspace.permission:records.read');
        Route::get('/workspace/businesses/{businessId}/documents/{documentId}/revisions', [DocumentIntakeController::class, 'revisions'])->middleware('workspace.permission:records.read');
        Route::get('/workspace/businesses/{businessId}/documents/{documentId}', [DocumentIntakeController::class, 'show'])->middleware('workspace.permission:records.read');
        Route::put('/workspace/businesses/{businessId}/documents/{documentId}/review', [DocumentIntakeController::class, 'review'])->middleware('workspace.permission:records.create');
        Route::post('/workspace/businesses/{businessId}/documents/{documentId}/approve', [DocumentIntakeController::class, 'approve'])->middleware('workspace.permission:records.create');
        Route::post('/workspace/businesses/{businessId}/documents/{documentId}/reject', [DocumentIntakeController::class, 'reject'])->middleware('workspace.permission:records.create');
        Route::get('/workspace/files', [WorkspaceFileController::class, 'index'])->middleware('workspace.permission:records.read');
        Route::post('/workspace/files', [WorkspaceFileController::class, 'store'])->middleware('workspace.permission:records.create');
        Route::get('/workspace/files/{fileId}/csv-preview', [WorkspaceFileController::class, 'csvPreview'])->middleware('workspace.permission:records.read');
        Route::get('/workspace/files/{fileId}/preview', [WorkspaceFileController::class, 'preview'])->middleware('workspace.permission:records.read');
        Route::get('/workspace/files/{fileId}', [WorkspaceFileController::class, 'download'])->middleware('workspace.permission:records.read');
        Route::delete('/workspace/files/{fileId}', [WorkspaceFileController::class, 'destroy'])->middleware('workspace.permission:records.delete');
        Route::get('/workspace/members', [WorkspaceMembershipController::class, 'members'])->middleware('workspace.permission:workspace.read');
        Route::post('/workspace/invitations', [WorkspaceMembershipController::class, 'invite'])->middleware('workspace.permission:business.manage');
        Route::delete('/workspace/invitations/{invitationId}', [WorkspaceMembershipController::class, 'revokeInvitation'])->middleware('workspace.permission:business.manage');
        Route::put('/workspace/members/{userId}/role', [WorkspaceMembershipController::class, 'changeRole'])->middleware('workspace.permission:business.manage');
        Route::delete('/workspace/members/{userId}', [WorkspaceMembershipController::class, 'revokeMember'])->middleware('workspace.permission:business.manage');
        Route::post('/workspace/members/{userId}/business-access', [WorkspaceScopeController::class, 'grantBusinessAccess'])->middleware('workspace.permission:business.manage');
        Route::delete('/workspace/members/{userId}/business-access', [WorkspaceScopeController::class, 'revokeBusinessAccess'])->middleware('workspace.permission:business.manage');
        Route::post('/workspace/members/{userId}/branch-access', [WorkspaceScopeController::class, 'grantBranchAccess'])->middleware('workspace.permission:branch.manage');
        Route::delete('/workspace/members/{userId}/branch-access', [WorkspaceScopeController::class, 'revokeBranchAccess'])->middleware('workspace.permission:branch.manage');

        Route::get('/workspace/context', function () {
            $membership = request()->attributes->get('workspace_membership');

            return response()->json(['data' => [
                'workspace_id' => request()->attributes->get('workspace_id'),
                'role' => $membership->role_key,
            ]]);
        })->middleware('workspace.permission:workspace.read');

        Route::get('/workspace/features/{featureKey}', function (string $featureKey) {
            $enabled = app(FeatureEntitlementService::class)->allows(
                request()->attributes->get('workspace_id'),
                $featureKey,
            );

            return response()->json(['data' => [
                'feature_key' => $featureKey,
                'enabled' => $enabled,
            ]]);
        })->middleware('workspace.permission:workspace.read');
    });
});
