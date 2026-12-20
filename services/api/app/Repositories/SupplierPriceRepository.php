<?php
namespace App\Repositories;
use App\Domain\Exceptions\DomainRuleViolation;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class SupplierPriceRepository
{
    public function __construct(private readonly AuditLogger $audit) {}
    public function historyRows(string $workspaceId,string $businessId,string $productId)
    {
        return DB::table('supplier_product_prices as prices')
        ->join('suppliers', function ($join): void {
        $join->on('suppliers.id', '=', 'prices.supplier_id')
        ->on('suppliers.workspace_id', '=', 'prices.workspace_id')
        ->on('suppliers.business_id', '=', 'prices.business_id');
        })
        ->join('products', function ($join): void {
        $join->on('products.id', '=', 'prices.product_id')
        ->on('products.workspace_id', '=', 'prices.workspace_id')
        ->on('products.business_id', '=', 'prices.business_id');
        })
        ->leftJoin('workspace_files as source_files', function ($join): void {
        $join->on('source_files.id', '=', 'prices.source_file_id')
        ->on('source_files.workspace_id', '=', 'prices.workspace_id');
        })
        ->join('units', function ($join): void {
        $join->on('units.id', '=', 'prices.unit_id')
        ->on('units.workspace_id', '=', 'prices.workspace_id');
        })
        ->leftJoin('product_unit_conversions as conversions', function ($join): void {
        $join->on('conversions.workspace_id', '=', 'prices.workspace_id')
        ->on('conversions.business_id', '=', 'prices.business_id')
        ->on('conversions.product_id', '=', 'prices.product_id')
        ->on('conversions.from_unit_id', '=', 'prices.unit_id')
        ->on('conversions.to_unit_id', '=', 'products.base_unit_id')
        ->where('conversions.status', '=', 'CONFIRMED');
        })
        ->where('prices.workspace_id', $workspaceId)
        ->where('prices.business_id', $businessId)
        ->where('prices.product_id', $productId)
        ->where('prices.status', 'CONFIRMED')
        ->orderByDesc('prices.observed_at')
        ->limit(500)
        ->get([
        'prices.id', 'prices.supplier_id', 'suppliers.supplier_code', 'suppliers.display_name as supplier_name',
        'prices.unit_id', 'units.unit_code', 'products.base_unit_id', 'prices.quoted_price', 'prices.pack_size',
        'prices.currency', 'prices.tax_inclusive', 'prices.quantity', 'prices.discount_per_unit', 'prices.observed_at', 'prices.source_file_id', 'prices.source_row_number', 'source_files.original_name as source_file_name',
        DB::raw('CASE WHEN prices.unit_id = products.base_unit_id THEN CAST((prices.quoted_price - prices.discount_per_unit) / prices.pack_size AS DECIMAL(20,4)) WHEN conversions.id IS NOT NULL THEN CAST((prices.quoted_price - prices.discount_per_unit) / (conversions.conversion_factor * prices.pack_size) AS DECIMAL(20,4)) ELSE NULL END AS normalized_unit_price'),
        DB::raw("CASE WHEN prices.unit_id = products.base_unit_id OR conversions.id IS NOT NULL THEN 'NORMALIZED' ELSE 'UNIT_CONVERSION_REQUIRED' END AS normalization_state"),
        ]);
    }
    public function storeObservation(string $workspaceId,string $businessId,string $productId,string $userId,array $data,string $fingerprint,string $observedAt,string $price,string $quantity,string $pack,string $discount): array
    {
        return DB::transaction(function() use($workspaceId,$businessId,$productId,$userId,$data,$fingerprint,$observedAt,$price,$quantity,$pack,$discount): array {
            $workspace=DB::table('workspaces')->where('id',$workspaceId)->where('status','ACTIVE')->lockForUpdate()->first();
            $this->rule($workspace!==null,'Workspace access denied.',403,'FORBIDDEN');
            $business=DB::table('businesses')->where('workspace_id',$workspaceId)->where('id',$businessId)->where('status','ACTIVE')->lockForUpdate()->first();
            $this->rule($business!==null,'Business not found.',404,'NOT_FOUND');
            $this->rule($data['currency']===$workspace->base_currency,'Price observations must use the workspace base currency until FX conversion is configured.',422,'VALIDATION_FAILED');
            $supplier=DB::table('suppliers')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$data['supplier_id'])->where('status','ACTIVE')->lockForUpdate()->first();
            $this->rule($supplier!==null,'Supplier not found.',404,'NOT_FOUND');
            $product=DB::table('products')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$productId)->where('status','ACTIVE')->lockForUpdate()->first();
            $this->rule($product!==null,'Product not found.',404,'NOT_FOUND');
            $unit=DB::table('units')->where('workspace_id',$workspaceId)->where('id',$data['unit_id'])->first();
            $base=DB::table('units')->where('workspace_id',$workspaceId)->where('id',$product->base_unit_id)->first();
            $this->rule($unit!==null && $base!==null && $base->dimension_key===$unit->dimension_key,'The quoted unit must match the product measurement dimension and belong to this workspace.',422,'VALIDATION_FAILED');
            $discountCheck=DB::selectOne('SELECT CAST(? AS DECIMAL(20,4)) >= CAST(? AS DECIMAL(20,4)) AS invalid_discount',[$discount,$price]);
            $this->rule((int)($discountCheck->invalid_discount??0)===0,'Per-unit discount must be lower than the quoted unit price.',422,'VALIDATION_FAILED');
            if(($data['source_file_id']??null)!==null){
                $file=DB::table('workspace_files')->where('workspace_id',$workspaceId)->where('id',$data['source_file_id'])->where('status','AVAILABLE')->lockForUpdate()->first();
                $this->rule($file!==null && ($file->business_id===null || $file->business_id===$businessId),'Source file not found.',404,'NOT_FOUND');
                $this->rule(strtolower((string)$file->mime_type)==='text/csv'||str_ends_with(strtolower((string)$file->original_name),'.csv'),'Supplier price evidence must be a CSV source file.',422,'VALIDATION_FAILED');
                $this->rule(($data['source_row_number']??null)!==null,'A source row number is required when a CSV file is attached.',422,'VALIDATION_FAILED');
            } else $this->rule(($data['source_row_number']??null)===null,'A source row number requires a source file.',422,'VALIDATION_FAILED');
            $existing=DB::table('supplier_product_prices')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('request_fingerprint',$fingerprint)->first();
            if($existing!==null)return ['id'=>(string)$existing->id,'duplicate'=>true];
            $id=(string)Str::uuid();
            DB::table('supplier_product_prices')->insert([
                'id'=>$id,'workspace_id'=>$workspaceId,'business_id'=>$businessId,'supplier_id'=>$data['supplier_id'],
                'product_id'=>$productId,'unit_id'=>$data['unit_id'],'quoted_price'=>$price,'quantity'=>$quantity,
                'pack_size'=>$pack,'discount_per_unit'=>$discount,'request_fingerprint'=>$fingerprint,'currency'=>$data['currency'],
                'tax_inclusive'=>(bool)$data['tax_inclusive'],'source_file_id'=>$data['source_file_id']??null,
                'source_row_number'=>$data['source_row_number']??null,'observed_at'=>$observedAt,
                'source_type'=>($data['source_file_id']??null)!==null?'CSV_REVIEWED':'MANUAL','status'=>'CONFIRMED',
                'confirmed_by_user_id'=>$userId,'confirmed_at'=>now(),'created_at'=>now(),
            ]);
            $this->audit->record('SUPPLIER_PRICE_OBSERVED',$workspaceId,$userId,['price_observation_id'=>$id,'business_id'=>$businessId,'product_id'=>$productId,'supplier_id'=>$data['supplier_id'],'source_file_id'=>$data['source_file_id']??null,'source_row_number'=>$data['source_row_number']??null]);
            return ['id'=>$id,'duplicate'=>false];
        },3);
    }
    private function rule(bool $ok,string $message,int $status,string $code):void { if(!$ok)throw new DomainRuleViolation($message,$status,$code); }
}
