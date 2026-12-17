<?php
namespace App\\Http\\Controllers\\Api\\V1;
use App\\BusinessObjects\\PlatformBusinessObject;
use App\\Http\\Controllers\\Controller;
use App\\Services\\AuditLogger;
use Illuminate\\Http\\Request;
use Illuminate\\Validation\\Rule;
class BusinessController extends Controller {
 public function store(Request $request,PlatformBusinessObject $bo,AuditLogger $audit) {
  $workspaceId=(string)$request->attributes->get('workspace_id');
  $request->merge(['business_code'=>strtoupper(trim((string)$request->input('business_code')))]);
  $data=$request->validate(['business_code'=>['required','string','min:2','max:40','regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/',Rule::unique('businesses','business_code')->where('workspace_id',$workspaceId)],'legal_name'=>['required','string','min:2','max:200'],'timezone_name'=>['required','string','timezone']]);
  return response()->json(['data'=>$bo->createBusiness($workspaceId,(string)$request->user()->id,$data,$audit)],201);
 }
 public function index(Request $request,PlatformBusinessObject $bo) {
  $workspaceId=(string)$request->attributes->get('workspace_id'); $membership=$request->attributes->get('workspace_membership');
  $restricted=!in_array(strtoupper((string)$membership->role_key),['OWNER','ADMIN'],true);
  return response()->json(['data'=>$bo->listBusinesses($workspaceId,$restricted,(string)$request->user()->id)]);
 }
}