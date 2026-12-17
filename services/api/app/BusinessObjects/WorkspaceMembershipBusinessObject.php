<?php
namespace App\BusinessObjects;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
final class WorkspaceMembershipBusinessObject {
 public function __construct(private readonly TableBusinessObjectRegistry $tables) {}
 private function emailHash(string $email): string { $key=(string)config('identity.email_lookup_key'); abort_if(strlen($key)<32,500,'Identity lookup key is not configured.'); return hash_hmac('sha256',mb_strtolower(trim($email)),$key); }
 public function members(string $workspaceId): Collection {
  $members=$this->tables->get('workspace_memberships')->query(['workspace_id'=>$workspaceId,'status'=>'ACTIVE'],[],[],2000)->whereNull('revoked_at');
  $users=$this->tables->get('users');
  return $members->map(function($m)use($users){$u=$users->find(['id'=>$m->user_id],['id'=>$m->user_id]); if(!$u)return null; return (object)['user_id'=>$m->user_id,'role_key'=>$m->role_key,'status'=>$m->status,'created_at'=>$m->created_at,'display_name'=>$u->display_name];})->filter()->sortBy('display_name')->values();
 }
 public function invite(string $workspaceId,string $actorId,string $email,string $role,\App\Services\AuditLogger $audit): array {
  $email=mb_strtolower(trim($email)); $hash=$this->emailHash($email); $token=Str::random(64); $id=(string)Str::uuid(); $expires=now()->addDays(7);
  $table=$this->tables->get('workspace_invitations');
  $table->transaction(function()use($table,$workspaceId,$actorId,$email,$hash,$role,$token,$id,$expires,$audit):void {
   if($table->query(['workspace_id'=>$workspaceId,'invited_email_lookup_hash'=>$hash,'status'=>'PENDING'],[['expires_at','>',now()]],[],1)->isNotEmpty()) throw ValidationException::withMessages(['email'=>'A pending invitation already exists for this address.']);
   $table->create(['id'=>$id,'workspace_id'=>$workspaceId,'invited_by_user_id'=>$actorId,'invited_email_lookup_hash'=>$hash,'invited_email_ciphertext'=>Crypt::encryptString($email),'role_key'=>$role,'token_hash'=>hash('sha256',$token),'status'=>'PENDING','expires_at'=>$expires,'created_at'=>now()]);
   $audit->record('WORKSPACE_INVITATION_CREATED',$workspaceId,$actorId,['invitation_id'=>$id,'role_key'=>$role]);
  });
  return ['invitation_id'=>$id,'role_key'=>$role,'expires_at'=>$expires,'invitation_token'=>$token,'email'=>$email];
 }
 public function accept(string $token,string $userId,string $email,\App\Services\AuditLogger $audit): array {
  $invitations=$this->tables->get('workspace_invitations'); $members=$this->tables->get('workspace_memberships'); $hash=hash('sha256',$token); $invite=null;
  $invitations->transaction(function()use($invitations,$members,$hash,$userId,$email,$audit,&$invite):void {
   $matches=$invitations->query(['token_hash'=>$hash,'status'=>'PENDING'],[['expires_at','>',now()]],[],1)->whereNull('revoked_at');
   $invite=$matches->first();
   if(!$invite||!hash_equals($invite->invited_email_lookup_hash,$this->emailHash($email))) throw ValidationException::withMessages(['invitation_token'=>'This invitation is invalid, expired or belongs to another account.']);
   $membership=$members->find(['workspace_id'=>$invite->workspace_id],['user_id'=>$userId]);
   if($membership) $members->update(['workspace_id'=>$invite->workspace_id],['user_id'=>$userId],['role_key'=>$invite->role_key,'status'=>'ACTIVE','revoked_at'=>null]);
   else $members->create(['id'=>(string)Str::uuid(),'workspace_id'=>$invite->workspace_id,'user_id'=>$userId,'role_key'=>$invite->role_key,'status'=>'ACTIVE','created_at'=>now()]);
   $changed=$invitations->update(['workspace_id'=>$invite->workspace_id],['id'=>$invite->id,'status'=>'PENDING'],['status'=>'ACCEPTED','accepted_by_user_id'=>$userId,'accepted_at'=>now()]);
   if($changed!==1) throw ValidationException::withMessages(['invitation_token'=>'This invitation has already been used.']);
   $audit->record('WORKSPACE_INVITATION_ACCEPTED',$invite->workspace_id,$userId,['invitation_id'=>$invite->id]);
  });
  return ['workspace_id'=>$invite->workspace_id,'role_key'=>$invite->role_key];
 }
 public function changeRole(string $workspaceId,string $targetId,string $role,string $actorId,\App\Services\AuditLogger $audit): void {
  $table=$this->tables->get('workspace_memberships'); $target=$table->find(['workspace_id'=>$workspaceId,'status'=>'ACTIVE'],['user_id'=>$targetId]); abort_unless($target&&!$target->revoked_at,404); abort_if($target->role_key==='OWNER',409,'Workspace ownership cannot be changed through member role management.');
  $table->transaction(function()use($table,$workspaceId,$targetId,$role,$actorId,$audit):void{$table->update(['workspace_id'=>$workspaceId],['user_id'=>$targetId],['role_key'=>$role]);$audit->record('WORKSPACE_MEMBER_ROLE_CHANGED',$workspaceId,$actorId,['member_user_id'=>$targetId,'role_key'=>$role]);});
 }
 public function revokeMember(string $workspaceId,string $targetId,string $actorId,\App\Services\AuditLogger $audit): void {
  $members=$this->tables->get('workspace_memberships'); $target=$members->find(['workspace_id'=>$workspaceId,'status'=>'ACTIVE'],['user_id'=>$targetId]); abort_unless($target&&!$target->revoked_at,404); abort_if($target->role_key==='OWNER',409,'Workspace owner must transfer ownership before leaving.');
  $business=$this->tables->get('workspace_business_access'); $branch=$this->tables->get('workspace_branch_access');
  $members->transaction(function()use($members,$business,$branch,$workspaceId,$targetId,$actorId,$audit):void{$members->update(['workspace_id'=>$workspaceId],['user_id'=>$targetId],['status'=>'REVOKED','revoked_at'=>now()]);$business->delete(['workspace_id'=>$workspaceId,'user_id'=>$targetId],['user_id'=>$targetId]);$branch->delete(['workspace_id'=>$workspaceId,'user_id'=>$targetId],['user_id'=>$targetId]);$audit->record('WORKSPACE_MEMBER_REVOKED',$workspaceId,$actorId,['member_user_id'=>$targetId]);});
 }
 public function revokeInvitation(string $workspaceId,string $invitationId,string $actorId,\App\Services\AuditLogger $audit): bool {
  $table=$this->tables->get('workspace_invitations'); $changed=$table->update(['workspace_id'=>$workspaceId],['id'=>$invitationId,'status'=>'PENDING'],['status'=>'REVOKED','revoked_at'=>now()]);
  if($changed)$audit->record('WORKSPACE_INVITATION_REVOKED',$workspaceId,$actorId,['invitation_id'=>$invitationId]); return (bool)$changed;
 }
}