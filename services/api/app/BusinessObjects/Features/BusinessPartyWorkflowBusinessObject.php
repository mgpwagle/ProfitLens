<?php
namespace App\BusinessObjects\Features;
use App\BusinessObjects\BusinessPartyBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
class BusinessPartyWorkflowBusinessObject extends Controller {
 private function authorizeBusiness(Request $request,string $businessId,WorkspaceBusinessAccess $access): string {
  $workspaceId=(string)$request->attributes->get('workspace_id'); $membership=$request->attributes->get('workspace_membership');
  abort_unless($access->allows($workspaceId,(string)$request->user()->id,(string)$membership->role_key,$businessId),404);
  return $workspaceId;
 }
 public function suppliers(Request $request,string $businessId,WorkspaceBusinessAccess $access,BusinessPartyBusinessObject $bo) {
  $workspaceId=$this->authorizeBusiness($request,$businessId,$access);
  return response()->json(['data'=>$bo->list('supplier',$workspaceId,$businessId)]);
 }
 public function storeSupplier(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit,BusinessPartyBusinessObject $bo) {
  return $this->storeParty($request,$businessId,$access,$audit,$bo,'supplier');
 }
 public function customers(Request $request,string $businessId,WorkspaceBusinessAccess $access,BusinessPartyBusinessObject $bo) {
  $workspaceId=$this->authorizeBusiness($request,$businessId,$access);
  return response()->json(['data'=>$bo->list('customer',$workspaceId,$businessId)]);
 }
 public function storeCustomer(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit,BusinessPartyBusinessObject $bo) {
  return $this->storeParty($request,$businessId,$access,$audit,$bo,'customer');
 }
 private function storeParty(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit,BusinessPartyBusinessObject $bo,string $kind) {
  $workspaceId=$this->authorizeBusiness($request,$businessId,$access);
  $request->merge(['code'=>strtoupper(trim((string)$request->input('code'))),'display_name'=>trim((string)$request->input('display_name'))]);
  $data=$request->validate(['code'=>['required','string','min:1','max:80','regex:/^[A-Z0-9][A-Z0-9._-]*$/'],'display_name'=>['required','string','min:1','max:200']]);
  return response()->json(['data'=>$bo->create($kind,$workspaceId,$businessId,(string)$request->user()->id,$data,$audit)],201);
 }
}