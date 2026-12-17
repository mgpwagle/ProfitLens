<?php
namespace App\BusinessObjects;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
final class PlatformBusinessObject {
 public function __construct(private readonly TableBusinessObjectRegistry $tables) {}
 public function createWorkspace(string $userId,array $data,\App\Services\AuditLogger $audit): array {
  $id=(string)Str::uuid(); $workspaces=$this->tables->get('workspaces'); $memberships=$this->tables->get('workspace_memberships');
  $workspaces->transaction(function() use($workspaces,$memberships,$id,$userId,$data,$audit):void {
   $workspaces->create(['id'=>$id,'name'=>trim($data['name']),'status'=>'ACTIVE','base_currency'=>$data['base_currency'],'created_at'=>now(),'updated_at'=>now()]);
   $memberships->create(['id'=>(string)Str::uuid(),'workspace_id'=>$id,'user_id'=>$userId,'role_key'=>'OWNER','status'=>'ACTIVE','created_at'=>now()]);
   $audit->record('WORKSPACE_CREATED',$id,$userId);
  });
  return ['workspace_id'=>$id,'name'=>trim($data['name']),'base_currency'=>$data['base_currency'],'role'=>'OWNER'];
 }
 public function createBusiness(string $workspaceId,string $userId,array $data,\App\Services\AuditLogger $audit): array {
  $businesses=$this->tables->get('businesses'); $workspaces=$this->tables->get('workspaces'); $id=(string)Str::uuid(); $code=strtoupper(trim($data['business_code'])); $name=trim($data['legal_name']);
  $businesses->transaction(function() use($businesses,$workspaces,$workspaceId,$userId,$data,$audit,$id,$code,$name):void {
   if($workspaces->find(['id'=>$workspaceId,'status'=>'ACTIVE'],['id'=>$workspaceId])===null) abort(403,'Workspace access denied.');
   if($businesses->query(['workspace_id'=>$workspaceId],[['business_code','=',$code]],[],1)->isNotEmpty()) throw ValidationException::withMessages(['business_code'=>'This business code is already in use in this workspace.']);
   $businesses->create(['id'=>$id,'workspace_id'=>$workspaceId,'business_code'=>$code,'legal_name'=>$name,'timezone_name'=>$data['timezone_name'],'status'=>'ACTIVE','created_at'=>now()]);
   $audit->record('BUSINESS_CREATED',$workspaceId,$userId,['business_id'=>$id,'business_code'=>$code]);
  });
  return ['id'=>$id,'business_code'=>$code,'legal_name'=>$name,'timezone_name'=>$data['timezone_name'],'status'=>'ACTIVE'];
 }
 public function listBusinesses(string $workspaceId,bool $restricted,string $userId): \Illuminate\Support\Collection {
  $businesses=$this->tables->get('businesses')->query(['workspace_id'=>$workspaceId],[],[['legal_name','asc']],1000);
  if(!$restricted) return $businesses->map(fn($r)=>(object)array_intersect_key((array)$r,array_flip(['id','business_code','legal_name','timezone_name','status'])));
  $allowed=$this->tables->get('workspace_business_access')->query(['workspace_id'=>$workspaceId,'user_id'=>$userId],[],[],2000)->pluck('business_id')->all();
  return $businesses->whereIn('id',$allowed)->map(fn($r)=>(object)array_intersect_key((array)$r,array_flip(['id','business_code','legal_name','timezone_name','status'])))->values();
 }
 public function listBranches(string $workspaceId,string $userId,?string $businessId=null): \Illuminate\Support\Collection {
  $access=$this->tables->get('workspace_branch_access')->query(['workspace_id'=>$workspaceId,'user_id'=>$userId],[],[],2000)->pluck('branch_id')->all();
  $filters=[['status','=','ACTIVE']]; if($businessId!==null) $filters[]=['business_id','=',$businessId];
  return $this->tables->get('branches')->query(['workspace_id'=>$workspaceId],$filters,[['name','asc']],2000)->whereIn('id',$access)->map(fn($r)=>(object)array_intersect_key((array)$r,array_flip(['id','business_id','branch_code','name','status'])))->values();
 }
 public function createBranch(string $workspaceId,string $userId,array $data,\App\Services\AuditLogger $audit): array {
  $branches=$this->tables->get('branches'); $businesses=$this->tables->get('businesses'); $businessAccess=$this->tables->get('workspace_business_access'); $branchAccess=$this->tables->get('workspace_branch_access');
  $id=(string)Str::uuid(); $code=strtoupper(trim($data['branch_code'])); $name=trim($data['name']);
  $branches->transaction(function() use($branches,$businesses,$businessAccess,$branchAccess,$workspaceId,$userId,$data,$audit,$id,$code,$name):void {
   if($businesses->find(['workspace_id'=>$workspaceId,'status'=>'ACTIVE'],['id'=>$data['business_id']])===null) throw ValidationException::withMessages(['business_id'=>'The selected business is not available in this workspace.']);
   if($branches->query(['workspace_id'=>$workspaceId,'business_id'=>$data['business_id']],[['branch_code','=',$code]],[],1)->isNotEmpty()) throw ValidationException::withMessages(['branch_code'=>'This branch code is already in use for this business.']);
   $branches->create(['id'=>$id,'workspace_id'=>$workspaceId,'business_id'=>$data['business_id'],'branch_code'=>$code,'name'=>$name,'status'=>'ACTIVE','created_at'=>now()]);
   $businessAccess->upsert(['workspace_id'=>$workspaceId,'user_id'=>$userId,'business_id'=>$data['business_id']],['created_at'=>now()]);
   $branchAccess->upsert(['workspace_id'=>$workspaceId,'user_id'=>$userId,'business_id'=>$data['business_id'],'branch_id'=>$id],['created_at'=>now()]);
   $audit->record('BRANCH_CREATED',$workspaceId,$userId,['business_id'=>$data['business_id'],'branch_id'=>$id,'branch_code'=>$code]);
  });
  return ['id'=>$id,'business_id'=>$data['business_id'],'branch_code'=>$code,'name'=>$name,'status'=>'ACTIVE'];
 }
 public function listUnits(string $workspaceId): \Illuminate\Support\Collection {
  return $this->tables->get('units')->query(['workspace_id'=>$workspaceId],[],[['unit_code','asc']],500)->map(fn($row)=>(object)array_intersect_key((array)$row,array_flip(['id','unit_code','display_name','dimension_key'])));
 }
 public function createUnit(string $workspaceId,string $userId,array $data,\App\Services\AuditLogger $audit): array {
  $units=$this->tables->get('units'); $workspaces=$this->tables->get('workspaces'); $id=(string)Str::uuid();
  $units->transaction(function() use($units,$workspaces,$workspaceId,$userId,$data,$audit,$id):void {
   $workspace=$workspaces->find(['id'=>$workspaceId,'status'=>'ACTIVE'],['id'=>$workspaceId]);
   if($workspace===null) abort(403,'Workspace access denied.');
   if($units->query(['workspace_id'=>$workspaceId],[['unit_code','=',$data['unit_code']]],[],1)->isNotEmpty()) throw ValidationException::withMessages(['unit_code'=>'This unit code is already in use in this workspace.']);
   $units->create(['id'=>$id,'workspace_id'=>$workspaceId,'unit_code'=>$data['unit_code'],'display_name'=>trim($data['display_name']),'dimension_key'=>$data['dimension_key'],'created_by_user_id'=>$userId,'created_at'=>now()]);
   $audit->record('UNIT_CREATED',$workspaceId,$userId,['unit_id'=>$id,'unit_code'=>$data['unit_code'],'dimension_key'=>$data['dimension_key']]);
  });
  return ['id'=>$id,'unit_code'=>$data['unit_code'],'display_name'=>trim($data['display_name']),'dimension_key'=>$data['dimension_key']];
 }
}