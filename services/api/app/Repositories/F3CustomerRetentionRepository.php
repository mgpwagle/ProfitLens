<?php
namespace App\Repositories;
use Illuminate\Support\Facades\DB;
final class F3CustomerRetentionRepository
{
    public function businessExists(string $workspace,string $business): bool {
        return DB::table('businesses')->where('workspace_id',$workspace)->where('id',$business)->where('status','ACTIVE')->exists();
    }
    public function userHasBusinessAccess(string $workspace,string $user,string $business): bool {
        return DB::table('workspace_business_access')->where('workspace_id',$workspace)->where('user_id',$user)->where('business_id',$business)->exists();
    }
    public function salesRows(string $workspace,string $business,string $to) {
        return DB::table('business_transactions as t')->leftJoin('customers as c',function($j){
            $j->on('c.id','=','t.customer_id')->on('c.workspace_id','=','t.workspace_id')->on('c.business_id','=','t.business_id');
        })->where('t.workspace_id',$workspace)->where('t.business_id',$business)->where('t.transaction_type','SALE')
            ->whereIn('t.status',['RECORDED','POSTED'])->where('t.transaction_date','<=',$to)->orderBy('t.transaction_date')->limit(20000)
            ->get(['t.id','t.customer_id','c.display_name as customer_name','t.transaction_date','t.grand_total','t.currency']);
    }
    public function returnsByTransaction(string $workspace,string $business,string $to): array {
        return DB::table('sales_returns')->where('workspace_id',$workspace)->where('business_id',$business)->where('status','POSTED')
            ->whereNull('reversed_at')->where('return_date','<=',$to)->select('sales_transaction_id',DB::raw('SUM(credit_total) as returned_total'))
            ->groupBy('sales_transaction_id')->pluck('returned_total','sales_transaction_id')->all();
    }
    public function customerExists(string $workspace,string $business,string $customer): bool {
        return DB::table('customers')->where('workspace_id',$workspace)->where('business_id',$business)->where('id',$customer)->where('status','ACTIVE')->exists();
    }
    public function assignCustomerToSale(string $workspace,string $business,string $transaction,?string $customer): int {
        return DB::transaction(function() use($workspace,$business,$transaction,$customer): int {
            $sale=DB::table('business_transactions')->where('workspace_id',$workspace)->where('business_id',$business)
                ->where('id',$transaction)->where('transaction_type','SALE')->lockForUpdate()->first();
            if($sale===null) return 0;
            return DB::table('business_transactions')->where('workspace_id',$workspace)->where('business_id',$business)
                ->where('id',$transaction)->update(['customer_id'=>$customer]);
        });
    }
    public function segments(string $workspace,string $business) {
        return DB::table('f3_customer_segments')->where('workspace_id',$workspace)->where('business_id',$business)->where('active',true)->orderBy('name')->get();
    }
    public function segment(string $workspace,string $business,string $id): ?object {
        return DB::table('f3_customer_segments')->where('workspace_id',$workspace)->where('business_id',$business)->where('id',$id)->first();
    }
    public function insertSegment(array $row): void { DB::transaction(fn()=>DB::table('f3_customer_segments')->insert($row)); }
    public function updateSegment(string $workspace,string $business,string $id,array $values): int {
        return DB::transaction(fn()=>DB::table('f3_customer_segments')->where('workspace_id',$workspace)->where('business_id',$business)->where('id',$id)->lockForUpdate()->update($values));
    }
}
