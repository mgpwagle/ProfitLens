<?php

namespace App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

final class SalesReturnRepository
{
    public function transaction(callable $callback, ?string $workspaceId = null, ?string $idempotencyKey = null): mixed
    {
        try {
            return DB::transaction($callback, 3);
        } catch (QueryException $exception) {
            // A concurrent insert may win the unique (workspace_id,idempotency_key)
            // constraint after our initial lookup. Resolve only if that key now exists.
            if ($workspaceId !== null && $idempotencyKey !== null) {
                $existing = $this->findByIdempotencyKey($workspaceId, $idempotencyKey);
                if ($existing !== null) {
                    return $existing;
                }
            }
            throw $exception;
        }
    }

    public function activeBusiness(string $workspaceId, string $businessId): bool
    {
        return DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists();
    }

    public function lockSale(string $workspaceId, string $businessId, string $transactionId): ?object
    {
        return DB::table('business_transactions')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $transactionId)
            ->lockForUpdate()->first();
    }

    public function lockByIdempotencyKey(string $workspaceId, string $key): ?object
    {
        return DB::table('sales_returns')->where('workspace_id', $workspaceId)
            ->where('idempotency_key', $key)->lockForUpdate()->first();
    }

    public function findByIdempotencyKey(string $workspaceId, string $key): ?object
    {
        return DB::table('sales_returns')->where('workspace_id', $workspaceId)
            ->where('idempotency_key', $key)->first();
    }

    public function lockPostedFulfilmentLines(string $workspaceId, string $businessId, string $transactionId, array $lineIds): Collection
    {
        return DB::table('sales_fulfilment_lines')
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
    }

    public function lockSourceTransactionLines(string $workspaceId, string $transactionId, array $sourceIds): Collection
    {
        return DB::table('business_transaction_lines')->where('workspace_id', $workspaceId)
            ->where('transaction_id', $transactionId)->whereIn('id', $sourceIds)
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    public function lockProducts(string $workspaceId, string $businessId, array $productIds): void
    {
        DB::table('products')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function returnedQuantities(string $workspaceId, string $fulfilmentLineId): object
    {
        $query = DB::table('sales_return_lines')
            ->join('sales_returns', function ($join): void {
                $join->on('sales_returns.id', '=', 'sales_return_lines.sales_return_id')
                    ->on('sales_returns.workspace_id', '=', 'sales_return_lines.workspace_id');
            })
            ->where('sales_return_lines.workspace_id', $workspaceId)
            ->where('sales_return_lines.source_fulfilment_line_id', $fulfilmentLineId)
            ->where('sales_returns.status', 'POSTED');

        return (object) [
            'quantity' => (string) (clone $query)->sum('sales_return_lines.quantity_returned'),
            'cogs' => (string) ((clone $query)->sum('sales_return_lines.cogs_reversed') ?? '0'),
        ];
    }

    public function createReturn(array $row): void
    {
        DB::table('sales_returns')->insert($row);
    }

    public function createReturnLine(array $row): void
    {
        DB::table('sales_return_lines')->insert($row);
    }

    public function createInventoryMovement(array $row): void
    {
        DB::table('inventory_movements')->insert($row);
    }

    public function findReturnForUpdate(string $workspaceId, string $businessId, string $returnId): ?object
    {
        return DB::table('sales_returns')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $returnId)->lockForUpdate()->first();
    }

    public function hasPostedCreditApplications(string $workspaceId, string $businessId, string $returnId): bool
    {
        return DB::table('business_payment_allocations')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('sales_return_id', $returnId)
            ->where('status', 'POSTED')->exists();
    }

    public function returnLines(string $workspaceId, string $returnId): Collection
    {
        return DB::table('sales_return_lines')->where('workspace_id', $workspaceId)
            ->where('sales_return_id', $returnId)->orderBy('product_id')->orderBy('id')->get();
    }

    public function movementForReturnLine(string $workspaceId, string $lineId): ?object
    {
        return DB::table('inventory_movements')->where('workspace_id', $workspaceId)
            ->where('sales_return_line_id', $lineId)->first();
    }

    public function onHandQuantities(string $workspaceId, string $businessId, array $productIds): Collection
    {
        if ($productIds === []) return collect();
        return DB::table('inventory_movements')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->whereIn('product_id', $productIds)
            ->select('product_id')->selectRaw('COALESCE(SUM(quantity_delta), 0) as quantity_on_hand')
            ->groupBy('product_id')->get()->keyBy('product_id');
    }

    public function markReversed(string $workspaceId, string $businessId, string $returnId, string $userId, string $reason): void
    {
        DB::table('sales_returns')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $returnId)->where('status', 'POSTED')
            ->update([
                'status' => 'REVERSED', 'reversed_by_user_id' => $userId,
                'reversed_at' => now(), 'reversal_reason' => $reason,
            ]);
    }

    public function transactionCurrency(string $workspaceId, string $businessId, string $transactionId): ?string
    {
        $value = DB::table('business_transactions')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $transactionId)->value('currency');
        return $value === null ? null : (string) $value;
    }

    public function listForTransaction(string $workspaceId, string $businessId, string $transactionId): Collection
    {
        return DB::table('sales_returns')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('sales_transaction_id', $transactionId)
            ->orderByDesc('return_date')->orderByDesc('created_at')->get();
    }

    public function isSale(string $workspaceId, string $businessId, string $transactionId): bool
    {
        return DB::table('business_transactions')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $transactionId)
            ->where('transaction_type', 'SALE')->exists();
    }
}
