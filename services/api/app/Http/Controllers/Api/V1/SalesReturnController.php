<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SalesReturnController extends Controller
{
    public function store(Request $request, string $businessId, string $transactionId, WorkspaceBusinessAccess $businessAccess, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $userId = (string) $request->user()->id;
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($businessAccess->allows($workspaceId, $userId, (string) $membership->role_key, $businessId), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);

        $data = $request->validate([
            'idempotency_key' => ['required', 'uuid'],
            'return_date' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:100'],
            'reason' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.fulfilment_line_id' => ['required', 'uuid', 'distinct'],
            'lines.*.quantity_returned' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);

        $returnId = (string) Str::uuid();
        DB::transaction(function () use ($workspaceId, $businessId, $transactionId, $userId, $data, $returnId, $audit): void {
            $sale = DB::table('business_transactions')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $transactionId)->lockForUpdate()->first();
            abort_if($sale === null, 404);
            abort_unless($sale->transaction_type === 'SALE', 422, 'Credit notes can only be created against a sales invoice.');

            $existing = DB::table('sales_returns')->where('workspace_id', $workspaceId)
                ->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing !== null) {
                if ($existing->business_id !== $businessId || $existing->sales_transaction_id !== $transactionId) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This idempotency key belongs to another sales return.']);
                }
                return;
            }

            $lineIds = collect($data['lines'])->pluck('fulfilment_line_id');
            $fulfilmentLines = DB::table('sales_fulfilment_lines')
                ->join('sales_fulfilments', function ($join): void {
                    $join->on('sales_fulfilments.id', '=', 'sales_fulfilment_lines.fulfilment_id')
                        ->on('sales_fulfilments.workspace_id', '=', 'sales_fulfilment_lines.workspace_id');
                })
                ->where('sales_fulfilment_lines.workspace_id', $workspaceId)
                ->where('sales_fulfilments.business_id', $businessId)
                ->where('sales_fulfilments.sales_transaction_id', $transactionId)
                ->where('sales_fulfilments.status', 'POSTED')
                ->whereIn('sales_fulfilment_lines.id', $lineIds)
                ->orderBy('sales_fulfilment_lines.id')->lockForUpdate()
                ->get([
                    'sales_fulfilment_lines.*',
                    'sales_fulfilments.id as parent_fulfilment_id',
                    'sales_fulfilments.status as fulfilment_status',
                ])->keyBy('id');
            if ($fulfilmentLines->count() !== count($data['lines'])) {
                throw ValidationException::withMessages(['lines' => 'Each return line must reference a posted fulfilment belonging to this sales invoice.']);
            }

            $sourceIds = $fulfilmentLines->pluck('source_transaction_line_id')->unique();
            $sourceLines = DB::table('business_transaction_lines')->where('workspace_id', $workspaceId)
                ->where('transaction_id', $transactionId)->whereIn('id', $sourceIds)->get()->keyBy('id');
            $productIds = $fulfilmentLines->pluck('product_id')->unique()->sort()->values();
            DB::table('products')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                ->whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get(['id']);

            $prepared = [];
            $creditSubtotal = BigDecimal::zero();
            $creditTax = BigDecimal::zero();
            foreach ($data['lines'] as $index => $input) {
                $fulfilledLine = $fulfilmentLines->get($input['fulfilment_line_id']);
                $source = $sourceLines->get($fulfilledLine->source_transaction_line_id);
                abort_if($source === null, 409, 'The original invoice line is missing.');
                $quantity = BigDecimal::of((string) $input['quantity_returned']);
                $fulfilledQuantity = BigDecimal::of((string) $fulfilledLine->quantity_fulfilled);
                $postedReturnLines = DB::table('sales_return_lines')
                    ->join('sales_returns', function ($join): void {
                        $join->on('sales_returns.id', '=', 'sales_return_lines.sales_return_id')
                            ->on('sales_returns.workspace_id', '=', 'sales_return_lines.workspace_id');
                    })
                    ->where('sales_return_lines.workspace_id', $workspaceId)
                    ->where('sales_return_lines.source_fulfilment_line_id', $fulfilledLine->id)
                    ->where('sales_returns.status', 'POSTED');
                $alreadyReturned = BigDecimal::of((string) (clone $postedReturnLines)->sum('sales_return_lines.quantity_returned'));
                $alreadyReturnedCogs = BigDecimal::of((string) (clone $postedReturnLines)->sum('sales_return_lines.cogs_reversed'));
                $remainingReturnQty = $fulfilledQuantity->minus($alreadyReturned);
                if ($quantity->isGreaterThan($remainingReturnQty)) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.quantity_returned" => 'Returned quantity exceeds the quantity actually fulfilled and not already returned.',
                    ]);
                }

                $basePerSalesUnit = BigDecimal::of((string) $fulfilledLine->quantity_base)
                    ->dividedBy($fulfilledQuantity, 8, RoundingMode::HALF_UP);
                $baseQuantity = $quantity->multipliedBy($basePerSalesUnit)->toScale(4, RoundingMode::HALF_UP);

                $invoiceQuantity = BigDecimal::of((string) $source->quantity);
                if ($invoiceQuantity->isLessThanOrEqualTo(BigDecimal::zero())) {
                    throw ValidationException::withMessages(['lines' => 'The source invoice line has an invalid quantity.']);
                }
                $lineValue = BigDecimal::of((string) $source->line_total);
                $lineTax = BigDecimal::of((string) $source->tax_amount);
                $discountShare = BigDecimal::zero();
                if (BigDecimal::of((string) $sale->subtotal)->isGreaterThan(BigDecimal::zero())) {
                    $discountShare = BigDecimal::of((string) $sale->discount_total)
                        ->multipliedBy($lineValue)
                        ->dividedBy((string) $sale->subtotal, 8, RoundingMode::HALF_UP);
                }
                $netLineValue = $lineValue->minus($discountShare);
                $creditNet = $netLineValue->multipliedBy($quantity)
                    ->dividedBy($invoiceQuantity, 2, RoundingMode::HALF_UP);
                $creditTaxLine = $lineTax->multipliedBy($quantity)
                    ->dividedBy($invoiceQuantity, 2, RoundingMode::HALF_UP);
                $creditSubtotal = $creditSubtotal->plus($creditNet);
                $creditTax = $creditTax->plus($creditTaxLine);
                $cogsToReverse = ($fulfilledLine->cost_status ?? 'UNAVAILABLE') === 'VERIFIED'
                    ? ($quantity->isEqualTo($remainingReturnQty)
                        ? BigDecimal::of((string) $fulfilledLine->cogs_total)->minus($alreadyReturnedCogs)
                        : BigDecimal::of((string) $fulfilledLine->cogs_total)
                            ->multipliedBy($baseQuantity)
                            ->dividedBy(BigDecimal::of((string) $fulfilledLine->quantity_base), 2, RoundingMode::HALF_UP))
                    : null;
                $prepared[] = [
                    'cogs_to_reverse' => $cogsToReverse,
                    'source' => $source,
                    'fulfilled' => $fulfilledLine,
                    'product_id' => $fulfilledLine->product_id,
                    'quantity' => $quantity->toScale(4, RoundingMode::HALF_UP),
                    'base_quantity' => $baseQuantity,
                    'credit_subtotal' => $creditNet,
                    'credit_tax' => $creditTaxLine,
                    'credit_total' => $creditNet->plus($creditTaxLine),
                ];
            }

            $creditTotal = $creditSubtotal->plus($creditTax);
            DB::table('sales_returns')->insert([
                'id' => $returnId, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                'sales_transaction_id' => $transactionId, 'idempotency_key' => $data['idempotency_key'],
                'return_date' => $data['return_date'], 'reference' => $data['reference'] ?? null,
                'reason' => $data['reason'] ?? null, 'status' => 'POSTED',
                'credit_subtotal' => $creditSubtotal->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'credit_tax_total' => $creditTax->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'credit_total' => $creditTotal->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'created_by_user_id' => $userId, 'created_at' => now(),
            ]);

            foreach ($prepared as $line) {
                $lineId = (string) Str::uuid();
                $returnCost = $line['cogs_to_reverse'];
                DB::table('sales_return_lines')->insert([
                    'id' => $lineId, 'workspace_id' => $workspaceId, 'sales_return_id' => $returnId,
                    'source_fulfilment_line_id' => $line['fulfilled']->id,
                    'source_transaction_line_id' => $line['source']->id, 'product_id' => $line['product_id'],
                    'quantity_returned' => $line['quantity']->__toString(),
                    'quantity_base' => $line['base_quantity']->__toString(),
                    'credit_subtotal' => $line['credit_subtotal']->toScale(2, RoundingMode::HALF_UP)->__toString(),
                    'credit_tax_amount' => $line['credit_tax']->toScale(2, RoundingMode::HALF_UP)->__toString(),
                    'credit_total' => $line['credit_total']->toScale(2, RoundingMode::HALF_UP)->__toString(),
                    'cogs_reversed' => $returnCost?->__toString(),
                    'cost_status' => $returnCost === null ? 'UNAVAILABLE' : 'VERIFIED',
                    'created_at' => now(),
                ]);
                DB::table('inventory_movements')->insert([
                    'id' => (string) Str::uuid(), 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                    'product_id' => $line['product_id'], 'goods_receipt_line_id' => null,
                    'sales_fulfilment_line_id' => null, 'sales_return_line_id' => $lineId,
                    'reversal_of_movement_id' => null, 'movement_type' => 'SALES_RETURN',
                    'quantity_delta' => $line['base_quantity']->__toString(),
                    'unit_cost_base' => $line['fulfilled']->unit_cost_base ?? null,
                    'extended_cost' => $returnCost?->__toString(),
                    'cost_status' => $returnCost === null ? 'UNAVAILABLE' : 'VERIFIED',
                    'movement_date' => $data['return_date'], 'created_by_user_id' => $userId, 'created_at' => now(),
                ]);
            }

            $audit->record('SALES_RETURN_POSTED', $workspaceId, $userId, [
                'business_id' => $businessId, 'sales_transaction_id' => $transactionId,
                'sales_return_id' => $returnId, 'credit_total' => $creditTotal->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'line_count' => count($prepared),
            ]);
        });

        $record = DB::table('sales_returns')->where('workspace_id', $workspaceId)
            ->where('idempotency_key', $data['idempotency_key'])->first();
        return response()->json(['data' => [
            'id' => $record->id, 'status' => $record->status,
            'sales_transaction_id' => $record->sales_transaction_id,
            'return_date' => $record->return_date, 'currency' => DB::table('business_transactions')
                ->where('workspace_id', $workspaceId)->where('id', $transactionId)->value('currency'),
            'credit_subtotal' => $record->credit_subtotal, 'credit_tax_total' => $record->credit_tax_total,
            'credit_total' => $record->credit_total, 'idempotent_replay' => $record->id !== $returnId,
        ]], $record->id === $returnId ? 201 : 200);
    }

    public function reverse(Request $request, string $businessId, string $returnId, WorkspaceBusinessAccess $businessAccess, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $userId = (string) $request->user()->id;
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($businessAccess->allows($workspaceId, $userId, (string) $membership->role_key, $businessId), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        $result = DB::transaction(function () use ($workspaceId, $businessId, $returnId, $userId, $data, $audit): array {
            $record = DB::table('sales_returns')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $returnId)->lockForUpdate()->first();
            abort_if($record === null, 404);
            if ($record->status === 'REVERSED') {
                return ['id' => $returnId, 'status' => 'REVERSED', 'already_reversed' => true];
            }
            abort_unless($record->status === 'POSTED', 409, 'Only a posted sales return can be reversed.');
            $activeCreditApplications = DB::table('business_payment_allocations')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('sales_return_id', $returnId)->where('status', 'POSTED')->exists();
            abort_unless(!$activeCreditApplications, 409,
                'Reverse active credit-note applications and refunds before reversing this sales return.');

            $lines = DB::table('sales_return_lines')->where('workspace_id', $workspaceId)
                ->where('sales_return_id', $returnId)->get();
            $productIds = $lines->pluck('product_id')->unique()->sort()->values();
            DB::table('products')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                ->whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get(['id']);
            foreach ($lines as $line) {
                $movement = DB::table('inventory_movements')->where('workspace_id', $workspaceId)
                    ->where('sales_return_line_id', $line->id)->first();
                abort_if($movement === null, 409, 'The original return stock movement is missing.');
                $onHand = BigDecimal::of((string) DB::table('inventory_movements')
                    ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                    ->where('product_id', $line->product_id)->sum('quantity_delta'));
                $quantity = BigDecimal::of((string) $movement->quantity_delta);
                if ($onHand->isLessThan($quantity)) {
                    throw ValidationException::withMessages(['return' => 'This return cannot be reversed because some returned stock has already been consumed or adjusted.']);
                }
                DB::table('inventory_movements')->insert([
                    'id' => (string) Str::uuid(), 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                    'product_id' => $line->product_id, 'goods_receipt_line_id' => null,
                    'sales_fulfilment_line_id' => null, 'sales_return_line_id' => null,
                    'reversal_of_movement_id' => $movement->id, 'movement_type' => 'SALES_RETURN_REVERSAL',
                    'quantity_delta' => $quantity->negated()->toScale(4, RoundingMode::HALF_UP)->__toString(),
                    'unit_cost_base' => $movement->unit_cost_base,
                    'extended_cost' => $movement->extended_cost === null ? null : BigDecimal::of((string) $movement->extended_cost)->negated()->toScale(2, RoundingMode::HALF_UP)->__toString(),
                    'cost_status' => $movement->cost_status ?? 'UNAVAILABLE',
                    'movement_date' => now()->toDateString(), 'created_by_user_id' => $userId, 'created_at' => now(),
                ]);
            }
            DB::table('sales_returns')->where('workspace_id', $workspaceId)->where('id', $returnId)->update([
                'status' => 'REVERSED', 'reversed_by_user_id' => $userId,
                'reversed_at' => now(), 'reversal_reason' => $data['reason'],
            ]);
            $audit->record('SALES_RETURN_REVERSED', $workspaceId, $userId, [
                'business_id' => $businessId, 'sales_return_id' => $returnId, 'reason' => $data['reason'],
            ]);
            return ['id' => $returnId, 'status' => 'REVERSED', 'already_reversed' => false];
        });
        return response()->json(['data' => $result]);
    }

    public function index(Request $request, string $businessId, string $transactionId, WorkspaceBusinessAccess $businessAccess)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($businessAccess->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId), 404);
        abort_unless(DB::table('business_transactions')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $transactionId)->where('transaction_type', 'SALE')->exists(), 404);
        $returns = DB::table('sales_returns')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('sales_transaction_id', $transactionId)
            ->orderByDesc('return_date')->orderByDesc('created_at')->get();
        return response()->json(['data' => $returns]);
    }
}
