<?php
namespace App\Http\Controllers\Api\V1;
use App\BusinessObjects\WorkspaceScopeBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
class WorkspaceScopeController extends Controller {
 public function grantBusinessAccess(Request $request,string $userId,WorkspaceScopeBusinessObject $bo,AuditLogger $audit) {
  $workspaceId=(string)$request->attributes->get('workspace_id'); $data=$request->validate(['business_id'=>['required','uuid']]);
  $bo->grantBusiness($workspaceId,$userId,$data['business_id'],(string)$request->user()->id,$audit);
  return response()->json(['data'=>['user_id'=>$userId,'business_id'=>$data['business_id'],'granted'=>true]],201);
 }
 public function revokeBusinessAccess(Request $request,string $userId,WorkspaceScopeBusinessObject $bo,AuditLogger $audit) {
  $workspaceId=(string)$request->attributes->get('workspace_id'); $data=$request->validate(['business_id'=>['required','uuid']]);
  $bo->revokeBusiness($workspaceId,$userId,$data['business_id'],(string)$request->user()->id,$audit);
  return response()->noContent();
 }
 public function grantBranchAccess(Request $request,string $userId,WorkspaceScopeBusinessObject $bo,AuditLogger $audit) {
  $workspaceId=(string)$request->attributes->get('workspace_id'); $data=$request->validate(['business_id'=>['required','uuid'],'branch_id'=>['required','uuid']]);
  $bo->grantBranch($workspaceId,$userId,$data['business_id'],$data['branch_id'],(string)$request->user()->id,$audit);
  return response()->json(['data'=>['user_id'=>$userId,'business_id'=>$data['business_id'],'branch_id'=>$data['branch_id'],'granted'=>true]],201);
 }
 public function revokeBranchAccess(Request $request,string $userId,WorkspaceScopeBusinessObject $bo,AuditLogger $audit) {
  $workspaceId=(string)$request->attributes->get('workspace_id'); $data=$request->validate(['business_id'=>['required','uuid'],'branch_id'=>['required','uuid']]);
  $bo->revokeBranch($workspaceId,$userId,$data['business_id'],$data['branch_id'],(string)$request->user()->id,$audit);
  return response()->noContent();
 }
}