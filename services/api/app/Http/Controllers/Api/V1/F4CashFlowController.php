<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\F4CashFlowBusinessObject;
use App\Http\Controllers\Controller;
use App\Http\Workflows\Api\V1\F4CashFlowWorkflowHandler;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

final class F4CashFlowController extends Controller
{
    public function __construct(private readonly F4CashFlowWorkflowHandler $workflow, private readonly F4CashFlowBusinessObject $object) {}

    public function setInvoiceDueDate(Request $request, string $businessId, string $invoiceId, WorkspaceBusinessAccess $access, \App\Services\AuditLogger $audit) { return $this->workflow->setInvoiceDueDate($request, $businessId, $invoiceId, $access, $this->object, $audit); }
    public function forecastSummary(Request $request, string $businessId, WorkspaceBusinessAccess $access) { return $this->workflow->forecastSummary($request, $businessId, $access, $this->object); }
    public function createForecast(Request $request, string $businessId, WorkspaceBusinessAccess $access) { return $this->workflow->createForecast($request, $businessId, $access, $this->object); }
    public function dashboard(Request $request, string $businessId, WorkspaceBusinessAccess $access) { return $this->workflow->dashboard($request, $businessId, $access, $this->object); }
    public function accounts(Request $request, string $businessId, WorkspaceBusinessAccess $access) { return $this->workflow->accounts($request, $businessId, $access, $this->object); }
    public function createAccount(Request $request, string $businessId, WorkspaceBusinessAccess $access) { return $this->workflow->createAccount($request, $businessId, $access, $this->object); }
    public function transactions(Request $request, string $businessId, WorkspaceBusinessAccess $access) { return $this->workflow->transactions($request, $businessId, $access, $this->object); }
    public function statements(Request $request, string $businessId, WorkspaceBusinessAccess $access) { return $this->workflow->statements($request, $businessId, $access, $this->object); }
    public function statementLines(Request $request, string $businessId, string $statementId, WorkspaceBusinessAccess $access) { return $this->workflow->statementLines($request, $businessId, $statementId, $access, $this->object); }
    public function reconciliationMatches(Request $request, string $businessId, WorkspaceBusinessAccess $access) { return $this->workflow->reconciliationMatches($request, $businessId, $access, $this->object); }
    public function createTransaction(Request $request, string $businessId, WorkspaceBusinessAccess $access) { return $this->workflow->createTransaction($request, $businessId, $access, $this->object); }
    public function createTransfer(Request $request, string $businessId, WorkspaceBusinessAccess $access) { return $this->workflow->createTransfer($request, $businessId, $access, $this->object); }
    public function reverseTransfer(Request $request, string $businessId, string $transferGroupId, WorkspaceBusinessAccess $access) { return $this->workflow->reverseTransfer($request, $businessId, $transferGroupId, $access, $this->object); }
    public function postBusinessPayment(Request $request, string $businessId, string $paymentId, WorkspaceBusinessAccess $access) { return $this->workflow->postBusinessPayment($request, $businessId, $paymentId, $access, $this->object); }
    public function reverseTransaction(Request $request, string $businessId, string $transactionId, WorkspaceBusinessAccess $access) { return $this->workflow->reverseTransaction($request, $businessId, $transactionId, $access, $this->object); }
    public function importStatement(Request $request, string $businessId, WorkspaceBusinessAccess $access) { return $this->workflow->import($request, $businessId, $access, $this->object); }
    public function reconcile(Request $request, string $businessId, string $statementId, WorkspaceBusinessAccess $access) { return $this->workflow->reconcile($request, $businessId, $statementId, $access, $this->object); }
    public function reverseReconciliation(Request $request, string $businessId, string $matchId, WorkspaceBusinessAccess $access) { return $this->workflow->reverseReconciliation($request, $businessId, $matchId, $access, $this->object); }
}
