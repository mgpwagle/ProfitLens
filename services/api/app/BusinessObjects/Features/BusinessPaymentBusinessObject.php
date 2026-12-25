<?php

namespace App\BusinessObjects\Features;

use App\Http\Controllers\Controller;
use App\Repositories\F4CashFlowRepository;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BusinessPaymentBusinessObject
{
    public function store(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->authorizeBusiness($request, $businessId, $access);
        $data = $request->validate([
            'payment_type' => ['required', 'in:CUSTOMER_RECEIPT,SUPPLIER_PAYMENT,CUSTOMER_REFUND,SUPPLIER_REFUND'],
            'counterparty_name' => ['required', 'string', 'min:1', 'max:200'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'currency' => ['required', 'string', 'size:3'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'payment_method' => ['nullable', 'string', 'max:32'],
            'financial_account_id' => ['nullable', 'uuid'],
            'reference' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['required', 'uuid'],
            'credit_note_id' => ['nullable', 'uuid', 'required_if:payment_type,CUSTOMER_REFUND'],
            'allocations' => ['sometimes', 'array', 'max:100'],
            'allocations.*.invoice_transaction_id' => ['required', 'uuid'],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ]);

        $paymentId = (string) Str::uuid();
        DB::transaction(function () use ($workspaceId, $businessId, $userId, $data, $paymentId, $audit): void {
            DB::table('businesses')->where('workspace_id', $workspaceId)->where('id', $businessId)->lockForUpdate()->first();
            $existing = DB::table('business_payments')->where('workspace_id', $workspaceId)
                ->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                if ($existing->business_id !== $businessId || $existing->payment_type !== $data['payment_type']
                    || number_format((float) $existing->amount, 2, '.', '') !== number_format((float) $data['amount'], 2, '.', '')
                    || $existing->currency !== strtoupper($data['currency'])
                    || $existing->payment_date !== $data['payment_date']) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This key is already used by a different payment payload.']);
                }
                if (!empty($data['financial_account_id'])) {
                    try {
                        app(F4CashFlowRepository::class)->postBusinessPayment(
                            $workspaceId, $businessId, $existing->id, $data['financial_account_id'], $userId
                        );
                    } catch (\DomainException $exception) {
                        throw ValidationException::withMessages(['financial_account_id' => $exception->getMessage()]);
                    }
                }
                return;
            }

            $amount = BigDecimal::of((string) $data['amount'])->toScale(2, RoundingMode::UNNECESSARY);
            $counterpartyFingerprint = hash('sha256', mb_strtolower(trim($data['counterparty_name'])));
            $duplicateFingerprint = null;
            if (filled($data['reference'] ?? null)) {
                $duplicateFingerprint = hash('sha256', implode('|', [
                    $counterpartyFingerprint,
                    mb_strtolower(trim((string) $data['reference'])),
                ]));
                $duplicate = DB::table('business_payments')->where('workspace_id', $workspaceId)
                    ->where('business_id', $businessId)->where('payment_type', $data['payment_type'])
                    ->where('duplicate_fingerprint', $duplicateFingerprint)->where('status', 'POSTED')->exists();
                if ($duplicate) {
                    throw ValidationException::withMessages(['reference' => 'A posted payment with this counterparty and reference already exists.']);
                }
            }

            DB::table('business_payments')->insert([
                'id' => $paymentId, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                'payment_type' => $data['payment_type'], 'counterparty_name' => trim($data['counterparty_name']),
                'counterparty_fingerprint' => $counterpartyFingerprint, 'duplicate_fingerprint' => $duplicateFingerprint,
                'amount' => $amount->__toString(), 'allocated_amount' => '0.00',
                'unallocated_amount' => $amount->__toString(), 'currency' => strtoupper($data['currency']),
                'payment_method' => $data['payment_method'] ?? null, 'reference' => $data['reference'] ?? null,
                'payment_date' => $data['payment_date'], 'status' => 'POSTED',
                'idempotency_key' => $data['idempotency_key'], 'created_by_user_id' => $userId,
                'created_at' => now(),
            ]);

            $allocated = BigDecimal::zero();
            if ($data['payment_type'] === 'CUSTOMER_REFUND') {
                if (!empty($data['allocations'])) {
                    throw ValidationException::withMessages(['allocations' => 'Customer refunds are linked to a credit note, not allocated to an invoice.']);
                }
                $allocated = $this->allocateRefund(
                    $workspaceId, $businessId, $userId, $paymentId, $data['credit_note_id'],
                    $amount, $data['currency'], $data['idempotency_key'], $audit
                );
            } elseif (in_array($data['payment_type'], ['CUSTOMER_RECEIPT', 'SUPPLIER_PAYMENT'], true)) {
                foreach ($data['allocations'] ?? [] as $index => $allocation) {
                    $allocated = $allocated->plus($this->allocateInvoice(
                        $workspaceId, $businessId, $userId, $paymentId, $data['payment_type'],
                        $allocation['invoice_transaction_id'], (string) $allocation['amount'], $data['currency'],
                        (string) Str::uuid(), $index === 0 ? $data['idempotency_key'] : null
                    ));
                }
            } elseif (!empty($data['allocations'])) {
                throw ValidationException::withMessages(['allocations' => 'Supplier refunds are recorded as unapplied incoming refunds; invoice allocation is not supported.']);
            }

            if ($allocated->isGreaterThan($amount)) {
                throw ValidationException::withMessages(['allocations' => 'Allocations exceed the payment amount.']);
            }
            DB::table('business_payments')->where('workspace_id', $workspaceId)->where('id', $paymentId)->update([
                'allocated_amount' => $allocated->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'unallocated_amount' => $amount->minus($allocated)->toScale(2, RoundingMode::HALF_UP)->__toString(),
            ]);
            if (!empty($data['financial_account_id'])) {
                try {
                    app(F4CashFlowRepository::class)->postBusinessPayment(
                        $workspaceId, $businessId, $paymentId, $data['financial_account_id'], $userId
                    );
                } catch (\DomainException $exception) {
                    throw ValidationException::withMessages(['financial_account_id' => $exception->getMessage()]);
                }
            }
            $audit->record('BUSINESS_PAYMENT_POSTED', $workspaceId, $userId, [
                'business_id' => $businessId, 'payment_id' => $paymentId,
                'payment_type' => $data['payment_type'], 'amount' => $amount->__toString(),
                'allocated_amount' => $allocated->__toString(),
            ]);
        });

        $record = DB::table('business_payments')->where('workspace_id', $workspaceId)
            ->where('idempotency_key', $data['idempotency_key'])->first();
        return response()->json(['data' => $record], $record->id === $paymentId ? 201 : 200);
    }

    public function allocate(Request $request, string $businessId, string $paymentId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->authorizeBusiness($request, $businessId, $access);
        $data = $request->validate([
            'idempotency_key' => ['required', 'uuid'],
            'allocations' => ['required', 'array', 'min:1', 'max:100'],
            'allocations.*.invoice_transaction_id' => ['required', 'uuid'],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ]);

        $result = DB::transaction(function () use ($workspaceId, $businessId, $userId, $paymentId, $data, $audit): array {
            $payment = DB::table('business_payments')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $paymentId)->lockForUpdate()->first();
            abort_if(!$payment, 404);
            abort_unless($payment->status === 'POSTED', 409, 'Only posted payments can be allocated.');
            abort_unless(in_array($payment->payment_type, ['CUSTOMER_RECEIPT', 'SUPPLIER_PAYMENT'], true), 422,
                'Refunds cannot be allocated to invoices.');
            $existing = DB::table('business_payment_allocations')->where('workspace_id', $workspaceId)
                ->where('request_idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                abort_unless($existing->payment_id === $paymentId, 409, 'Idempotency key belongs to another payment.');
                return ['payment_id' => $paymentId, 'idempotent_replay' => true];
            }

            $total = BigDecimal::zero();
            foreach ($data['allocations'] as $index => $allocation) {
                $total = $total->plus($this->allocateInvoice(
                    $workspaceId, $businessId, $userId, $paymentId, $payment->payment_type,
                    $allocation['invoice_transaction_id'], (string) $allocation['amount'], $payment->currency,
                    (string) Str::uuid(), $index === 0 ? $data['idempotency_key'] : null
                ));
            }
            $newAllocated = BigDecimal::of((string) $payment->allocated_amount)->plus($total);
            $unallocated = BigDecimal::of((string) $payment->amount)->minus($newAllocated);
            if ($unallocated->isNegative()) {
                throw ValidationException::withMessages(['allocations' => 'Allocations exceed the unallocated payment balance.']);
            }
            DB::table('business_payments')->where('workspace_id', $workspaceId)->where('id', $paymentId)->update([
                'allocated_amount' => $newAllocated->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'unallocated_amount' => $unallocated->toScale(2, RoundingMode::HALF_UP)->__toString(),
            ]);
            $audit->record('BUSINESS_PAYMENT_ALLOCATED', $workspaceId, $userId, [
                'business_id' => $businessId, 'payment_id' => $paymentId,
                'allocation_total' => $total->__toString(), 'allocation_count' => count($data['allocations']),
            ]);
            return ['payment_id' => $paymentId, 'allocated_amount' => $newAllocated->__toString(),
                'unallocated_amount' => $unallocated->__toString(), 'idempotent_replay' => false];
        });
        return response()->json(['data' => $result]);
    }

    public function applyCreditNote(Request $request, string $businessId, string $returnId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->authorizeBusiness($request, $businessId, $access);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $result = DB::transaction(function () use ($workspaceId, $businessId, $userId, $returnId, $data, $audit): array {
            $credit = DB::table('sales_returns')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $returnId)->lockForUpdate()->first();
            abort_if(!$credit, 404);
            abort_unless($credit->status === 'POSTED', 409, 'Only posted credit notes can be applied.');
            $existing = DB::table('business_payment_allocations')->where('workspace_id', $workspaceId)
                ->where('request_idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                abort_unless($existing->sales_return_id === $returnId && $existing->allocation_type === 'CREDIT_NOTE', 409);
                return ['allocation_id' => $existing->id, 'idempotent_replay' => true];
            }
            $invoice = DB::table('business_transactions')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $credit->sales_transaction_id)
                ->lockForUpdate()->first();
            abort_if(!$invoice, 404);
            $available = $this->creditNoteAvailable($workspaceId, $returnId);
            $amount = BigDecimal::of((string) $data['amount'])->toScale(2, RoundingMode::UNNECESSARY);
            if ($amount->isGreaterThan($available)) {
                throw ValidationException::withMessages(['amount' => 'Credit note application exceeds the unused credit balance.']);
            }
            $outstanding = $this->invoiceOutstanding($workspaceId, $invoice);
            if ($amount->isGreaterThan($outstanding)) {
                throw ValidationException::withMessages(['amount' => 'Credit note application exceeds the invoice outstanding balance.']);
            }
            $id = (string) Str::uuid();
            $this->insertAllocation($workspaceId, $businessId, $userId, $id, null, $returnId,
                $invoice->id, 'CREDIT_NOTE', $amount, (string) Str::uuid(), $data['idempotency_key']);
            $audit->record('CREDIT_NOTE_APPLIED', $workspaceId, $userId, [
                'business_id' => $businessId, 'sales_return_id' => $returnId,
                'invoice_transaction_id' => $invoice->id, 'amount' => $amount->__toString(),
            ]);
            return ['allocation_id' => $id, 'amount' => $amount->__toString(), 'idempotent_replay' => false];
        });
        return response()->json(['data' => $result]);
    }

    public function reverseCreditNoteApplication(Request $request, string $businessId, string $allocationId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->authorizeBusiness($request, $businessId, $access);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $result = DB::transaction(function () use ($workspaceId, $businessId, $userId, $allocationId, $data, $audit): array {
            $allocationReference = DB::table('business_payment_allocations')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $allocationId)
                ->where('allocation_type', 'CREDIT_NOTE')->first();
            abort_if(!$allocationReference, 404);
            DB::table('sales_returns')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $allocationReference->sales_return_id)
                ->lockForUpdate()->first();
            $allocation = DB::table('business_payment_allocations')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $allocationId)
                ->where('allocation_type', 'CREDIT_NOTE')->lockForUpdate()->first();
            abort_if(!$allocation, 404);
            if ($allocation->status === 'REVERSED') return ['id' => $allocationId, 'already_reversed' => true];
            abort_unless($allocation->status === 'POSTED', 409);
            DB::table('business_payment_allocations')->where('workspace_id', $workspaceId)->where('id', $allocationId)
                ->update(['status' => 'REVERSED', 'reversed_by_user_id' => $userId, 'reversed_at' => now()]);
            $audit->record('CREDIT_NOTE_APPLICATION_REVERSED', $workspaceId, $userId, [
                'business_id' => $businessId, 'allocation_id' => $allocationId, 'reason' => $data['reason'],
            ]);
            return ['id' => $allocationId, 'already_reversed' => false];
        });
        return response()->json(['data' => $result]);
    }

    public function reconcile(Request $request, string $businessId, string $paymentId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->authorizeBusiness($request, $businessId, $access);
        $data = $request->validate([
            'bank_reference' => ['required', 'string', 'min:1', 'max:100'],
            'bank_date' => ['required', 'date_format:Y-m-d'],
            'bank_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'bank_currency' => ['required', 'string', 'size:3'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $result = DB::transaction(function () use ($workspaceId, $businessId, $userId, $paymentId, $data, $audit): array {
            DB::table('businesses')->where('workspace_id', $workspaceId)->where('id', $businessId)->lockForUpdate()->first();
            $payment = DB::table('business_payments')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $paymentId)->lockForUpdate()->first();
            abort_if(!$payment, 404);
            abort_unless($payment->status === 'POSTED', 409, 'Only posted payments can be reconciled.');
            $bankAmount = BigDecimal::of((string) $data['bank_amount'])->toScale(2, RoundingMode::UNNECESSARY);
            abort_unless($bankAmount->isEqualTo(BigDecimal::of((string) $payment->amount)), 422,
                'Bank amount must exactly match the payment amount.');
            abort_unless(strtoupper($data['bank_currency']) === $payment->currency, 422,
                'Bank currency must match the payment currency.');
            if ($payment->reconciliation_status === 'RECONCILED') {
                $same = $payment->bank_reference === trim($data['bank_reference'])
                    && $payment->bank_date === $data['bank_date']
                    && BigDecimal::of((string) $payment->bank_amount)->isEqualTo($bankAmount);
                abort_unless($same, 409, 'Payment is already reconciled against a different bank entry.');
                return ['id' => $paymentId, 'reconciliation_status' => 'RECONCILED', 'idempotent_replay' => true];
            }
            $duplicate = DB::table('business_payments')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('bank_reference', trim($data['bank_reference']))
                ->where('id', '!=', $paymentId)->where('reconciliation_status', 'RECONCILED')->exists();
            abort_unless(!$duplicate, 422, 'This bank reference is already matched to another payment.');
            DB::table('business_payments')->where('workspace_id', $workspaceId)->where('id', $paymentId)->update([
                'reconciliation_status' => 'RECONCILED', 'bank_reference' => trim($data['bank_reference']),
                'bank_date' => $data['bank_date'], 'bank_amount' => $bankAmount->__toString(),
                'reconciled_by_user_id' => $userId, 'reconciled_at' => now(),
                'reconciliation_note' => $data['note'] ?? null,
            ]);
            $audit->record('BUSINESS_PAYMENT_RECONCILED', $workspaceId, $userId, [
                'business_id' => $businessId, 'payment_id' => $paymentId,
                'bank_reference' => trim($data['bank_reference']), 'bank_date' => $data['bank_date'],
                'bank_amount' => $bankAmount->__toString(),
            ]);
            return ['id' => $paymentId, 'reconciliation_status' => 'RECONCILED', 'idempotent_replay' => false];
        });
        return response()->json(['data' => $result]);
    }

    public function unreconcile(Request $request, string $businessId, string $paymentId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->authorizeBusiness($request, $businessId, $access);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $result = DB::transaction(function () use ($workspaceId, $businessId, $userId, $paymentId, $data, $audit): array {
            $payment = DB::table('business_payments')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $paymentId)->lockForUpdate()->first();
            abort_if(!$payment, 404);
            if ($payment->reconciliation_status === 'UNRECONCILED') {
                return ['id' => $paymentId, 'reconciliation_status' => 'UNRECONCILED', 'already_unreconciled' => true];
            }
            DB::table('business_payments')->where('workspace_id', $workspaceId)->where('id', $paymentId)->update([
                'reconciliation_status' => 'UNRECONCILED', 'bank_reference' => null, 'bank_date' => null,
                'bank_amount' => null, 'reconciled_by_user_id' => null, 'reconciled_at' => null,
                'reconciliation_note' => null,
            ]);
            $audit->record('BUSINESS_PAYMENT_UNRECONCILED', $workspaceId, $userId, [
                'business_id' => $businessId, 'payment_id' => $paymentId, 'reason' => $data['reason'],
            ]);
            return ['id' => $paymentId, 'reconciliation_status' => 'UNRECONCILED', 'already_unreconciled' => false];
        });
        return response()->json(['data' => $result]);
    }

    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId] = $this->authorizeBusiness($request, $businessId, $access);
        $query = DB::table('business_payments')->where('workspace_id', $workspaceId)->where('business_id', $businessId);
        if ($request->filled('payment_type')) $query->where('payment_type', $request->string('payment_type')->toString());
        return response()->json(['data' => $query->orderByDesc('payment_date')->orderByDesc('created_at')->paginate(100)]);
    }

    public function balances(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId] = $this->authorizeBusiness($request, $businessId, $access);
        $invoices = DB::table('business_transactions')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->whereIn('transaction_type', ['SALE', 'PURCHASE'])
            ->where('status', 'RECORDED')->orderBy('transaction_date')->get();
        $rows = [];
        foreach ($invoices as $invoice) {
            $paid = BigDecimal::of((string) DB::table('business_payment_allocations')
                ->where('workspace_id', $workspaceId)->where('invoice_transaction_id', $invoice->id)
                ->where('allocation_type', 'PAYMENT')->where('status', 'POSTED')->sum('amount'));
            $credits = BigDecimal::of((string) DB::table('business_payment_allocations')
                ->where('workspace_id', $workspaceId)->where('invoice_transaction_id', $invoice->id)
                ->where('allocation_type', 'CREDIT_NOTE')->where('status', 'POSTED')->sum('amount'));
            $outstanding = BigDecimal::of((string) $invoice->grand_total)->minus($paid)->minus($credits);
            $rows[] = [
                'invoice_transaction_id' => $invoice->id, 'invoice_number' => $invoice->invoice_number,
                'transaction_type' => $invoice->transaction_type, 'counterparty_name' => $invoice->counterparty_name,
                'currency' => $invoice->currency, 'grand_total' => $invoice->grand_total,
                'paid_amount' => $paid->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'credit_adjustment' => $credits->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'outstanding_amount' => $outstanding->toScale(2, RoundingMode::HALF_UP)->__toString(),
            ];
        }
        return response()->json(['data' => $rows]);
    }

    public function reverse(Request $request, string $businessId, string $paymentId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->authorizeBusiness($request, $businessId, $access);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $result = DB::transaction(function () use ($workspaceId, $businessId, $userId, $paymentId, $data, $audit): array {
            $payment = DB::table('business_payments')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $paymentId)->lockForUpdate()->first();
            abort_if(!$payment, 404);
            if ($payment->status === 'REVERSED') return ['id' => $paymentId, 'status' => 'REVERSED', 'already_reversed' => true];
            abort_unless($payment->status === 'POSTED', 409);
            abort_unless($payment->reconciliation_status !== 'RECONCILED', 409, 'Unreconcile the bank entry before reversing this payment.');
            DB::table('business_payment_allocations')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('payment_id', $paymentId)->where('status', 'POSTED')
                ->update(['status' => 'REVERSED', 'reversed_by_user_id' => $userId, 'reversed_at' => now()]);
            app(F4CashFlowRepository::class)->reverseBusinessPaymentMovement(
                $workspaceId, $businessId, $paymentId, $userId, $data['reason']
            );
            DB::table('business_payments')->where('workspace_id', $workspaceId)->where('id', $paymentId)->update([
                'status' => 'REVERSED', 'reversed_by_user_id' => $userId, 'reversed_at' => now(),
                'reversal_reason' => $data['reason'], 'allocated_amount' => '0.00', 'unallocated_amount' => '0.00',
            ]);
            $audit->record('BUSINESS_PAYMENT_REVERSED', $workspaceId, $userId, [
                'business_id' => $businessId, 'payment_id' => $paymentId, 'reason' => $data['reason'],
            ]);
            return ['id' => $paymentId, 'status' => 'REVERSED', 'already_reversed' => false];
        });
        return response()->json(['data' => $result]);
    }

    private function allocateInvoice(string $workspaceId, string $businessId, string $userId, string $paymentId,
        string $paymentType, string $invoiceId, string $amount, string $currency, string $allocationIdempotencyKey,
        ?string $requestIdempotencyKey): BigDecimal
    {
        $invoice = DB::table('business_transactions')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $invoiceId)->lockForUpdate()->first();
        abort_if(!$invoice, 404, 'Invoice not found in this business.');
        $expectedType = $paymentType === 'CUSTOMER_RECEIPT' ? 'SALE' : 'PURCHASE';
        abort_unless($invoice->transaction_type === $expectedType, 422, 'Payment type does not match invoice type.');
        abort_unless(strtoupper($currency) === $invoice->currency, 422, 'Payment currency must match invoice currency.');
        abort_unless($invoice->status === 'RECORDED', 409, 'Only recorded invoices can receive allocations.');
        $value = BigDecimal::of($amount)->toScale(2, RoundingMode::UNNECESSARY);
        $outstanding = $this->invoiceOutstanding($workspaceId, $invoice);
        if ($value->isGreaterThan($outstanding)) {
            throw ValidationException::withMessages(['allocations' => 'Allocation exceeds the invoice outstanding balance.']);
        }
        $this->insertAllocation($workspaceId, $businessId, $userId, (string) Str::uuid(), $paymentId,
            null, $invoiceId, 'PAYMENT', $value, $allocationIdempotencyKey, $requestIdempotencyKey);
        return $value;
    }

    private function allocateRefund(string $workspaceId, string $businessId, string $userId, string $paymentId,
        string $returnId, BigDecimal $amount, string $currency, string $idempotencyKey, AuditLogger $audit): BigDecimal
    {
        $credit = DB::table('sales_returns')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $returnId)->lockForUpdate()->first();
        abort_if(!$credit, 404, 'Credit note not found in this business.');
        abort_unless($credit->status === 'POSTED', 409, 'Only posted credit notes can be refunded.');
        $invoiceCurrency = DB::table('business_transactions')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $credit->sales_transaction_id)->value('currency');
        abort_unless(strtoupper($currency) === $invoiceCurrency, 422, 'Refund currency must match the credit note currency.');
        $available = $this->creditNoteAvailable($workspaceId, $returnId);
        if ($amount->isGreaterThan($available)) {
            throw ValidationException::withMessages(['amount' => 'Refund exceeds the unused credit note balance.']);
        }
        $this->insertAllocation($workspaceId, $businessId, $userId, (string) Str::uuid(), $paymentId,
            $returnId, $credit->sales_transaction_id, 'REFUND', $amount, (string) Str::uuid(), $idempotencyKey);
        $audit->record('CUSTOMER_CREDIT_NOTE_REFUNDED', $workspaceId, $userId, [
            'business_id' => $businessId, 'payment_id' => $paymentId,
            'sales_return_id' => $returnId, 'amount' => $amount->__toString(),
        ]);
        return $amount;
    }

    private function insertAllocation(string $workspaceId, string $businessId, string $userId, string $id,
        ?string $paymentId, ?string $returnId, string $invoiceId, string $type, BigDecimal $amount,
        string $allocationIdempotencyKey, ?string $requestIdempotencyKey): void
    {
        DB::table('business_payment_allocations')->insert([
            'id' => $id, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
            'payment_id' => $paymentId, 'sales_return_id' => $returnId, 'invoice_transaction_id' => $invoiceId,
            'allocation_type' => $type, 'amount' => $amount->toScale(2, RoundingMode::HALF_UP)->__toString(),
            'status' => 'POSTED', 'idempotency_key' => $allocationIdempotencyKey,
            'request_idempotency_key' => $requestIdempotencyKey,
            'created_by_user_id' => $userId, 'created_at' => now(),
        ]);
    }

    private function invoiceOutstanding(string $workspaceId, object $invoice): BigDecimal
    {
        $paid = BigDecimal::of((string) DB::table('business_payment_allocations')
            ->where('workspace_id', $workspaceId)->where('invoice_transaction_id', $invoice->id)
            ->where('allocation_type', 'PAYMENT')->where('status', 'POSTED')->sum('amount'));
        $credits = BigDecimal::of((string) DB::table('business_payment_allocations')
            ->where('workspace_id', $workspaceId)->where('invoice_transaction_id', $invoice->id)
            ->where('allocation_type', 'CREDIT_NOTE')->where('status', 'POSTED')->sum('amount'));
        return BigDecimal::of((string) $invoice->grand_total)->minus($paid)->minus($credits);
    }

    private function creditNoteAvailable(string $workspaceId, string $returnId): BigDecimal
    {
        $credit = DB::table('sales_returns')->where('workspace_id', $workspaceId)->where('id', $returnId)->first();
        abort_if(!$credit, 404);
        $used = BigDecimal::of((string) DB::table('business_payment_allocations')
            ->where('workspace_id', $workspaceId)->where('sales_return_id', $returnId)
            ->whereIn('allocation_type', ['CREDIT_NOTE', 'REFUND'])->where('status', 'POSTED')->sum('amount'));
        return BigDecimal::of((string) $credit->credit_total)->minus($used);
    }

    private function authorizeBusiness(Request $request, string $businessId, WorkspaceBusinessAccess $access): array
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $userId = (string) $request->user()->id;
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($membership !== null && $access->allows(
            $workspaceId, $userId, (string) $membership->role_key, $businessId
        ), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);
        return [$workspaceId, $userId];
    }
}
