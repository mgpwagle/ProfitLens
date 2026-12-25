<?php

namespace App\Http\Workflows\Api\V1;

use App\BusinessObjects\Features\F4CashFlowBusinessObject;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

final class F4CashFlowWorkflowHandler
{
    private function auth(Request $request, string $businessId, WorkspaceBusinessAccess $access): string
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($membership !== null && $access->allows(
            $workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId
        ), 404);
        return $workspaceId;
    }

    public function setInvoiceDueDate(Request $request, string $businessId, string $invoiceId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object, AuditLogger $audit)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        $data = $request->validate(['due_date' => ['nullable', 'date_format:Y-m-d']]);
        $record = $object->setInvoiceDueDate($workspaceId, $businessId, $invoiceId, $data['due_date'] ?? null);
        $audit->record('F4_INVOICE_DUE_DATE_UPDATED', $workspaceId, (string) $request->user()->id, [
            'business_id' => $businessId, 'invoice_id' => $invoiceId, 'due_date' => $data['due_date'] ?? null,
        ]);
        return response()->json(['data' => $record]);
    }

    public function forecastSummary(Request $request, string $businessId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
        ]);
        if (isset($filters['currency'])) $filters['currency'] = strtoupper($filters['currency']);
        return response()->json(['data' => $object->forecastSummary($workspaceId, $businessId, $filters)]);
    }

    public function createForecast(Request $request, string $businessId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        $data = $request->validate([
            'account_id' => ['nullable', 'uuid'],
            'direction' => ['required', 'in:IN,OUT'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'expected_date' => ['required', 'date_format:Y-m-d'],
            'category' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'confidence' => ['nullable', 'numeric', 'between:0,100'],
        ]);
        $data['confidence'] = $data['confidence'] ?? 100;
        return response()->json(['data' => $object->createForecast($data + [
            'workspace_id' => $workspaceId, 'business_id' => $businessId, 'user_id' => (string) $request->user()->id,
        ])], 201);
    }

    public function dashboard(Request $request, string $businessId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'account_id' => ['nullable', 'uuid'],
            'category' => ['nullable', 'string', 'max:80'],
            'outlook_days' => ['nullable', 'integer', 'in:7,14,30,60,90'],
        ]);
        return response()->json(['data' => $object->dashboard($workspaceId, $businessId, $filters)]);
    }

    public function accounts(Request $request, string $businessId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        return response()->json(['data' => $object->accounts($this->auth($request, $businessId, $access), $businessId)]);
    }

    public function createAccount(Request $request, string $businessId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        $data = $request->validate([
            'account_code' => ['required', 'string', 'max:64'],
            'account_name' => ['required', 'string', 'max:160'],
            'account_type' => ['required', 'in:CASH,BANK,WALLET,OTHER'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'opening_balance' => ['nullable', 'numeric', 'decimal:0,2'],
            'opening_balance_date' => ['nullable', 'required_with:opening_balance', 'date_format:Y-m-d'],
            'institution_name' => ['nullable', 'string', 'max:160'],
            'account_number_masked' => ['nullable', 'string', 'max:40'],
        ]);
        return response()->json(['data' => $object->createAccount($data + [
            'workspace_id' => $workspaceId, 'business_id' => $businessId, 'user_id' => (string) $request->user()->id,
        ])], 201);
    }

    public function transactions(Request $request, string $businessId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'account_id' => ['nullable', 'uuid'],
            'category' => ['nullable', 'string', 'max:80'],
        ]);
        return response()->json(['data' => $object->transactions($workspaceId, $businessId, $filters)]);
    }

    public function statements(Request $request, string $businessId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        return response()->json(['data' => $object->statements($workspaceId, $businessId)]);
    }

    public function statementLines(Request $request, string $businessId, string $statementId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        return response()->json(['data' => $object->statementLines($workspaceId, $businessId, $statementId)]);
    }

    public function reconciliationMatches(Request $request, string $businessId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        $filters = $request->validate([
            'status' => ['nullable', 'in:MATCHED,REVERSED'],
            'statement_id' => ['nullable', 'uuid'],
        ]);
        return response()->json(['data' => $object->reconciliationMatches($workspaceId, $businessId, $filters)]);
    }

    public function createTransaction(Request $request, string $businessId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        $data = $request->validate([
            'account_id' => ['required', 'uuid'],
            'entry_type' => ['required', 'in:RECEIPT,PAYMENT,ADJUSTMENT'],
            'direction' => ['required', 'in:IN,OUT'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'category' => ['nullable', 'string', 'max:80'],
            'reference' => ['nullable', 'string', 'max:120'],
            'counterparty_name' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'uuid'],
        ]);
        return response()->json(['data' => $object->createTransaction($data + [
            'workspace_id' => $workspaceId, 'business_id' => $businessId, 'user_id' => (string) $request->user()->id,
        ])], 201);
    }

    public function createTransfer(Request $request, string $businessId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        $data = $request->validate([
            'from_account_id' => ['required', 'uuid', 'different:to_account_id'],
            'to_account_id' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        return response()->json(['data' => $object->createTransfer($data + [
            'workspace_id' => $workspaceId, 'business_id' => $businessId, 'user_id' => (string) $request->user()->id,
        ])], 201);
    }

    public function reverseTransfer(Request $request, string $businessId, string $transferGroupId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        return response()->json(['data' => $object->reverseTransfer(
            $workspaceId, $businessId, $transferGroupId, (string) $request->user()->id, $data['reason']
        )]);
    }

    public function postBusinessPayment(Request $request, string $businessId, string $paymentId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        $data = $request->validate(['account_id' => ['required', 'uuid']]);
        return response()->json(['data' => $object->postBusinessPayment(
            $workspaceId, $businessId, $paymentId, $data['account_id'], (string) $request->user()->id
        )], 201);
    }

    public function reverseTransaction(Request $request, string $businessId, string $transactionId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        return response()->json(['data' => $object->reverseTransaction(
            $workspaceId, $businessId, $transactionId, (string) $request->user()->id, $data['reason']
        )]);
    }

    public function import(Request $request, string $businessId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        $data = $request->validate([
            'account_id' => ['required', 'uuid'],
            'content_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_file_name' => ['nullable', 'string', 'max:255'],
            'statement_start' => ['required', 'date_format:Y-m-d'],
            'statement_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:statement_start'],
            'opening_balance' => ['nullable', 'numeric'],
            'closing_balance' => ['nullable', 'numeric'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'lines' => ['required', 'array', 'min:1', 'max:5000'],
            'lines.*.posted_on' => ['required', 'date_format:Y-m-d'],
            'lines.*.bank_reference' => ['nullable', 'string', 'max:120'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.debit_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'lines.*.credit_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'lines.*.running_balance' => ['nullable', 'numeric'],
        ]);
        return response()->json(['data' => $object->import($data + [
            'workspace_id' => $workspaceId, 'business_id' => $businessId,
            'imported_by_user_id' => (string) $request->user()->id,
        ])], 201);
    }

    public function reconcile(Request $request, string $businessId, string $statementId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        $data = $request->validate(['statement_line_id' => ['required', 'uuid'], 'cash_transaction_id' => ['required', 'uuid']]);
        return response()->json(['data' => $object->reconcile(
            $workspaceId, $businessId, $statementId, $data['statement_line_id'], $data['cash_transaction_id'], (string) $request->user()->id
        )]);
    }

    public function reverseReconciliation(Request $request, string $businessId, string $matchId, WorkspaceBusinessAccess $access, F4CashFlowBusinessObject $object)
    {
        $workspaceId = $this->auth($request, $businessId, $access);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        return response()->json(['data' => $object->reverseReconciliation(
            $workspaceId, $businessId, $matchId, (string) $request->user()->id, $data['reason']
        )]);
    }
}
