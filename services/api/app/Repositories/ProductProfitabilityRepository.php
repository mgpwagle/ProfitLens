<?php

namespace App\Repositories;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

final class ProductProfitabilityRepository
{
    public function activeBusiness(string $workspaceId,string $businessId): bool
    {
        return DB::table('businesses')->where('workspace_id',$workspaceId)->where('id',$businessId)->where('status','ACTIVE')->exists();
    }

    public function fulfilmentLines(string $workspaceId,string $businessId,string $from,string $to): Collection
    {
        return DB::table('sales_fulfilment_lines as fl')
            ->join('sales_fulfilments as f', function ($join): void {
                $join->on('f.id','=','fl.fulfilment_id')->on('f.workspace_id','=','fl.workspace_id');
            })
            ->join('business_transactions as t', function ($join): void {
                $join->on('t.id','=','f.sales_transaction_id')->on('t.workspace_id','=','f.workspace_id');
            })
            ->join('business_transaction_lines as tl', function ($join): void {
                $join->on('tl.id','=','fl.source_transaction_line_id')->on('tl.workspace_id','=','fl.workspace_id');
            })
            ->join('products as p', function ($join): void {
                $join->on('p.id','=','fl.product_id')->on('p.workspace_id','=','fl.workspace_id');
            })
            ->leftJoin('product_categories as pc', function ($join): void {
                $join->on('pc.id','=','p.category_id')->on('pc.workspace_id','=','p.workspace_id')
                    ->on('pc.business_id','=','p.business_id');
            })
            ->where('fl.workspace_id',$workspaceId)->where('f.business_id',$businessId)
            ->where('f.status','POSTED')->whereBetween('f.fulfilled_date',[$from,$to])
            ->orderBy('f.fulfilled_date')->get([
                'fl.id as fulfilment_line_id','fl.product_id','fl.quantity_fulfilled','fl.quantity_base',
                'fl.cogs_total','fl.cost_status','t.currency','t.subtotal','t.discount_total',
                'tl.quantity as ordered_quantity','tl.line_total','p.name as product_name','p.sku',
                'f.fulfilled_date','f.id as fulfilment_id','f.sales_transaction_id',
                'fl.source_transaction_line_id','p.category_id','pc.name as category_name',
            ]);
    }

    public function returnLines(string $workspaceId,string $businessId,array $fulfilmentLineIds): Collection
    {
        if($fulfilmentLineIds===[]) return collect();
        return DB::table('sales_return_lines as rl')
            ->join('sales_returns as r', function ($join): void {
                $join->on('r.id','=','rl.sales_return_id')->on('r.workspace_id','=','rl.workspace_id');
            })
            ->where('rl.workspace_id',$workspaceId)->where('r.business_id',$businessId)
            ->where('r.status','POSTED')->whereIn('rl.source_fulfilment_line_id',$fulfilmentLineIds)
            ->get(['rl.source_fulfilment_line_id','rl.credit_subtotal','rl.quantity_base','rl.cogs_reversed','rl.cost_status']);
    }
}
