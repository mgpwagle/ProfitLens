<?php
namespace App\BusinessObjects\Features;
use App\BusinessObjects\PlatformBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
class WorkspaceWorkflowBusinessObject extends Controller {
 public function store(Request $request,PlatformBusinessObject $bo,AuditLogger $audit) {
  $data=$request->validate(['name'=>['required','string','min:2','max:160'],'base_currency'=>['required','string','size:3','regex:/^[A-Z]{3}$/']]);
  return response()->json(['data'=>$bo->createWorkspace((string)$request->user()->id,$data,$audit)],201);
 }
}