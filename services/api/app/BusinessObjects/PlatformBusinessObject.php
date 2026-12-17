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
 public function listUnits(string $workspaceId): \Illuminate\Support\Collection {
  return $this->tables->get('units')->query(['workspace_id'=>$workspaceId],[],[['unit_code','asc']],500)->map(fn($row)=>(object)array_intersect_key((array)$row,array_flip(['id','unit_code','display_name','dimension_key'])));
 }
 public function createUnit(string $workspaceId,string $userId,array $data,\App\Services\AuditLogger $audit): array {
  $units=$this->tables->get('units'); $workspaces=$this->tables->get('workspaces'); $id=(string)Str::uuid();
  $units->transaction(function() use($units,$workspaces,$workspaceId,$userId,$data,$audit,$id):void {
   $workspace=$workspaces->find(['id'=>$workspaceId,'status'=>'ACTIVE'],['id']);
   if($workspace===null) abort(403,'Workspace access denied.');
   if($units->query(['workspace_id'=>$workspaceId],[['unit_code','=',$data['unit_code']]],[],1)->isNotEmpty()) throw ValidationException::withMessages(['unit_code'=>'This unit code is already in use in this workspace.']);
   $units->create(['id'=>$id,'workspace_id'=>$workspaceId,'unit_code'=>$data['unit_code'],'display_name'=>trim($data['display_name']),'dimension_key'=>$data['dimension_key'],'created_by_user_id'=>$userId,'created_at'=>now()]);
   $audit->record('UNIT_CREATED',$workspaceId,$userId,['unit_id'=>$id,'unit_code'=>$data['unit_code'],'dimension_key'=>$data['dimension_key']]);
  });
  return ['id'=>$id,'unit_code'=>$data['unit_code'],'display_name'=>trim($data['display_name']),'dimension_key'=>$data['dimension_key']];
 }
}