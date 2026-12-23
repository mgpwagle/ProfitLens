<?php
namespace App\Repositories;
use App\Domain\Exceptions\DomainRuleViolation;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class SupplierPriceIntelligenceRepository
{
    public function __construct(private readonly AuditLogger $audit) {}
    public function allowsBusinessAccess(string $workspace,string $user,string $role,string $business): bool
    {
        if(!in_array(strtoupper($role),['OWNER','ADMIN'],true) && !DB::table('workspace_business_access')->where('workspace_id',$workspace)->where('user_id',$user)->where('business_id',$business)->exists())return false;
        return $this->businessExists($workspace,$business);
    }
    public function businessExists(string $workspace,string $business): bool
    { return DB::table('businesses')->where('workspace_id',$workspace)->where('id',$business)->where('status','ACTIVE')->exists(); }
    public function dashboardRows(string $workspace,string $business)
    {
        return DB::table('supplier_product_prices as p')
            ->join('products as pr',function($j){$j->on('pr.id','=','p.product_id')->on('pr.workspace_id','=','p.workspace_id')->on('pr.business_id','=','p.business_id');})
            ->join('suppliers as s',function($j){$j->on('s.id','=','p.supplier_id')->on('s.workspace_id','=','p.workspace_id')->on('s.business_id','=','p.business_id');})
            ->join('units as u',function($j){$j->on('u.id','=','p.unit_id')->on('u.workspace_id','=','p.workspace_id');})
            ->leftJoin('product_unit_conversions as c',function($j){$j->on('c.workspace_id','=','p.workspace_id')->on('c.business_id','=','p.business_id')->on('c.product_id','=','p.product_id')->on('c.from_unit_id','=','p.unit_id')->on('c.to_unit_id','=','pr.base_unit_id')->where('c.status','=','CONFIRMED');})
            ->where('p.workspace_id',$workspace)->where('p.business_id',$business)->where('p.status','CONFIRMED')->orderBy('p.observed_at')->limit(2000)
            ->get(['p.id','p.product_id','pr.name as product_name','pr.sku','p.supplier_id','s.display_name as supplier_name','p.currency','p.tax_inclusive','p.quoted_price','p.discount_per_unit','p.pack_size','u.unit_code','p.observed_at',DB::raw('CASE WHEN p.unit_id = pr.base_unit_id THEN CAST((p.quoted_price-p.discount_per_unit)/p.pack_size AS DECIMAL(20,4)) WHEN c.id IS NOT NULL THEN CAST((p.quoted_price-p.discount_per_unit)/(c.conversion_factor*p.pack_size) AS DECIMAL(20,4)) ELSE NULL END AS normalized_unit_price')]);
    }
    public function reviews(string $workspace,string $business)
    { return DB::table('supplier_price_reviews')->where('workspace_id',$workspace)->where('business_id',$business)->get(); }
    public function findReview(string $workspace,string $business,string $reviewKey): ?object
    { return DB::table('supplier_price_reviews')->where('workspace_id',$workspace)->where('business_id',$business)->where('review_key',$reviewKey)->first(); }
    public function saveReview(string $workspace,string $business,string $user,array $data): array
    {
        return DB::transaction(function()use($workspace,$business,$user,$data):array{
            $this->rule($this->businessExists($workspace,$business),'Business not found.',404,'F2_BUSINESS_NOT_FOUND');
            $product=DB::table('products')->where('workspace_id',$workspace)->where('business_id',$business)->where('id',$data['product_id'])->lockForUpdate()->first();
            $this->rule($product!==null,'Product not found.',404,'F2_PRODUCT_NOT_FOUND');
            $supplier=DB::table('suppliers')->where('workspace_id',$workspace)->where('business_id',$business)->where('id',$data['supplier_id'])->lockForUpdate()->first();
            $this->rule($supplier!==null,'Supplier not found.',404,'F2_SUPPLIER_NOT_FOUND');
            $valid=[];foreach(['PRICE_INCREASE','PRICE_OUTLIER'] as $type)foreach(['TAX_INCLUSIVE','TAX_EXCLUSIVE'] as $tax)$valid[]=$type.':'.$data['product_id'].':'.$data['supplier_id'].':'.$tax;
            $this->rule(in_array($data['review_key'],$valid,true),'Review key does not match the supplied product and supplier.',404,'F2_REVIEW_NOT_FOUND');
            if(!empty($data['assigned_to_user_id'])){$active=DB::table('workspace_memberships')->where('workspace_id',$workspace)->where('user_id',$data['assigned_to_user_id'])->where('status','ACTIVE')->exists();$this->rule($active,'Assignee must be an active workspace member.',422,'F2_INVALID_ASSIGNEE');}
            $action=$data['action'];$status=match($action){'ACKNOWLEDGE'=>'ACKNOWLEDGED','ASSIGN'=>'ASSIGNED','DISMISS'=>'DISMISSED','RESOLVE'=>'RESOLVED',default=>throw new DomainRuleViolation('Unsupported supplier-price review action.',422,'F2_INVALID_REVIEW_ACTION')};
            $now=now();$existing=DB::table('supplier_price_reviews')->where('workspace_id',$workspace)->where('business_id',$business)->where('review_key',$data['review_key'])->lockForUpdate()->first();
            $values=['product_id'=>$data['product_id'],'supplier_id'=>$data['supplier_id'],'status'=>$status,'action'=>$action,'notes'=>$data['notes']??null,'assigned_to_user_id'=>$data['assigned_to_user_id']??null,'created_by_user_id'=>$user,'updated_at'=>$now];
            if($existing===null)DB::table('supplier_price_reviews')->insert(array_merge(['id'=>(string)Str::uuid(),'workspace_id'=>$workspace,'business_id'=>$business,'review_key'=>$data['review_key'],'created_at'=>$now],$values));
            else DB::table('supplier_price_reviews')->where('workspace_id',$workspace)->where('business_id',$business)->where('review_key',$data['review_key'])->update($values);
            $this->audit->record('SUPPLIER_PRICE_REVIEW_ACTION',$workspace,$user,['business_id'=>$business,'review_key'=>$data['review_key'],'action'=>$action]);
            return ['review_key'=>$data['review_key'],'status'=>$status,'action'=>$action];
        },3);
    }
    private function rule(bool $ok,string $message,int $status,string $code):void{if(!$ok)throw new DomainRuleViolation($message,$status,$code);}
}
