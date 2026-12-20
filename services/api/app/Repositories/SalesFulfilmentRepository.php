<?php

namespace App\Repositories;

use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class SalesFulfilmentRepository
{
    public function transaction(callable $callback, ?string $workspaceId = null, ?string $idempotencyKey = null): mixed
    {
        try {
            return DB::transaction($callback, 3);
        } catch (QueryException $exception) {
            // The unique workspace/key index is the final arbiter for simultaneous requests.
            if ($workspaceId !== null && $idempotencyKey !== null) {
                $existing = $this->findByKey($workspaceId, $idempotencyKey);
                if ($existing !== null) return $existing;
            }
            throw $exception;
        }
    }

    public function activeBusiness(string $workspaceId, string $businessId): bool
    {
        return DB::table('businesses')->where('workspace_id',$workspaceId)->where('id',$businessId)->where('status','ACTIVE')->exists();
    }
    public function lockSale(string $workspaceId,string $businessId,string $transactionId): ?object
    {
        return DB::table('business_transactions')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$transactionId)->lockForUpdate()->first();
    }
    public function lockByKey(string $workspaceId,string $key): ?object
    {
        return DB::table('sales_fulfilments')->where('workspace_id',$workspaceId)->where('idempotency_key',$key)->lockForUpdate()->first();
    }
    public function findByKey(string $workspaceId,string $key): ?object
    {
        return DB::table('sales_fulfilments')->where('workspace_id',$workspaceId)->where('idempotency_key',$key)->first();
    }
    public function lockSourceLines(string $workspaceId,string $transactionId,array $ids): Collection
    {
        return DB::table('business_transaction_lines')->where('workspace_id',$workspaceId)->where('transaction_id',$transactionId)->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }
    public function lockProducts(string $workspaceId,string $businessId,array $ids): void
    {
        DB::table('products')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get(['id']);
    }
    public function activeProduct(string $workspaceId,string $businessId,string $id): ?object
    {
        return DB::table('products')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$id)->where('status','ACTIVE')->first(['id','base_unit_id']);
    }
    public function unit(string $workspaceId,string $code): ?object
    {
        return DB::table('units')->where('workspace_id',$workspaceId)->whereRaw('UPPER(unit_code) = ?', [strtoupper($code)])->first(['id']);
    }
    public function confirmedConversion(string $workspaceId,string $businessId,string $productId,string $fromUnit,string $toUnit): ?object
    {
        return DB::table('product_unit_conversions')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('product_id',$productId)->where('from_unit_id',$fromUnit)->where('to_unit_id',$toUnit)->where('status','CONFIRMED')->first();
    }
    public function fulfilledQuantity(string $workspaceId,string $sourceLineId): string
    {
        return (string) DB::table('sales_fulfilment_lines')->join('sales_fulfilments',function($join){
            $join->on('sales_fulfilments.id','=','sales_fulfilment_lines.fulfilment_id')->on('sales_fulfilments.workspace_id','=','sales_fulfilment_lines.workspace_id');
        })->where('sales_fulfilment_lines.workspace_id',$workspaceId)->where('sales_fulfilment_lines.source_transaction_line_id',$sourceLineId)->where('sales_fulfilments.status','POSTED')->sum('sales_fulfilment_lines.quantity_fulfilled');
    }
    public function onHand(string $workspaceId,string $businessId,string $productId): string
    {
        return (string) DB::table('inventory_movements')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('product_id',$productId)->sum('quantity_delta');
    }
    public function stockMovementsForCost(string $workspaceId,string $businessId,string $productId,string $date): Collection
    {
        return DB::table('inventory_movements')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('product_id',$productId)->whereDate('movement_date','<=',$date)->orderBy('movement_date')->orderBy('created_at')->orderBy('id')->get(['quantity_delta','extended_cost','cost_status']);
    }
    public function createFulfilment(array $row): void { DB::table('sales_fulfilments')->insert($row); }
    public function createLine(array $row): void { DB::table('sales_fulfilment_lines')->insert($row); }
    public function createMovement(array $row): void { DB::table('inventory_movements')->insert($row); }
    public function lockFulfilment(string $workspaceId,string $businessId,string $id): ?object
    {
        return DB::table('sales_fulfilments')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$id)->lockForUpdate()->first();
    }
    public function fulfilmentLines(string $workspaceId,string $id): Collection
    {
        return DB::table('sales_fulfilment_lines')->where('workspace_id',$workspaceId)->where('fulfilment_id',$id)->orderBy('id')->lockForUpdate()->get();
    }
    public function hasPostedReturns(string $workspaceId,array $lineIds): bool
    {
        if ($lineIds === []) return false;
        return DB::table('sales_return_lines')->join('sales_returns',function($join){
            $join->on('sales_returns.id','=','sales_return_lines.sales_return_id')->on('sales_returns.workspace_id','=','sales_return_lines.workspace_id');
        })->where('sales_return_lines.workspace_id',$workspaceId)->whereIn('sales_return_lines.source_fulfilment_line_id',$lineIds)->where('sales_returns.status','POSTED')->exists();
    }
    public function movementForLine(string $workspaceId,string $lineId): ?object
    {
        return DB::table('inventory_movements')->where('workspace_id',$workspaceId)->where('sales_fulfilment_line_id',$lineId)->lockForUpdate()->first();
    }
    public function markReversed(string $workspaceId,string $businessId,string $id,string $userId,string $reason): void
    {
        DB::table('sales_fulfilments')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$id)->where('status','POSTED')->update([
            'status'=>'REVERSED','reversed_by_user_id'=>$userId,'reversed_at'=>now(),'reversal_reason'=>$reason,
        ]);
    }
}
