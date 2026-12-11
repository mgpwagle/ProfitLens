<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use App\\Services\\AuditLogger;
use App\\Services\\WorkspaceBusinessAccess;
use Brick\\Math\\BigDecimal;
use Brick\\Math\\RoundingMode;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;
use Illuminate\\Validation\\ValidationException;

class BusinessPaymentController extends Controller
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
            'reference' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['required', 'uuid'],
            'allocations' => ['sometimes', 'array', 'max:100'],
            'allocations.*.invoice_transaction_id' => ['required', 'uuid'],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ]);
        $paymentId = (string) Str::uuid();
        DB::transaction(function () use ($workspaceId, $businessId, $userId, $data, $paymentId, $audit): void {
            $existing = DB::table('business_payments')->where('workspace_id', $workspaceId)
                ->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                if ($existing->business_id !== $businessId || $existing->payment_type !== $data['payment_type']) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This key is already used by another payment.']);
                }
                return;
            }
            $amount = BigDecimal::of((string) $data['amount'])->toScale(2, RoundingMode::UNNECESSARY);
            $allocated = BigDecimal::zero();
            $fingerprint = hash('sha256', mb_strtolower(trim($data['counterparty_name'])));
            DB::table('business_payments')->insert([
                'id' => $paymentId, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                'payment_type' => $data['payment_type'], 'counterparty_name' => trim($data['counterparty_name']),
                'counterparty_fingerprint' => $fingerprint, 'amount' => $amount->__toString(),
                'allocated_amount' => '0.00', 'unallocated_amount' => $amount->__toString(),
                'currency' => strtoupper($data['currency']), 'payment_method' => $data['payment_method'] ?? null,
                'reference' => $data['reference'] ?? null, 'payment_date' => $data['payment_date'],
                'status' => 'POSTED', 'idempotency_key' => $data['idempotency_key'],
                'created_by_user_id' => $userId, 'created_at' => now(),
            ]);
            foreach ($data['allocations'] ?? [] as $index => $allocation) {
                $allocated = $allocated->plus($this->allocateInvoice(
                    $workspaceId, $businessId, $userId, $paymentId, $data['payment_type'],
                    $allocation['invoice_transaction_id'], (string) $allocation['amount'],
                    $data['idempotency_key'].':'.$index, $audit
                ));
            }
            if ($allocated->isGreaterThan($amount)) {
                throw ValidationException::withMessages(['allocations' => 'Allocations exceed the payment amount.']);
            }
            DB::table('business_payments')->where('workspace_id', $workspaceId)->where('id', $paymentId)->update([
                'allocated_amount' => $allocated->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'unallocated_amount' => $amount->minus($allocated)->toScale(2, RoundingMode::HALF_UP)->__toString(),
            ]);
            $audit->record('BUSINESS_PAYMENT_POSTED', $workspaceId, $userId, [
                'business_id' => $businessId, 'payment_id' => $paymentId,
                'payment_type' => $data['payment_type'], 'amount' => $amount->__toString(),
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
            $existing = DB::table('business_payment_allocations')->where('workspace_id', $workspaceId)
                ->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return ['payment_id' => $paymentId, 'idempotent_replay' => true];
            }
            $total = BigDecimal::zero();
            foreach ($data['allocations'] as $index => $allocation) {
                $total = $total->plus($this->allocateInvoice(
                    $workspaceId, $businessId, $userId, $paymentId, $payment->payment_type,
                    $allocation['invoice_transaction_id'], (string) $allocation['amount'],
                    $data['idempotency_key'].':'.$index, $audit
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
            return ['payment_id' => $paymentId, 'allocated_amount' => $newAllocated->__toString(),
                'unallocated_amount' => $unallocated->__toString(), 'idempotent_replay' => false];
        });
        return response()->json(['data' => $result]);
    }

    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId] = $this->authorizeBusiness($request, $businessId, $access);
        $query = DB::table('business_payments')->where('workspace_id', $workspaceId)->where('business_id', $businessId);
        if ($request->filled('payment_type')) $query->where('payment_type', $request->string('payment_type'));
        return response()->json(['data' => $query->orderByDesc('payment_date')->orderByDesc('created_at')->paginate(100)]);
    }

    public function balances(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId] = $this->authorizeBusiness($request, $businessId, $access);
        $invoices = DB::table('business_transactions')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->whereIn('transaction_type', ['SALE', 'PURCHASE'])
            ->where('status', 'RECORDED')->get();
        $rows = [];
        foreach ($invoices as $invoice) {
            $paid = DB::table('business_payment_allocations')->where('workspace_id', $workspaceId)
                ->where('invoice_transaction_id', $invoice->id)->where('status', 'POSTED')->sum('amount');
            $credits = DB::table('business_payment_allocations')->where('workspace_id', $workspaceId)
                ->where('invoice_transaction_id', $invoice->id)->where('allocation_type', 'CREDIT_NOTE')
                ->where('status', 'POSTED')->sum('amount');
            $outstanding = max(0, (float) $invoice->grand_total - (float) $paid - (float) $credits);
            $rows[] = ['invoice_transaction_id' => $invoice->id, 'invoice_number' => $invoice->invoice_number,
                'transaction_type' => $invoice->transaction_type, 'counterparty_name' => $invoice->counterparty_name,
                'currency' => $invoice->currency, 'grand_total' => $invoice->grand_total,
                'paid_amount' => number_format((float) $paid, 2, '.', ''),
                'credit_adjustment' => number_format((float) $credits, 2, '.', ''),
                'outstanding_amount' => number_format($outstanding, 2, '.', '')];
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
            DB::table('business_payment_allocations')->where('workspace_id', $workspaceId)
                ->where('payment_id', $paymentId)->where('status', 'POSTED')->update([
                    'status' => 'REVERSED', 'reversed_by_user_id' => $userId, 'reversed_at' => now(),
                ]);
            DB::table('business_payments')->where('workspace_id', $workspaceId)->where('id', $paymentId)->update([
                'status' => 'REVERSED', 'reversed_by_user_id' => $userId, 'reversed_at' => now(),
                'reversal_reason' => $data['reason'], 'allocated_amount' => '0.00',
                'unallocated_amount' => '0.00',
            ]);
            $audit->record('BUSINESS_PAYMENT_REVERSED', $workspaceId, $userId, [
                'business_id' => $businessId, 'payment_id' => $paymentId, 'reason' => $data['reason'],
            ]);
            return ['id' => $paymentId, 'status' => 'REVERSED', 'already_reversed' => false];
        });
        return response()->json(['data' => $result]);
    }

    private function allocateInvoice(string $workspaceId, string $businessId, string $userId, string $paymentId,
        string $paymentType, string $invoiceId, string $amount, string $idempotencyKey, AuditLogger $audit): BigDecimal
    {
        $invoice = DB::table('business_transactions')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $invoiceId)->lockForUpdate()->first();
        abort_if(!$invoice, 404, 'Invoice not found in this business.');
        $expectedType = in_array($paymentType, ['CUSTOMER_RECEIPT', 'CUSTOMER_REFUND'], true) ? 'SALE' : 'PURCHASE';
        abort_unless($invoice->transaction_type === $expectedType, 422, 'Payment type does not match invoice type.');
        $value = BigDecimal::of($amount)->toScale(2, RoundingMode::UNNECESSARY);
        $allocated = BigDecimal::of((string) DB::table('business_payment_allocations')
            ->where('workspace_id', $workspaceId)->where('invoice_transaction_id', $invoiceId)
            ->where('allocation_type', 'PAYMENT')->where('status', 'POSTED')->sum('amount'));
        $credits = BigDecimal::of((string) DB::table('business_payment_allocations')
            ->where('workspace_id', $workspaceId)->where('invoice_transaction_id', $invoiceId)
            ->where('allocation_type', 'CREDIT_NOTE')->where('status', 'POSTED')->sum('amount'));
        $outstanding = BigDecimal::of((string) $invoice->grand_total)->minus($allocated)->minus($credits);
        if ($value->isGreaterThan($outstanding)) {
            throw ValidationException::withMessages(['allocations' => 'Allocation exceeds the invoice outstanding balance.']);
        }
        DB::table('business_payment_allocations')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspaceId, 'business_id' => $businessId,
            'payment_id' => $paymentId, 'sales_return_id' => null, 'invoice_transaction_id' => $invoiceId,
            'allocation_type' => 'PAYMENT', 'amount' => $value->__toString(), 'status' => 'POSTED',
            'idempotency_key' => $idempotencyKey, 'created_by_user_id' => $userId, 'created_at' => now(),
        ]);
        return $value;
    }

    private function authorizeBusiness(Request $request, string $businessId, WorkspaceBusinessAccess $access): array
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $userId = (string) $request->user()->id;
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($access->allows($workspaceId, $userId, (string) $membership->role_key, $businessId), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);
        return [$workspaceId, $userId];
    }
}
