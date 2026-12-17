<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\F2SupplierPriceIntelligenceBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class SupplierPriceIntelligenceController extends Controller
{
    public function dashboard(Request $request,string $businessId,F2SupplierPriceIntelligenceBusinessObject $bo)
    {
        $workspace=(string)$request->attributes->get('workspace_id');$membership=$request->attributes->get('workspace_membership');
        abort_unless($bo->allowsBusinessAccess($workspace,(string)$request->user()->id,(string)$membership->role_key,$businessId),404);
        $bo->assertBusiness($workspace,$businessId);
        return response()->json(['data'=>$bo->dashboard($workspace,$businessId)]);
    }

    public function action(Request $request,string $businessId,F2SupplierPriceIntelligenceBusinessObject $bo,AuditLogger $audit)
    {
        $workspace=(string)$request->attributes->get('workspace_id');$membership=$request->attributes->get('workspace_membership');$user=(string)$request->user()->id;
        abort_unless($bo->allowsBusinessAccess($workspace,$user,(string)$membership->role_key,$businessId),404);
        $data=$request->validate(['review_key'=>['required','string','max:191'],'product_id'=>['required','uuid'],'supplier_id'=>['required','uuid'],'action'=>['required','in:ACKNOWLEDGE,ASSIGN,DISMISS,RESOLVE'],'assigned_to_user_id'=>['nullable','required_if:action,ASSIGN','uuid'],'notes'=>['nullable','string','max:4000']]);
        return response()->json(['data'=>$bo->saveReview($workspace,$businessId,$user,$data,$audit)]);
    }
}
