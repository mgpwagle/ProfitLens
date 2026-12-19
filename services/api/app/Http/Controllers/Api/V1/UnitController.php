<?php
namespace App\Http\Controllers\Api\V1;
use App\BusinessObjects\PlatformBusinessObject;
use App\Domain\Exceptions\PlatformBusinessRuleViolation;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
class UnitController extends Controller {
 public function index(Request $request,PlatformBusinessObject $bo) {
  return response()->json(['data'=>$bo->listUnits((string)$request->attributes->get('workspace_id'))]);
 }
 public function store(Request $request,PlatformBusinessObject $bo,AuditLogger $audit) {
  $request->merge(['unit_code'=>strtoupper(trim((string)$request->input('unit_code'))),'display_name'=>trim((string)$request->input('display_name'))]);
  $data=$request->validate(['unit_code'=>['required','string','min:1','max:32','regex:/^[A-Z][A-Z0-9_-]*$/'],'display_name'=>['required','string','min:1','max:80'],'dimension_key'=>['required','string','in:COUNT,MASS,VOLUME,LENGTH,AREA,TIME,OTHER']]);
  try {
   return response()->json(['data'=>$bo->createUnit((string)$request->attributes->get('workspace_id'),(string)$request->user()->id,$data,$audit)],201);
  } catch (PlatformBusinessRuleViolation $exception) {
   return response()->json(['message'=>$exception->getMessage(),'errors'=>[$exception->field=>[$exception->getMessage()]]],422);
  }
 }
}