<?php
namespace App\BusinessObjects\Features;
use App\BusinessObjects\PlatformBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
class BranchWorkflowBusinessObject extends Controller {
 public function index(Request $request,PlatformBusinessObject $bo) {
  return response()->json(['data'=>$bo->listBranches((string)$request->attributes->get('workspace_id'),(string)$request->user()->id,$request->filled('business_id')?$request->string('business_id')->toString():null)]);
 }
 public function store(Request $request,PlatformBusinessObject $bo,WorkspaceBusinessAccess $access,AuditLogger $audit) {
  $workspaceId=(string)$request->attributes->get('workspace_id'); $membership=$request->attributes->get('workspace_membership');
  $data=$request->validate(['business_id'=>['required','uuid'],'branch_code'=>['required','string','min:2','max:40','regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/'],'name'=>['required','string','min:2','max:160']]);
  $role=strtoupper((string)$membership->role_key);
  if(!in_array($role,['OWNER','ADMIN'],true)&&!$access->allows($workspaceId,(string)$request->user()->id,$role,$data['business_id'])) abort(404,'Business not found.');
  return response()->json(['data'=>$bo->createBranch($workspaceId,(string)$request->user()->id,$data,$audit)],201);
 }
}