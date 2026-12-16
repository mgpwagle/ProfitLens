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

class SalesFulfilmentController extends Controller
{
    public function store(
        Request $request,
        string $businessId,
        string $transactionId,
        WorkspaceBusinessAccess $businessAccess,
        AuditLogger $audit
    ) {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $userId = (string) $request->user()->id;
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($businessAccess->allows(
            $workspaceId,
            $userId,
            (string) $membership->role_key,
            $businessId
        ), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);

        $data = $request->validate([
            'idempotency_key' => ['required', 'uuid'],
            'fulfilled_date' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:100'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.transaction_line_id' => ['required', 'uuid', 'distinct'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.quantity_fulfilled' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);

        $fulfilmentId = (string) Str::uuid();
        DB::transaction(function () use (
            $workspaceId, $businessId, $transactionId, $userId, $data, $fulfilmentId, $audit
        ): void {
            $sale = DB::table('business_transactions')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $transactionId)
                ->lockForUpdate()->first();
            abort_if($sale === null, 404);
            abort_unless($sale->transaction_type === 'SALE', 422, 'Stock can only be fulfilled against sales transactions.');

            $existing = DB::table('sales_fulfilments')->where('workspace_id', $workspaceId)
                ->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing !== null) {
                if ($existing->business_id !== $businessId || $existing->sales_transaction_id !== $transactionId) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'This idempotency key has already been used for another fulfilment.',
                    ]);
                }

                return;
            }

            $sourceLines = DB::table('business_transaction_lines')
                ->where('workspace_id', $workspaceId)->where('transaction_id', $transactionId)
                ->whereIn('id', collect($data['lines'])->pluck('transaction_line_id'))
                ->lockForUpdate()->get()->keyBy('id');
            if ($sourceLines->count() !== count($data['lines'])) {
                throw ValidationException::withMessages([
                    'lines' => 'Every source line must belong to the selected sales transaction.',
                ]);
            }

            $productIds = collect($data['lines'])->pluck('product_id')->unique()->sort()->values();
            DB::table('products')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->whereIn('id', $productIds)
                ->orderBy('id')->lockForUpdate()->get(['id']);

            $prepared = [];
            $requestedByProduct = [];
            foreach ($data['lines'] as $index => $line) {
                $sourceLine = $sourceLines->get($line['transaction_line_id']);
                // A fulfilment must consume the exact product sold on its source line.
                // Do not allow a caller to substitute another product from the same business.
                if ((string) $sourceLine->product_id !== (string) $line['product_id']) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.product_id" => 'The selected product must match the product on the source sales line.',
                    ]);
                }

                $product = DB::table('products')
                    ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                    ->where('id', $line['product_id'])->where('status', 'ACTIVE')
                    ->first(['id', 'base_unit_id']);
                if ($product === null) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.product_id" => 'The product is not active in this business.',
                    ]);
                }

                $sourceUnit = trim((string) $sourceLine->unit);
                if ($sourceUnit === '') {
                    throw ValidationException::withMessages([
                        "lines.{$index}.transaction_line_id" => 'A sales unit is required before fulfilling stock.',
                    ]);
                }
                $sourceUnitRecord = DB::table('units')->where('workspace_id', $workspaceId)
                    ->whereRaw('UPPER(unit_code) = ?', [strtoupper($sourceUnit)])->first(['id']);
                if ($sourceUnitRecord === null) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.transaction_line_id" => 'The sales unit is not configured in this workspace.',
                    ]);
                }

                $conversionId = null;
                $factor = BigDecimal::of('1');
                if ($sourceUnitRecord->id !== $product->base_unit_id) {
                    $conversion = DB::table('product_unit_conversions')
                        ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                        ->where('product_id', $product->id)->where('from_unit_id', $sourceUnitRecord->id)
                        ->where('to_unit_id', $product->base_unit_id)->where('status', 'CONFIRMED')
                        ->first();
                    if ($conversion === null) {
                        throw ValidationException::withMessages([
                            "lines.{$index}.product_id" => 'Confirm a sales-unit to base-unit conversion for this product before fulfilling it.',
                        ]);
                    }
                    $conversionId = $conversion->id;
                    $factor = BigDecimal::of((string) $conversion->conversion_factor);
                }

                $quantity = BigDecimal::of((string) $line['quantity_fulfilled']);
                $baseQuantity = $quantity->multipliedBy($factor)->toScale(4, RoundingMode::HALF_UP);
                $previouslyFulfilled = DB::table('sales_fulfilment_lines')
                    ->join('sales_fulfilments', function ($join): void {
                        $join->on('sales_fulfilments.id', '=', 'sales_fulfilment_lines.fulfilment_id')
                            ->on('sales_fulfilments.workspace_id', '=', 'sales_fulfilment_lines.workspace_id');
                    })
                    ->where('sales_fulfilment_lines.workspace_id', $workspaceId)
                    ->where('sales_fulfilment_lines.source_transaction_line_id', $sourceLine->id)
                    ->where('sales_fulfilments.status', 'POSTED')
                    ->sum('sales_fulfilment_lines.quantity_fulfilled');
                $remaining = BigDecimal::of((string) $sourceLine->quantity)
                    ->minus(BigDecimal::of((string) $previouslyFulfilled));
                if ($quantity->isGreaterThan($remaining)) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.quantity_fulfilled" => 'Fulfilled quantity exceeds the outstanding sales quantity.',
                    ]);
                }

                $prepared[] = [
                    'source_line' => $sourceLine,
                    'product_id' => $product->id,
                    'quantity' => $quantity->toScale(4, RoundingMode::HALF_UP),
                    'base_quantity' => $baseQuantity,
                    'conversion_id' => $conversionId,
                ];
                $key = $product->id;
                $requestedByProduct[$key] = isset($requestedByProduct[$key])
                    ? $requestedByProduct[$key]->plus($baseQuantity)
                    : $baseQuantity;
            }

            foreach ($requestedByProduct as $productId => $requested) {
                $onHand = BigDecimal::of((string) DB::table('inventory_movements')
                    ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                    ->where('product_id', $productId)->sum('quantity_delta'));
                if ($onHand->isLessThan($requested)) {
                    throw ValidationException::withMessages([
                        'lines' => 'Insufficient available stock for one or more products.',
                    ]);
                }
            }

            DB::table('sales_fulfilments')->insert([
                'id' => $fulfilmentId,
                'workspace_id' => $workspaceId,
                'business_id' => $businessId,
                'sales_transaction_id' => $transactionId,
                'idempotency_key' => $data['idempotency_key'],
                'fulfilled_date' => $data['fulfilled_date'],
                'reference' => $data['reference'] ?? null,
                'status' => 'POSTED',
                'fulfilled_by_user_id' => $userId,
                'created_at' => now(),
            ]);

            foreach ($prepared as $line) {
                $lineId = (string) Str::uuid();
                // Weighted-average cost is derived only when every positive stock layer
                // has a verified cost snapshot. Otherwise the sale remains explicitly uncosted.
                $stockMovements = DB::table('inventory_movements')
                    ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                    ->where('product_id', $line['product_id'])
                    ->whereDate('movement_date', '<=', $data['fulfilled_date'])
                    ->orderBy('movement_date')->orderBy('created_at')->orderBy('id')
                    ->get(['quantity_delta', 'extended_cost', 'cost_status']);
                $onHandForCost = BigDecimal::zero();
                $remainingCost = BigDecimal::zero();
                $costComplete = true;
                foreach ($stockMovements as $movement) {
                    $onHandForCost = $onHandForCost->plus(BigDecimal::of((string) $movement->quantity_delta));
                    if ($movement->extended_cost === null || $movement->cost_status !== 'VERIFIED') {
                        if (! BigDecimal::of((string) $movement->quantity_delta)->isZero()) {
                            $costComplete = false;
                        }
                    } else {
                        $remainingCost = $remainingCost->plus(BigDecimal::of((string) $movement->extended_cost));
                    }
                }
                $unitCostBase = null;
                $cogsTotal = null;
                if ($costComplete && $onHandForCost->isGreaterThan(BigDecimal::zero())) {
                    $unitCostBase = $remainingCost->dividedBy($onHandForCost, 6, RoundingMode::HALF_UP);
                    $cogsTotal = $unitCostBase->multipliedBy($line['base_quantity'])->toScale(2, RoundingMode::HALF_UP);
                }

                DB::table('sales_fulfilment_lines')->insert([
                    'id' => $lineId,
                    'workspace_id' => $workspaceId,
                    'fulfilment_id' => $fulfilmentId,
                    'source_transaction_line_id' => $line['source_line']->id,
                    'product_id' => $line['product_id'],
                    'quantity_fulfilled' => $line['quantity']->__toString(),
                    'quantity_base' => $line['base_quantity']->__toString(),
                    'unit_conversion_id' => $line['conversion_id'],
                    'unit_cost_base' => $unitCostBase?->toScale(6, RoundingMode::HALF_UP)->__toString(),
                    'cogs_total' => $cogsTotal?->__toString(),
                    'cost_status' => $cogsTotal === null ? 'UNAVAILABLE' : 'VERIFIED',
                    'created_at' => now(),
                ]);
                DB::table('inventory_movements')->insert([
                    'id' => (string) Str::uuid(),
                    'workspace_id' => $workspaceId,
                    'business_id' => $businessId,
                    'product_id' => $line['product_id'],
                    'goods_receipt_line_id' => null,
                    'sales_fulfilment_line_id' => $lineId,
                    'reversal_of_movement_id' => null,
                    'movement_type' => 'SALES_FULFILMENT',
                    'quantity_delta' => $line['base_quantity']->negated()->__toString(),
                    'unit_cost_base' => $unitCostBase?->toScale(6, RoundingMode::HALF_UP)->__toString(),
                    'extended_cost' => $cogsTotal === null ? null : $cogsTotal->negated()->__toString(),
                    'cost_status' => $cogsTotal === null ? 'UNAVAILABLE' : 'VERIFIED',
                    'movement_date' => $data['fulfilled_date'],
                    'created_by_user_id' => $userId,
                    'created_at' => now(),
                ]);
            }

            $audit->record('SALES_FULFILMENT_POSTED', $workspaceId, $userId, [
                'business_id' => $businessId,
                'sales_transaction_id' => $transactionId,
                'sales_fulfilment_id' => $fulfilmentId,
                'line_count' => count($prepared),
            ]);
        });

        $fulfilment = DB::table('sales_fulfilments')->where('workspace_id', $workspaceId)
            ->where('idempotency_key', $data['idempotency_key'])->first();

        return response()->json(['data' => [
            'id' => $fulfilment->id,
            'status' => $fulfilment->status,
            'sales_transaction_id' => $fulfilment->sales_transaction_id,
            'fulfilled_date' => $fulfilment->fulfilled_date,
            'idempotent_replay' => $fulfilment->id !== $fulfilmentId,
        ]], $fulfilment->id === $fulfilmentId ? 201 : 200);
    }
    public function reverse(
        Request $request,
        string $businessId,
        string $fulfilmentId,
        WorkspaceBusinessAccess $businessAccess,
        AuditLogger $audit
    ) {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $userId = (string) $request->user()->id;
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($businessAccess->allows(
            $workspaceId,
            $userId,
            (string) $membership->role_key,
            $businessId
        ), 404);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $result = DB::transaction(function () use (
            $workspaceId, $businessId, $fulfilmentId, $userId, $data, $audit
        ): array {
            $fulfilment = DB::table('sales_fulfilments')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $fulfilmentId)
                ->lockForUpdate()->first();
            abort_if($fulfilment === null, 404);
            if ($fulfilment->status === 'REVERSED') {
                return ['id' => $fulfilmentId, 'status' => 'REVERSED', 'already_reversed' => true];
            }
            abort_unless($fulfilment->status === 'POSTED', 409, 'Only a posted fulfilment can be reversed.');

            $lines = DB::table('sales_fulfilment_lines')->where('workspace_id', $workspaceId)
                ->where('fulfilment_id', $fulfilmentId)->get();
            $hasPostedReturns = DB::table('sales_return_lines')
                ->join('sales_returns', function ($join): void {
                    $join->on('sales_returns.id', '=', 'sales_return_lines.sales_return_id')
                        ->on('sales_returns.workspace_id', '=', 'sales_return_lines.workspace_id');
                })
                ->where('sales_return_lines.workspace_id', $workspaceId)
                ->whereIn('sales_return_lines.source_fulfilment_line_id', $lines->pluck('id'))
                ->where('sales_returns.status', 'POSTED')->exists();
            abort_if($hasPostedReturns, 409, 'Reverse or resolve posted sales returns before reversing this fulfilment.');
            $productIds = $lines->pluck('product_id')->unique()->sort()->values();
            DB::table('products')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->whereIn('id', $productIds)
                ->orderBy('id')->lockForUpdate()->get(['id']);

            foreach ($lines as $line) {
                $movement = DB::table('inventory_movements')->where('workspace_id', $workspaceId)
                    ->where('sales_fulfilment_line_id', $line->id)->first();
                abort_if($movement === null, 409, 'The original stock movement is missing.');
                $quantity = BigDecimal::of((string) $movement->quantity_delta);
                DB::table('inventory_movements')->insert([
                    'id' => (string) Str::uuid(),
                    'workspace_id' => $workspaceId,
                    'business_id' => $businessId,
                    'product_id' => $line->product_id,
                    'goods_receipt_line_id' => null,
                    'sales_fulfilment_line_id' => null,
                    'reversal_of_movement_id' => $movement->id,
                    'movement_type' => 'SALES_FULFILMENT_REVERSAL',
                    'quantity_delta' => $quantity->negated()->toScale(4, RoundingMode::HALF_UP)->__toString(),
                    'unit_cost_base' => $movement->unit_cost_base,
                    'extended_cost' => $movement->extended_cost === null ? null : BigDecimal::of((string) $movement->extended_cost)->negated()->toScale(2, RoundingMode::HALF_UP)->__toString(),
                    'cost_status' => $movement->cost_status ?? 'UNAVAILABLE',
                    'movement_date' => now()->toDateString(),
                    'created_by_user_id' => $userId,
                    'created_at' => now(),
                ]);
            }

            DB::table('sales_fulfilments')->where('workspace_id', $workspaceId)
                ->where('id', $fulfilmentId)->update([
                    'status' => 'REVERSED',
                    'reversed_by_user_id' => $userId,
                    'reversed_at' => now(),
                    'reversal_reason' => $data['reason'],
                ]);
            $audit->record('SALES_FULFILMENT_REVERSED', $workspaceId, $userId, [
                'business_id' => $businessId,
                'sales_fulfilment_id' => $fulfilmentId,
                'reason' => $data['reason'],
            ]);

            return ['id' => $fulfilmentId, 'status' => 'REVERSED', 'already_reversed' => false];
        });

        return response()->json(['data' => $result]);
    }

}
