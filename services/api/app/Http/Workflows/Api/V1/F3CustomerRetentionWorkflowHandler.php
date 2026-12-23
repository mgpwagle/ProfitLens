<?php
namespace App\Http\Workflows\Api\V1;
use App\BusinessObjects\Features\F3CustomerRetentionBusinessObject;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
final class F3CustomerRetentionWorkflowHandler
{
    public function dashboard(Request $request,string $businessId,F3CustomerRetentionBusinessObject $bo) {
        $w=(string)$request->attributes->get('workspace_id'); $m=$request->attributes->get('workspace_membership');
        abort_unless($m!==null&&$bo->allowsBusinessAccess($w,(string)$request->user()->id,(string)$m->role_key,$businessId),404);
        $d=$request->validate(['from'=>['nullable','date'],'to'=>['nullable','date','after_or_equal:from']]);
        return response()->json(['data'=>$bo->get(array_merge($d,['workspace_id'=>$w,'business_id'=>$businessId]))]);
    }
    public function assignCustomer(Request $request,string $businessId,string $transactionId,F3CustomerRetentionBusinessObject $bo,WorkspaceBusinessAccess $access) {
        $w=(string)$request->attributes->get('workspace_id'); $m=$request->attributes->get('workspace_membership');
        abort_unless($m!==null&&$access->allows($w,(string)$request->user()->id,(string)$m->role_key,$businessId),404);
        $d=$request->validate(['customer_id'=>['nullable','uuid']]);
        $bo->assignCustomer($w,$businessId,$transactionId,$d['customer_id']??null);
        return response()->json(['data'=>['transaction_id'=>$transactionId,'customer_id'=>$d['customer_id']??null]]);
    }
    public function createSegment(Request $request,string $businessId,F3CustomerRetentionBusinessObject $bo,WorkspaceBusinessAccess $access) {
        $w=(string)$request->attributes->get('workspace_id'); $m=$request->attributes->get('workspace_membership');
        abort_unless($m!==null&&$access->allows($w,(string)$request->user()->id,(string)$m->role_key,$businessId),404);
        $d=$request->validate(['segment_key'=>['required','string','max:80'],'name'=>['required','string','max:140'],'description'=>['nullable','string','max:4000'],'criteria'=>['nullable','array']]);
        return response()->json(['data'=>$bo->post(array_merge($d,['workspace_id'=>$w,'business_id'=>$businessId,'user_id'=>(string)$request->user()->id]))],201);
    }
    public function updateSegment(Request $request,string $businessId,string $segmentId,F3CustomerRetentionBusinessObject $bo,WorkspaceBusinessAccess $access) {
        $w=(string)$request->attributes->get('workspace_id'); $m=$request->attributes->get('workspace_membership');
        abort_unless($m!==null&&$access->allows($w,(string)$request->user()->id,(string)$m->role_key,$businessId),404);
        $d=$request->validate(['name'=>['required','string','max:140'],'description'=>['nullable','string','max:4000'],'criteria'=>['nullable','array']]);
        return response()->json(['data'=>$bo->put($segmentId,array_merge($d,['workspace_id'=>$w,'business_id'=>$businessId,'user_id'=>(string)$request->user()->id]))]);
    }
    public function deleteSegment(Request $request,string $businessId,string $segmentId,F3CustomerRetentionBusinessObject $bo,WorkspaceBusinessAccess $access) {
        $w=(string)$request->attributes->get('workspace_id'); $m=$request->attributes->get('workspace_membership');
        abort_unless($m!==null&&$access->allows($w,(string)$request->user()->id,(string)$m->role_key,$businessId),404);
        $bo->delete(['id'=>$segmentId,'workspace_id'=>$w,'business_id'=>$businessId]);
        return response()->json(['data'=>['id'=>$segmentId,'active'=>false]]);
    }
}
