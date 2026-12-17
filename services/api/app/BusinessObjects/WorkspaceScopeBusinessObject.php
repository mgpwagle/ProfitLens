<?php
namespace App\BusinessObjects;
use Illuminate\Validation\ValidationException;
final class WorkspaceScopeBusinessObject {
 public function __construct(private readonly TableBusinessObjectRegistry $tables) {}
 public function grantBusiness(string $workspaceId,string $memberId,string $businessId,string $actorId,\App\Services\AuditLogger $audit): void {
  $this->assertMember($workspaceId,$memberId); $this->assertBusiness($workspaceId,$businessId);
  $table=$this->tables->get('workspace_business_access');
  $table->transaction(function()use($table,$workspaceId,$memberId,$businessId,$actorId,$audit):void{
   $table->upsert(['workspace_id'=>$workspaceId,'user_id'=>$memberId,'business_id'=>$businessId],['created_at'=>now()]);
   $audit->record('WORKSPACE_BUSINESS_ACCESS_GRANTED',$workspaceId,$actorId,['member_user_id'=>$memberId,'business_id'=>$businessId]);
  });
 }
 public function revokeBusiness(string $workspaceId,string $memberId,string $businessId,string $actorId,\App\Services\AuditLogger $audit): void {
  $this->assertMember($workspaceId,$memberId); $this->assertBusiness($workspaceId,$businessId);
  $business=$this->tables->get('workspace_business_access'); $branch=$this->tables->get('workspace_branch_access');
  $business->transaction(function()use($business,$branch,$workspaceId,$memberId,$businessId,$actorId,$audit):void{
   $branch->delete(['workspace_id'=>$workspaceId,'user_id'=>$memberId,'business_id'=>$businessId],['business_id'=>$businessId]);
   $business->delete(['workspace_id'=>$workspaceId,'user_id'=>$memberId],['business_id'=>$businessId]);
   $audit->record('WORKSPACE_BUSINESS_ACCESS_REVOKED',$workspaceId,$actorId,['member_user_id'=>$memberId,'business_id'=>$businessId]);
  });
 }
 public function grantBranch(string $workspaceId,string $memberId,string $businessId,string $branchId,string $actorId,\App\Services\AuditLogger $audit): void {
  $this->assertMember($workspaceId,$memberId); $this->assertBusiness($workspaceId,$businessId);
  abort_unless($this->tables->get('branches')->find(['workspace_id'=>$workspaceId,'business_id'=>$businessId],['id'=>$branchId])!==null,404);
  $business=$this->tables->get('workspace_business_access'); $branch=$this->tables->get('workspace_branch_access');
  $business->transaction(function()use($business,$branch,$workspaceId,$memberId,$businessId,$branchId,$actorId,$audit):void{
   $business->upsert(['workspace_id'=>$workspaceId,'user_id'=>$memberId,'business_id'=>$businessId],['created_at'=>now()]);
   $branch->upsert(['workspace_id'=>$workspaceId,'user_id'=>$memberId,'business_id'=>$businessId,'branch_id'=>$branchId],['created_at'=>now()]);
   $audit->record('WORKSPACE_BRANCH_ACCESS_GRANTED',$workspaceId,$actorId,['member_user_id'=>$memberId,'business_id'=>$businessId,'branch_id'=>$branchId]);
  });
 }
 public function revokeBranch(string $workspaceId,string $memberId,string $businessId,string $branchId,string $actorId,\App\Services\AuditLogger $audit): void {
  $this->assertMember($workspaceId,$memberId); $this->assertBusiness($workspaceId,$businessId);
  abort_unless($this->tables->get('branches')->find(['workspace_id'=>$workspaceId,'business_id'=>$businessId],['id'=>$branchId])!==null,404);
  $table=$this->tables->get('workspace_branch_access');
  $table->transaction(function()use($table,$workspaceId,$memberId,$businessId,$branchId,$actorId,$audit):void{
   $table->delete(['workspace_id'=>$workspaceId,'user_id'=>$memberId,'business_id'=>$businessId],['branch_id'=>$branchId]);
   $audit->record('WORKSPACE_BRANCH_ACCESS_REVOKED',$workspaceId,$actorId,['member_user_id'=>$memberId,'business_id'=>$businessId,'branch_id'=>$branchId]);
  });
 }
 private function assertMember(string $workspaceId,string $userId): void {
  abort_unless($this->tables->get('workspace_memberships')->query(['workspace_id'=>$workspaceId,'user_id'=>$userId,'status'=>'ACTIVE'],[],[],1)->isNotEmpty(),404);
 }
 private function assertBusiness(string $workspaceId,string $businessId): void {
  abort_unless($this->tables->get('businesses')->find(['workspace_id'=>$workspaceId,'status'=>'ACTIVE'],['id'=>$businessId])!==null,404);
 }
}