<?php
namespace App\BusinessObjects;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
final class BusinessPartyBusinessObject {
 public function __construct(private readonly TableBusinessObjectRegistry $tables) {}
 public function list(string $kind,string $workspaceId,string $businessId): Collection {
  [$table,$code]=$this->definition($kind);
  $this->assertBusiness($workspaceId,$businessId);
  return $this->tables->get($table)->query(['workspace_id'=>$workspaceId,'business_id'=>$businessId,'status'=>'ACTIVE'],[],[['display_name','asc']],500)
   ->map(fn($row)=>(object)['id'=>$row->id,'display_name'=>$row->display_name,'status'=>$row->status,'code'=>$row->{$code}]);
 }
 public function create(string $kind,string $workspaceId,string $businessId,string $userId,array $data,\App\Services\AuditLogger $audit): array {
  [$table,$code,$event]=$this->definition($kind); $this->assertBusiness($workspaceId,$businessId);
  $id=(string)Str::uuid(); $value=strtoupper(trim($data['code'])); $name=trim($data['display_name']); $bo=$this->tables->get($table);
  $bo->transaction(function()use($bo,$workspaceId,$businessId,$userId,$id,$value,$name,$code,$event,$audit):void {
   $this->assertBusiness($workspaceId,$businessId);
   if($bo->query(['workspace_id'=>$workspaceId,'business_id'=>$businessId],[[$code,'=',$value]],[],1)->isNotEmpty())
    throw ValidationException::withMessages(['code'=>'This code is already in use in this business.']);
   $bo->create(['id'=>$id,'workspace_id'=>$workspaceId,'business_id'=>$businessId,$code=>$value,'display_name'=>$name,'status'=>'ACTIVE','created_by_user_id'=>$userId,'created_at'=>now()]);
   $audit->record($event,$workspaceId,$userId,['party_id'=>$id,'business_id'=>$businessId,'party_code'=>$value]);
  });
  return ['id'=>$id,'code'=>$value,'display_name'=>$name,'status'=>'ACTIVE'];
 }
 private function assertBusiness(string $workspaceId,string $businessId): void {
  abort_unless($this->tables->get('businesses')->find(['workspace_id'=>$workspaceId,'status'=>'ACTIVE'],['id'=>$businessId])!==null,404);
 }
 private function definition(string $kind): array {
  return match($kind) {
   'supplier'=>['suppliers','supplier_code','SUPPLIER_CREATED'],
   'customer'=>['customers','customer_code','CUSTOMER_CREATED'],
   default=>throw new \InvalidArgumentException('Unsupported business party type.')
  };
 }
}