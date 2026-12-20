<?php
namespace App\BusinessObjects;
use App\Domain\Exceptions\DomainRuleViolation;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
final class ProductBusinessObject {
 public function __construct(private readonly TableBusinessObjectRegistry $tables) {}
 public function listForWorkspace(string $workspaceId,int $perPage=50): Collection { return $this->tables->get('products')->list(['workspace_id'=>$workspaceId],$perPage); }
 public function getForWorkspace(string $productId,string $workspaceId): ?object { return $this->tables->get('products')->find(['workspace_id'=>$workspaceId],['id'=>$productId]); }
 public function listForBusiness(string $workspaceId,string $businessId): Collection { $this->assertBusiness($workspaceId,$businessId); return $this->tables->get('products')->list(['workspace_id'=>$workspaceId,'business_id'=>$businessId]); }
 public function create(array $attributes): bool { return $this->tables->get('products')->create($attributes); }
 public function update(string $productId,string $workspaceId,array $attributes): int { return $this->tables->get('products')->update(['workspace_id'=>$workspaceId],['id'=>$productId],$attributes); }
 private function requireDomain(bool $condition, string $message, int $status, string $code): void { if (! $condition) throw new DomainRuleViolation($message, $status, $code); }
 private function assertBusiness(string $workspaceId,string $businessId): void { $this->requireDomain($this->tables->get('businesses')->find(['workspace_id'=>$workspaceId,'status'=>'ACTIVE'],['id'=>$businessId])!==null,'Business not found.',404,'NOT_FOUND'); }
 public function createProduct(string $workspaceId,string $businessId,string $userId,array $data,\App\Services\AuditLogger $audit): array {
  $this->assertBusiness($workspaceId,$businessId); $products=$this->tables->get('products'); $units=$this->tables->get('units'); $id=(string)Str::uuid();
  $name=trim($data['name']); $normalized=mb_strtolower(preg_replace('/\s+/u',' ',$name)??$name);
  $products->transaction(function() use($workspaceId,$businessId,$userId,$data,$audit,$products,$units,$id,$name,$normalized):void {
   if($units->find(['workspace_id'=>$workspaceId],['id'=>$data['base_unit_id']])===null) throw new DomainRuleViolation('The base unit is not available in this workspace.',422,'VALIDATION_FAILED');
   if($data['sku']!==null && $products->query(['workspace_id'=>$workspaceId,'business_id'=>$businessId],[['sku','=',$data['sku']]],[],1)->isNotEmpty()) throw ValidationException::withMessages(['sku'=>'This SKU is already in use in this business.']);
   $products->create(['id'=>$id,'workspace_id'=>$workspaceId,'business_id'=>$businessId,'sku'=>$data['sku'],'name'=>$name,'normalized_name'=>$normalized,'base_unit_id'=>$data['base_unit_id'],'status'=>'ACTIVE','created_by_user_id'=>$userId,'created_at'=>now(),'updated_at'=>now()]);
   $audit->record('PRODUCT_CREATED',$workspaceId,$userId,['product_id'=>$id,'business_id'=>$businessId,'sku'=>$data['sku']]);
  });
  return ['id'=>$id,'sku'=>$data['sku'],'name'=>$name,'normalized_name'=>$normalized,'base_unit_id'=>$data['base_unit_id'],'status'=>'ACTIVE'];
 }
 public function categories(string $workspaceId,string $businessId): Collection {
  $this->assertBusiness($workspaceId,$businessId);
  return $this->tables->get('product_categories')->query(['workspace_id'=>$workspaceId,'business_id'=>$businessId],[],[['name','asc']],1000)->map(fn($r)=>(object)['id'=>$r->id,'name'=>$r->name]);
 }
 public function createCategory(string $workspaceId,string $businessId,string $userId,string $name,\App\Services\AuditLogger $audit): array {
  $this->assertBusiness($workspaceId,$businessId); $name=trim($name); $normalized=mb_strtolower(preg_replace('/\s+/u',' ',$name)??$name); $id=(string)Str::uuid(); $table=$this->tables->get('product_categories');
  try { $table->create(['id'=>$id,'workspace_id'=>$workspaceId,'business_id'=>$businessId,'name'=>$name,'normalized_name'=>$normalized,'created_by_user_id'=>$userId,'created_at'=>now(),'updated_at'=>now()]); }
  catch(\Illuminate\Database\QueryException $e) { if($e->getCode()==='23000'||str_contains(strtolower($e->getMessage()),'duplicate')||str_contains(strtolower($e->getMessage()),'unique constraint')) throw ValidationException::withMessages(['name'=>'A category with this name already exists.']); throw $e; }
  $audit->record('PRODUCT_CATEGORY_CREATED',$workspaceId,$userId,['business_id'=>$businessId,'category_id'=>$id]); return ['id'=>$id,'name'=>$name];
 }
 public function assignCategory(string $workspaceId,string $businessId,string $productId,?string $categoryId,string $userId,\App\Services\AuditLogger $audit): array {
  $this->assertBusiness($workspaceId,$businessId); if($categoryId!==null) $this->requireDomain($this->tables->get('product_categories')->find(['workspace_id'=>$workspaceId,'business_id'=>$businessId],['id'=>$categoryId])!==null,'The category is not available in this business.',422,'VALIDATION_FAILED'); $products=$this->tables->get('products'); $this->requireDomain($products->find(['workspace_id'=>$workspaceId,'business_id'=>$businessId],['id'=>$productId])!==null,'Product not found.',404,'NOT_FOUND');
  $products->update(['workspace_id'=>$workspaceId,'business_id'=>$businessId],['id'=>$productId],['category_id'=>$categoryId,'updated_at'=>now()]);
  $audit->record('PRODUCT_CATEGORY_ASSIGNED',$workspaceId,$userId,['business_id'=>$businessId,'product_id'=>$productId,'category_id'=>$categoryId]); return ['product_id'=>$productId,'category_id'=>$categoryId];
 }
 public function unitConversions(string $workspaceId,string $businessId,string $productId): Collection {
  $this->assertBusiness($workspaceId,$businessId); $this->requireDomain($this->tables->get('products')->find(['workspace_id'=>$workspaceId,'business_id'=>$businessId],['id'=>$productId])!==null,'Product not found.',404,'NOT_FOUND');
  $units=$this->tables->get('units')->list(['workspace_id'=>$workspaceId],2000)->keyBy('id');
  return $this->tables->get('product_unit_conversions')->query(['workspace_id'=>$workspaceId,'business_id'=>$businessId,'product_id'=>$productId,'status'=>'CONFIRMED'],[],[['created_at','asc']],1000)->map(function($r)use($units){$from=$units->get($r->from_unit_id);$to=$units->get($r->to_unit_id);return (object)['id'=>$r->id,'from_unit_id'=>$r->from_unit_id,'to_unit_id'=>$r->to_unit_id,'conversion_factor'=>$r->conversion_factor,'from_unit_code'=>$from->unit_code??null,'to_unit_code'=>$to->unit_code??null,'confirmed_at'=>$r->confirmed_at];});
 }
 public function createUnitConversion(string $workspaceId,string $businessId,string $productId,string $userId,array $data,\App\Services\AuditLogger $audit): array {
  $this->assertBusiness($workspaceId,$businessId); $units=$this->tables->get('units'); $conversions=$this->tables->get('product_unit_conversions'); $id=(string)Str::uuid();
  $conversions->transaction(function()use($workspaceId,$businessId,$productId,$userId,$data,$audit,$units,$conversions,$id):void{
   $this->requireDomain($this->tables->get('products')->find(['workspace_id'=>$workspaceId,'business_id'=>$businessId],['id'=>$productId])!==null,'Product not found.',404,'NOT_FOUND');
   $found=$units->list(['workspace_id'=>$workspaceId],2000)->whereIn('id',[$data['from_unit_id'],$data['to_unit_id']])->keyBy('id');
   $this->requireDomain($found->count()===2,'Both units must belong to this workspace.',422,'VALIDATION_FAILED');
   $this->requireDomain($found[$data['from_unit_id']]->dimension_key===$found[$data['to_unit_id']]->dimension_key,'Units must have the same measurement dimension.',422,'VALIDATION_FAILED');
   if($conversions->query(['workspace_id'=>$workspaceId,'business_id'=>$businessId,'product_id'=>$productId,'from_unit_id'=>$data['from_unit_id'],'to_unit_id'=>$data['to_unit_id'],'status'=>'CONFIRMED'],[],[],1)->isNotEmpty()) throw ValidationException::withMessages(['conversion_factor'=>'A confirmed conversion already exists. Revoke it before adding a replacement.']);
   $conversions->create(['id'=>$id,'workspace_id'=>$workspaceId,'business_id'=>$businessId,'product_id'=>$productId,'from_unit_id'=>$data['from_unit_id'],'to_unit_id'=>$data['to_unit_id'],'conversion_factor'=>(string)$data['conversion_factor'],'status'=>'CONFIRMED','confirmed_by_user_id'=>$userId,'confirmed_at'=>now(),'created_at'=>now()]);
   $audit->record('PRODUCT_UNIT_CONVERSION_CONFIRMED',$workspaceId,$userId,['conversion_id'=>$id,'product_id'=>$productId,'business_id'=>$businessId]);
  });
  return ['id'=>$id,'from_unit_id'=>$data['from_unit_id'],'to_unit_id'=>$data['to_unit_id'],'conversion_factor'=>(string)$data['conversion_factor'],'status'=>'CONFIRMED'];
 }
 public function revokeUnitConversion(string $workspaceId,string $businessId,string $productId,string $conversionId,string $userId,\App\Services\AuditLogger $audit): array {
  $table=$this->tables->get('product_unit_conversions'); $table->transaction(function()use($workspaceId,$businessId,$productId,$conversionId,$userId,$audit,$table):void{
   $this->assertBusiness($workspaceId,$businessId); $row=$table->find(['workspace_id'=>$workspaceId,'business_id'=>$businessId,'product_id'=>$productId,'status'=>'CONFIRMED'],['id'=>$conversionId]); $this->requireDomain($row!==null,'Unit conversion not found.',404,'NOT_FOUND');
   $table->update(['workspace_id'=>$workspaceId,'business_id'=>$businessId],['id'=>$conversionId,'status'=>'CONFIRMED'],['status'=>'REVOKED','revoked_by_user_id'=>$userId,'revoked_at'=>now()]);
   $audit->record('PRODUCT_UNIT_CONVERSION_REVOKED',$workspaceId,$userId,['conversion_id'=>$conversionId,'product_id'=>$productId,'business_id'=>$businessId]);
  }); return ['id'=>$conversionId,'status'=>'REVOKED'];
 }
 public function addAlias(string $workspaceId,string $businessId,string $productId,string $userId,string $alias,\App\Services\AuditLogger $audit): array {
  $this->assertBusiness($workspaceId,$businessId); $alias=trim($alias); $normalized=mb_strtolower(preg_replace('/\s+/u',' ',$alias)??$alias); $id=(string)Str::uuid(); $aliases=$this->tables->get('product_aliases');
  $aliases->transaction(function()use($workspaceId,$businessId,$productId,$userId,$alias,$normalized,$id,$aliases,$audit):void{
   $this->requireDomain($this->tables->get('products')->find(['workspace_id'=>$workspaceId,'business_id'=>$businessId],['id'=>$productId])!==null,'Product not found.',404,'NOT_FOUND');
   if($aliases->query(['workspace_id'=>$workspaceId,'business_id'=>$businessId],[['normalized_alias','=',$normalized]],[],1)->isNotEmpty()) throw ValidationException::withMessages(['alias'=>'This alias is already mapped in this business.']);
   $aliases->create(['id'=>$id,'workspace_id'=>$workspaceId,'business_id'=>$businessId,'product_id'=>$productId,'alias'=>$alias,'normalized_alias'=>$normalized,'source_type'=>'MANUAL','created_by_user_id'=>$userId,'created_at'=>now()]);
   $audit->record('PRODUCT_ALIAS_CREATED',$workspaceId,$userId,['alias_id'=>$id,'product_id'=>$productId,'business_id'=>$businessId]);
  }); return ['id'=>$id,'product_id'=>$productId,'alias'=>$alias,'normalized_alias'=>$normalized];
 }
}