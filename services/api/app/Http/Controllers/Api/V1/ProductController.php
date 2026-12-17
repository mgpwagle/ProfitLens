<?php
namespace App\Http\Controllers\Api\V1;
use App\BusinessObjects\ProductBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class ProductController extends Controller {
 private function authorizeBusiness(Request $request,string $businessId,WorkspaceBusinessAccess $access): string {
  $workspaceId=(string)$request->attributes->get('workspace_id'); $membership=$request->attributes->get('workspace_membership');
  abort_unless($access->allows($workspaceId,(string)$request->user()->id,(string)$membership->role_key,$businessId),404); return $workspaceId;
 }
 public function index(Request $request,string $businessId,WorkspaceBusinessAccess $access,ProductBusinessObject $bo) { $w=$this->authorizeBusiness($request,$businessId,$access); return response()->json(['data'=>$bo->listForBusiness($w,$businessId)]); }
 public function store(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit,ProductBusinessObject $bo) {
  $w=$this->authorizeBusiness($request,$businessId,$access); $request->merge(['sku'=>$request->filled('sku')?strtoupper(trim((string)$request->input('sku'))):null,'name'=>trim((string)$request->input('name'))]);
  $d=$request->validate(['sku'=>['nullable','string','max:80','regex:/^[A-Z0-9][A-Z0-9._-]*$/',Rule::unique('products','sku')->where('workspace_id',$w)->where('business_id',$businessId)],'name'=>['required','string','min:1','max:200'],'base_unit_id'=>['required','string','size:36',Rule::exists('units','id')->where('workspace_id',$w)]]);
  return response()->json(['data'=>$bo->createProduct($w,$businessId,(string)$request->user()->id,$d,$audit)],201);
 }
 public function categories(Request $request,string $businessId,WorkspaceBusinessAccess $access,ProductBusinessObject $bo) { $w=$this->authorizeBusiness($request,$businessId,$access); return response()->json(['data'=>$bo->categories($w,$businessId)]); }
 public function storeCategory(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit,ProductBusinessObject $bo) { $w=$this->authorizeBusiness($request,$businessId,$access); $d=$request->validate(['name'=>['required','string','min:1','max:120']]); return response()->json(['data'=>$bo->createCategory($w,$businessId,(string)$request->user()->id,$d['name'],$audit)],201); }
 public function assignCategory(Request $request,string $businessId,string $productId,WorkspaceBusinessAccess $access,AuditLogger $audit,ProductBusinessObject $bo) { $w=$this->authorizeBusiness($request,$businessId,$access); $d=$request->validate(['category_id'=>['nullable','uuid',Rule::exists('product_categories','id')->where('workspace_id',$w)->where('business_id',$businessId)]]); return response()->json(['data'=>$bo->assignCategory($w,$businessId,$productId,$d['category_id']??null,(string)$request->user()->id,$audit)]); }
 public function unitConversions(Request $request,string $businessId,string $productId,WorkspaceBusinessAccess $access,ProductBusinessObject $bo) { $w=$this->authorizeBusiness($request,$businessId,$access); return response()->json(['data'=>$bo->unitConversions($w,$businessId,$productId)]); }
 public function storeUnitConversion(Request $request,string $businessId,string $productId,WorkspaceBusinessAccess $access,AuditLogger $audit,ProductBusinessObject $bo) {
  $w=$this->authorizeBusiness($request,$businessId,$access); $d=$request->validate(['from_unit_id'=>['required','string','size:36',Rule::exists('units','id')->where('workspace_id',$w)],'to_unit_id'=>['required','string','size:36',Rule::exists('units','id')->where('workspace_id',$w)],'conversion_factor'=>['required','string','numeric','regex:/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,8})?$/','gt:0']]); abort_if($d['from_unit_id']===$d['to_unit_id'],422,'A unit cannot be converted to itself.');
  return response()->json(['data'=>$bo->createUnitConversion($w,$businessId,$productId,(string)$request->user()->id,$d,$audit)],201);
 }
 public function revokeUnitConversion(Request $request,string $businessId,string $productId,string $conversionId,WorkspaceBusinessAccess $access,AuditLogger $audit,ProductBusinessObject $bo) { $w=$this->authorizeBusiness($request,$businessId,$access); return response()->json(['data'=>$bo->revokeUnitConversion($w,$businessId,$productId,$conversionId,(string)$request->user()->id,$audit)]); }
 public function addAlias(Request $request,string $businessId,string $productId,WorkspaceBusinessAccess $access,AuditLogger $audit,ProductBusinessObject $bo) { $w=$this->authorizeBusiness($request,$businessId,$access); $request->merge(['alias'=>trim((string)$request->input('alias'))]); $d=$request->validate(['alias'=>['required','string','min:1','max:200']]); return response()->json(['data'=>$bo->addAlias($w,$businessId,$productId,(string)$request->user()->id,$d['alias'],$audit)],201); }
}