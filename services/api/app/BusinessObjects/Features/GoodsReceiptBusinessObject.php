<?php

namespace App\BusinessObjects\Features;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GoodsReceiptBusinessObject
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
            'received_date' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:100'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.transaction_line_id' => ['required', 'uuid', 'distinct'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.quantity_received' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);

        $receiptId = (string) Str::uuid();
        DB::transaction(function () use (
            $workspaceId, $businessId, $transactionId, $userId, $data, $receiptId, $audit
        ): void {
            $purchase = DB::table('business_transactions')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $transactionId)
                ->lockForUpdate()->first();
            abort_if($purchase === null, 404);
            abort_unless($purchase->transaction_type === 'PURCHASE', 422, 'Goods receipts can only be created from purchase transactions.');

            // Locking the purchase header serializes receipts for this purchase. Recheck
            // the idempotency key after acquiring that lock to close concurrent retry races.
            $existing = DB::table('goods_receipts')->where('workspace_id', $workspaceId)
                ->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing !== null) {
                if ($existing->business_id !== $businessId ||
                    $existing->purchase_transaction_id !== $transactionId) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'This idempotency key has already been used for another receipt.',
                    ]);
                }

                return;
            }

            $transactionLines = DB::table('business_transaction_lines')
                ->where('workspace_id', $workspaceId)->where('transaction_id', $transactionId)
                ->whereIn('id', collect($data['lines'])->pluck('transaction_line_id'))
                ->lockForUpdate()->get()->keyBy('id');

            if ($transactionLines->count() !== count($data['lines'])) {
                throw ValidationException::withMessages([
                    'lines' => 'Every source line must belong to the selected purchase transaction.',
                ]);
            }

            // Product row locks serialize all stock-affecting receipts/reversals for
            // these products, including receipts against different purchase invoices.
            $productIds = collect($data['lines'])->pluck('product_id')->unique()->sort()->values();
            DB::table('products')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->whereIn('id', $productIds)
                ->orderBy('id')->lockForUpdate()->get(['id']);

            DB::table('goods_receipts')->insert([
                'id' => $receiptId,
                'workspace_id' => $workspaceId,
                'business_id' => $businessId,
                'purchase_transaction_id' => $transactionId,
                'idempotency_key' => $data['idempotency_key'],
                'received_date' => $data['received_date'],
                'reference' => $data['reference'] ?? null,
                'status' => 'POSTED',
                'received_by_user_id' => $userId,
                'created_at' => now(),
            ]);

            foreach ($data['lines'] as $index => $line) {
                $sourceLine = $transactionLines->get($line['transaction_line_id']);
                if (! empty($sourceLine->product_id) && $sourceLine->product_id !== $line['product_id']) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.product_id" => 'The selected product must match the product on the original purchase invoice line.',
                    ]);
                }
                $product = DB::table('products')
                    ->join('units as base_units', function ($join): void {
                        $join->on('base_units.id', '=', 'products.base_unit_id')
                            ->on('base_units.workspace_id', '=', 'products.workspace_id');
                    })
                    ->where('products.workspace_id', $workspaceId)
                    ->where('products.business_id', $businessId)
                    ->where('products.id', $line['product_id'])
                    ->where('products.status', 'ACTIVE')
                    ->first([
                        'products.id', 'products.base_unit_id',
                        'base_units.unit_code as base_unit_code',
                    ]);
                if ($product === null) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.product_id" => 'The product is not active in this business.',
                    ]);
                }

                $sourceUnit = trim((string) $sourceLine->unit);
                if ($sourceUnit === '') {
                    throw ValidationException::withMessages([
                        "lines.{$index}.transaction_line_id" => 'A purchase unit is required before receiving stock.',
                    ]);
                }
                $sourceUnitRecord = DB::table('units')->where('workspace_id', $workspaceId)
                    ->whereRaw('UPPER(unit_code) = ?', [strtoupper($sourceUnit)])->first(['id']);
                if ($sourceUnitRecord === null) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.transaction_line_id" => 'The purchase unit is not configured in this workspace.',
                    ]);
                }

                $conversionId = null;
                $conversionFactor = BigDecimal::of('1');
                if ($sourceUnitRecord->id !== $product->base_unit_id) {
                    $conversion = DB::table('product_unit_conversions')
                        ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                        ->where('product_id', $product->id)
                        ->where('from_unit_id', $sourceUnitRecord->id)
                        ->where('to_unit_id', $product->base_unit_id)
                        ->where('status', 'CONFIRMED')->first();
                    if ($conversion === null) {
                        throw ValidationException::withMessages([
                            "lines.{$index}.product_id" => 'Confirm a purchase-unit to base-unit conversion for this product before receiving it.',
                        ]);
                    }
                    $conversionId = $conversion->id;
                    $conversionFactor = BigDecimal::of((string) $conversion->conversion_factor);
                }

                $alreadyReceived = DB::table('goods_receipt_lines')
                    ->join('goods_receipts', function ($join): void {
                        $join->on('goods_receipts.id', '=', 'goods_receipt_lines.receipt_id')
                            ->on('goods_receipts.workspace_id', '=', 'goods_receipt_lines.workspace_id');
                    })
                    ->where('goods_receipt_lines.workspace_id', $workspaceId)
                    ->where('goods_receipt_lines.source_transaction_line_id', $sourceLine->id)
                    ->where('goods_receipts.status', 'POSTED')
                    ->sum('goods_receipt_lines.quantity_received');

                $ordered = BigDecimal::of((string) $sourceLine->quantity);
                $received = BigDecimal::of((string) $alreadyReceived);
                $incoming = BigDecimal::of((string) $line['quantity_received']);
                $baseQuantity = $incoming->multipliedBy($conversionFactor)
                    ->toScale(4, RoundingMode::HALF_UP);
                $remaining = $ordered->minus($received);
                if ($incoming->isGreaterThan($remaining)) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.quantity_received" => 'Received quantity exceeds the outstanding purchase quantity.',
                    ]);
                }

                $receiptLineId = (string) Str::uuid();
                DB::table('goods_receipt_lines')->insert([
                    'id' => $receiptLineId,
                    'workspace_id' => $workspaceId,
                    'receipt_id' => $receiptId,
                    'source_transaction_line_id' => $sourceLine->id,
                    'product_id' => $product->id,
                    'quantity_received' => $incoming->toScale(4, RoundingMode::HALF_UP)->__toString(),
                    'quantity_base' => $baseQuantity->__toString(),
                    'unit_conversion_id' => $conversionId,
                    'created_at' => now(),
                ]);

                // Store the received item's verified base-unit cost at posting time.
                // Document-level discounts are allocated proportionally; tax is excluded from COGS.
                $lineValue = BigDecimal::of((string) $sourceLine->line_total);
                $subtotal = BigDecimal::of((string) $purchase->subtotal);
                $discountTotal = BigDecimal::of((string) $purchase->discount_total);
                $discountShare = $subtotal->isGreaterThan(BigDecimal::zero())
                    ? $discountTotal->multipliedBy($lineValue)->dividedBy($subtotal, 6, RoundingMode::HALF_UP)
                    : BigDecimal::zero();
                $netLineValue = $lineValue->minus($discountShare);
                $unitCostBase = $netLineValue
                    ->dividedBy(BigDecimal::of((string) $sourceLine->quantity), 6, RoundingMode::HALF_UP)
                    ->dividedBy($conversionFactor, 6, RoundingMode::HALF_UP);
                $extendedCost = $unitCostBase->multipliedBy($baseQuantity)->toScale(2, RoundingMode::HALF_UP);

                DB::table('inventory_movements')->insert([
                    'id' => (string) Str::uuid(),
                    'workspace_id' => $workspaceId,
                    'business_id' => $businessId,
                    'product_id' => $product->id,
                    'goods_receipt_line_id' => $receiptLineId,
                    'movement_type' => 'PURCHASE_RECEIPT',
                    'quantity_delta' => $baseQuantity->__toString(),
                    'unit_cost_base' => $unitCostBase->toScale(6, RoundingMode::HALF_UP)->__toString(),
                    'extended_cost' => $extendedCost->__toString(),
                    'cost_status' => 'VERIFIED',
                    'movement_date' => $data['received_date'],
                    'created_by_user_id' => $userId,
                    'created_at' => now(),
                ]);
            }

            $audit->record('GOODS_RECEIPT_POSTED', $workspaceId, $userId, [
                'business_id' => $businessId,
                'purchase_transaction_id' => $transactionId,
                'goods_receipt_id' => $receiptId,
                'line_count' => count($data['lines']),
            ]);
        });

        $receipt = DB::table('goods_receipts')->where('workspace_id', $workspaceId)
            ->where('idempotency_key', $data['idempotency_key'])->first();

        return response()->json(['data' => [
            'id' => $receipt->id,
            'status' => $receipt->status,
            'purchase_transaction_id' => $receipt->purchase_transaction_id,
            'received_date' => $receipt->received_date,
            'idempotent_replay' => $receipt->id !== $receiptId,
        ]], $receipt->id === $receiptId ? 201 : 200);
    }

    public function reverse(
        Request $request,
        string $businessId,
        string $receiptId,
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

        $result = DB::transaction(function () use ($workspaceId, $businessId, $receiptId, $userId, $data, $audit): array {
            $receipt = DB::table('goods_receipts')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $receiptId)
                ->lockForUpdate()->first();
            abort_if($receipt === null, 404);
            if ($receipt->status === 'REVERSED') {
                return ['id' => $receiptId, 'status' => 'REVERSED', 'already_reversed' => true];
            }
            abort_unless($receipt->status === 'POSTED', 409, 'Only a posted goods receipt can be reversed.');

            $lines = DB::table('goods_receipt_lines')->where('workspace_id', $workspaceId)
                ->where('receipt_id', $receiptId)->get();
            $productIds = $lines->pluck('product_id')->unique()->sort()->values();
            DB::table('products')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->whereIn('id', $productIds)
                ->orderBy('id')->lockForUpdate()->get(['id']);
            foreach ($lines as $line) {
                $movement = DB::table('inventory_movements')->where('workspace_id', $workspaceId)
                    ->where('goods_receipt_line_id', $line->id)->first();
                abort_if($movement === null, 409, 'The original stock movement is missing.');
                $onHand = BigDecimal::of((string) DB::table('inventory_movements')
                    ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                    ->where('product_id', $line->product_id)->sum('quantity_delta'));
                $quantity = BigDecimal::of((string) $movement->quantity_delta);
                if ($onHand->isLessThan($quantity)) {
                    throw ValidationException::withMessages([
                        'receipt' => 'This receipt cannot be reversed because some received stock has already been consumed or adjusted.',
                    ]);
                }

                DB::table('inventory_movements')->insert([
                    'id' => (string) Str::uuid(),
                    'workspace_id' => $workspaceId,
                    'business_id' => $businessId,
                    'product_id' => $line->product_id,
                    'goods_receipt_line_id' => null,
                    'reversal_of_movement_id' => $movement->id,
                    'movement_type' => 'PURCHASE_RECEIPT_REVERSAL',
                    'quantity_delta' => $quantity->negated()->toScale(4, RoundingMode::HALF_UP)->__toString(),
                    'unit_cost_base' => $movement->unit_cost_base,
                    'extended_cost' => $movement->extended_cost === null ? null : BigDecimal::of((string) $movement->extended_cost)->negated()->toScale(2, RoundingMode::HALF_UP)->__toString(),
                    'cost_status' => $movement->cost_status ?? 'UNAVAILABLE',
                    'movement_date' => now()->toDateString(),
                    'created_by_user_id' => $userId,
                    'created_at' => now(),
                ]);
            }

            DB::table('goods_receipts')->where('workspace_id', $workspaceId)
                ->where('id', $receiptId)->update([
                    'status' => 'REVERSED',
                    'reversed_by_user_id' => $userId,
                    'reversed_at' => now(),
                    'reversal_reason' => $data['reason'],
                ]);
            $audit->record('GOODS_RECEIPT_REVERSED', $workspaceId, $userId, [
                'business_id' => $businessId,
                'goods_receipt_id' => $receiptId,
                'reason' => $data['reason'],
            ]);

            return ['id' => $receiptId, 'status' => 'REVERSED', 'already_reversed' => false];
        });

        return response()->json(['data' => $result], 200);
    }

    public function movements(Request $request, string $businessId, WorkspaceBusinessAccess $businessAccess)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($businessAccess->allows(
            $workspaceId,
            (string) $request->user()->id,
            (string) $membership->role_key,
            $businessId
        ), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);

        $filters = $request->validate([
            'product_id' => ['sometimes', 'uuid'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = DB::table('inventory_movements')
            ->join('products', function ($join): void {
                $join->on('products.id', '=', 'inventory_movements.product_id')
                    ->on('products.workspace_id', '=', 'inventory_movements.workspace_id')
                    ->on('products.business_id', '=', 'inventory_movements.business_id');
            })
            ->where('inventory_movements.workspace_id', $workspaceId)
            ->where('inventory_movements.business_id', $businessId);
        if (isset($filters['product_id'])) {
            $query->where('inventory_movements.product_id', $filters['product_id']);
        }
        if (isset($filters['from'])) {
            $query->whereDate('inventory_movements.movement_date', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->whereDate('inventory_movements.movement_date', '<=', $filters['to']);
        }

        $movements = $query->orderByDesc('inventory_movements.movement_date')
            ->orderByDesc('inventory_movements.created_at')
            ->paginate((int) ($filters['per_page'] ?? 25), [
                'inventory_movements.id', 'inventory_movements.product_id',
                'inventory_movements.movement_type', 'inventory_movements.quantity_delta',
                'inventory_movements.movement_date', 'inventory_movements.goods_receipt_line_id',
                'inventory_movements.reversal_of_movement_id', 'inventory_movements.created_at',
                'products.sku', 'products.name',
            ]);

        return response()->json($movements);
    }

    public function stock(Request $request, string $businessId, WorkspaceBusinessAccess $businessAccess)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($businessAccess->allows(
            $workspaceId,
            (string) $request->user()->id,
            (string) $membership->role_key,
            $businessId
        ), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);

        $stock = DB::table('products')
            ->leftJoin('inventory_movements', function ($join): void {
                $join->on('inventory_movements.product_id', '=', 'products.id')
                    ->on('inventory_movements.workspace_id', '=', 'products.workspace_id')
                    ->on('inventory_movements.business_id', '=', 'products.business_id');
            })
            ->join('units', function ($join): void {
                $join->on('units.id', '=', 'products.base_unit_id')
                    ->on('units.workspace_id', '=', 'products.workspace_id');
            })
            ->where('products.workspace_id', $workspaceId)
            ->where('products.business_id', $businessId)
            ->where('products.status', 'ACTIVE')
            ->groupBy('products.id', 'products.sku', 'products.name', 'products.base_unit_id', 'units.unit_code')
            ->orderBy('products.name')
            ->get([
                'products.id as product_id', 'products.sku', 'products.name',
                'products.base_unit_id', 'units.unit_code as base_unit_code',
                DB::raw('COALESCE(SUM(inventory_movements.quantity_delta), 0) as quantity_on_hand'),
            ]);

        $data = $stock->map(static function ($row): array {
            return [
                'product_id' => $row->product_id,
                'sku' => $row->sku,
                'name' => $row->name,
                'base_unit_id' => $row->base_unit_id,
                'base_unit_code' => $row->base_unit_code,
                'quantity_on_hand' => BigDecimal::of((string) $row->quantity_on_hand)
                    ->toScale(4, RoundingMode::HALF_UP)->__toString(),
            ];
        });

        return response()->json(['data' => $data]);
    }
}
