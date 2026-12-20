<?php

namespace App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class GoodsReceiptRepository
{
    public function transaction(callable $callback): mixed { return DB::transaction($callback, 3); }
    public function activeBusiness(string $workspaceId,string $businessId): bool { return DB::table('businesses')->where('workspace_id',$workspaceId)->where('id',$businessId)->where('status','ACTIVE')->exists(); }
    public function lockPurchase(string $workspaceId,string $businessId,string $id): ?object { return DB::table('business_transactions')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$id)->lockForUpdate()->first(); }
    public function receiptByKey(string $workspaceId,string $key,bool $lock=false): ?object { $q=DB::table('goods_receipts')->where('workspace_id',$workspaceId)->where('idempotency_key',$key); if($lock)$q->lockForUpdate(); return $q->first(); }
    public function lockSourceLines(string $workspaceId,string $transactionId,array $ids): Collection { return DB::table('business_transaction_lines')->where('workspace_id',$workspaceId)->where('transaction_id',$transactionId)->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id'); }
    public function lockProducts(string $workspaceId,string $businessId,array $ids): void { DB::table('products')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get(['id']); }
    public function activeProduct(string $workspaceId,string $businessId,string $id): ?object { return DB::table('products')->join('units as base_units',function($j){$j->on('base_units.id','=','products.base_unit_id')->on('base_units.workspace_id','=','products.workspace_id');})->where('products.workspace_id',$workspaceId)->where('products.business_id',$businessId)->where('products.id',$id)->where('products.status','ACTIVE')->first(['products.id','products.base_unit_id','base_units.unit_code as base_unit_code']); }
    public function unitByCode(string $workspaceId,string $code): ?object { return DB::table('units')->where('workspace_id',$workspaceId)->whereRaw('UPPER(unit_code) = ?',[strtoupper($code)])->first(['id']); }
    public function confirmedConversion(string $workspaceId,string $businessId,string $productId,string $from,string $to): ?object { return DB::table('product_unit_conversions')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('product_id',$productId)->where('from_unit_id',$from)->where('to_unit_id',$to)->where('status','CONFIRMED')->first(); }
    public function receivedQuantity(string $workspaceId,string $sourceLineId): string { return (string) DB::table('goods_receipt_lines')->join('goods_receipts',function($j){$j->on('goods_receipts.id','=','goods_receipt_lines.receipt_id')->on('goods_receipts.workspace_id','=','goods_receipt_lines.workspace_id');})->where('goods_receipt_lines.workspace_id',$workspaceId)->where('goods_receipt_lines.source_transaction_line_id',$sourceLineId)->where('goods_receipts.status','POSTED')->sum('goods_receipt_lines.quantity_received'); }
    public function createReceipt(array $row): void { DB::table('goods_receipts')->insert($row); }
    public function createLine(array $row): void { DB::table('goods_receipt_lines')->insert($row); }
    public function createMovement(array $row): void { DB::table('inventory_movements')->insert($row); }
    public function findReceipt(string $workspaceId,string $businessId,string $id): ?object { return DB::table('goods_receipts')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$id)->lockForUpdate()->first(); }
    public function receiptLines(string $workspaceId,string $id): Collection { return DB::table('goods_receipt_lines')->where('workspace_id',$workspaceId)->where('receipt_id',$id)->orderBy('product_id')->orderBy('id')->get(); }
    public function originalMovement(string $workspaceId,string $lineId): ?object { return DB::table('inventory_movements')->where('workspace_id',$workspaceId)->where('goods_receipt_line_id',$lineId)->first(); }
    public function onHand(string $workspaceId,string $businessId,string $productId): string { return (string) DB::table('inventory_movements')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('product_id',$productId)->sum('quantity_delta'); }
    public function markReversed(string $workspaceId,string $businessId,string $id,string $userId,string $reason): void { DB::table('goods_receipts')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$id)->where('status','POSTED')->update(['status'=>'REVERSED','reversed_by_user_id'=>$userId,'reversed_at'=>now(),'reversal_reason'=>$reason]); }
    public function receiptForKey(string $workspaceId,string $key): ?object { return DB::table('goods_receipts')->where('workspace_id',$workspaceId)->where('idempotency_key',$key)->first(); }
    public function movementsQuery(string $workspaceId,string $businessId,array $filters) {
        $q=DB::table('inventory_movements')->join('products',function($j){$j->on('products.id','=','inventory_movements.product_id')->on('products.workspace_id','=','inventory_movements.workspace_id')->on('products.business_id','=','inventory_movements.business_id');})->where('inventory_movements.workspace_id',$workspaceId)->where('inventory_movements.business_id',$businessId);
        if(isset($filters['product_id']))$q->where('inventory_movements.product_id',$filters['product_id']);
        if(isset($filters['from']))$q->whereDate('inventory_movements.movement_date','>=',$filters['from']);
        if(isset($filters['to']))$q->whereDate('inventory_movements.movement_date','<=',$filters['to']);
        return $q->orderByDesc('inventory_movements.movement_date')->orderByDesc('inventory_movements.created_at');
    }
    public function stockRows(string $workspaceId,string $businessId): Collection {
        return DB::table('products')->leftJoin('inventory_movements',function($j){$j->on('inventory_movements.product_id','=','products.id')->on('inventory_movements.workspace_id','=','products.workspace_id')->on('inventory_movements.business_id','=','products.business_id');})->join('units',function($j){$j->on('units.id','=','products.base_unit_id')->on('units.workspace_id','=','products.workspace_id');})->where('products.workspace_id',$workspaceId)->where('products.business_id',$businessId)->where('products.status','ACTIVE')->groupBy('products.id','products.sku','products.name','products.base_unit_id','units.unit_code')->orderBy('products.name')->get(['products.id as product_id','products.sku','products.name','products.base_unit_id','units.unit_code as base_unit_code',DB::raw('COALESCE(SUM(inventory_movements.quantity_delta), 0) as quantity_on_hand')]);
    }
}
