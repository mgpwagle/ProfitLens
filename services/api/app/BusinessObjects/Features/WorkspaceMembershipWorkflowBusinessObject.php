<?php
namespace App\BusinessObjects\Features;
use App\BusinessObjects\WorkspaceMembershipBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Mail\AccountSecurityMail;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;
use Illuminate\Validation\Rule;
class WorkspaceMembershipWorkflowBusinessObject extends Controller {
 public function members(Request $request,WorkspaceMembershipBusinessObject $bo) { return response()->json(['data'=>$bo->members((string)$request->attributes->get('workspace_id'))]); }
 public function invite(Request $request,AuditLogger $audit,WorkspaceMembershipBusinessObject $bo) {
  $data=$request->validate(['email'=>['required','email:rfc','max:254'],'role_key'=>['required',Rule::in(['ADMIN','MANAGER','ACCOUNTANT','INVENTORY_OPERATOR','VIEWER'])]]);
  $result=$bo->invite((string)$request->attributes->get('workspace_id'),(string)$request->user()->id,$data['email'],$data['role_key'],$audit);
  $url=rtrim((string)config('app.url'),'/').'/invitations/accept?token='.$result['invitation_token'];
  try { Mail::to($result['email'])->queue(new AccountSecurityMail('You are invited to join a ProfitLens workspace',"You have been invited to join a ProfitLens workspace as {$data['role_key']}.\n\nAccept this invitation within 7 days:\n{$url}\n\nIf you were not expecting this invitation, you can ignore this email.")); }
  catch(Throwable $exception){Log::warning('Workspace invitation email delivery failed.',['invitation_id'=>$result['invitation_id'],'exception'=>class_basename($exception)]);}
  unset($result['email']); return response()->json(['data'=>$result],201);
 }
 public function acceptInvitation(Request $request,AuditLogger $audit,WorkspaceMembershipBusinessObject $bo) {
  $data=$request->validate(['invitation_token'=>['required','string','size:64']]); $user=$request->user();
  if(empty($user->email_verified_at)) throw ValidationException::withMessages(['invitation_token'=>'Verify your email address before accepting a workspace invitation.']);
  $accepted=$bo->accept($data['invitation_token'],(string)$user->id,$user->emailAddress(),$audit);
  return response()->json(['data'=>['accepted'=>true]+$accepted]);
 }
 public function changeRole(Request $request,string $userId,AuditLogger $audit,WorkspaceMembershipBusinessObject $bo) {
  $data=$request->validate(['role_key'=>['required',Rule::in(['ADMIN','MANAGER','ACCOUNTANT','INVENTORY_OPERATOR','VIEWER'])]]);
  $bo->changeRole((string)$request->attributes->get('workspace_id'),$userId,$data['role_key'],(string)$request->user()->id,$audit);
  return response()->json(['data'=>['user_id'=>$userId,'role_key'=>$data['role_key']]]);
 }
 public function revokeMember(Request $request,string $userId,AuditLogger $audit,WorkspaceMembershipBusinessObject $bo) {
  $bo->revokeMember((string)$request->attributes->get('workspace_id'),$userId,(string)$request->user()->id,$audit); return response()->noContent();
 }
 public function revokeInvitation(Request $request,string $invitationId,AuditLogger $audit,WorkspaceMembershipBusinessObject $bo) {
  $changed=$bo->revokeInvitation((string)$request->attributes->get('workspace_id'),$invitationId,(string)$request->user()->id,$audit);
  return response()->json(['data'=>['revoked'=>$changed]]);
 }
}