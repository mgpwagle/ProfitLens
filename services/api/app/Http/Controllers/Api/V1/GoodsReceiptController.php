<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\GoodsReceiptBusinessObject;
use App\Domain\Exceptions\GoodsReceiptRuleViolation;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

final class GoodsReceiptController extends Controller
{
    private function context(Request $request,string $businessId,WorkspaceBusinessAccess $access): array
    {
        $workspaceId=(string)$request->attributes->get('workspace_id'); $user=$request->user(); $membership=$request->attributes->get('workspace_membership');
        if($workspaceId==='' || $user===null || $membership===null || !$access->allows($workspaceId,(string)$user->id,(string)$membership->role_key,$businessId)) abort(404);
        return ['workspace_id'=>$workspaceId,'user_id'=>(string)$user->id];
    }
    private function domainError(GoodsReceiptRuleViolation $e) { $error=['code'=>$e->errorCode,'message'=>$e->getMessage()]; if($e->errors!==[])$error['details']=$e->errors; return response()->json(['error'=>$error],$e->httpHint); }

    public function store(Request $request,string $businessId,string $transactionId,WorkspaceBusinessAccess $access,AuditLogger $audit,GoodsReceiptBusinessObject $bo)
    {
        $ctx=$this->context($request,$businessId,$access);
        $data=$request->validate(['idempotency_key'=>['required','uuid'],'received_date'=>['required','date_format:Y-m-d'],'reference'=>['nullable','string','max:100'],'lines'=>['required','array','min:1','max:500'],'lines.*.transaction_line_id'=>['required','uuid','distinct'],'lines.*.product_id'=>['required','uuid'],'lines.*.quantity_received'=>['required','numeric','gt:0','decimal:0,4']]);
        try { $result=$bo->store($ctx['workspace_id'],$businessId,$transactionId,$ctx['user_id'],$data,$audit); return response()->json(['data'=>$result['data']],$result['status']); }
        catch(GoodsReceiptRuleViolation $e) { return $this->domainError($e); }
    }
    public function reverse(Request $request,string $businessId,string $receiptId,WorkspaceBusinessAccess $access,AuditLogger $audit,GoodsReceiptBusinessObject $bo)
    {
        $ctx=$this->context($request,$businessId,$access); $data=$request->validate(['reason'=>['required','string','min:5','max:500']]);
        try { $result=$bo->reverse($ctx['workspace_id'],$businessId,$receiptId,$ctx['user_id'],$data['reason'],$audit); return response()->json(['data'=>$result['data']],$result['status']); }
        catch(GoodsReceiptRuleViolation $e) { return $this->domainError($e); }
    }
    public function movements(Request $request,string $businessId,WorkspaceBusinessAccess $access,GoodsReceiptBusinessObject $bo)
    {
        $ctx=$this->context($request,$businessId,$access); $filters=$request->validate(['product_id'=>['sometimes','uuid'],'from'=>['sometimes','date_format:Y-m-d'],'to'=>['sometimes','date_format:Y-m-d','after_or_equal:from'],'per_page'=>['sometimes','integer','min:1','max:100']]);
        if(!$bo->businessIsActive($ctx['workspace_id'],$businessId)) abort(404);
        return response()->json($bo->movements($ctx['workspace_id'],$businessId,$filters));
    }
    public function stock(Request $request,string $businessId,WorkspaceBusinessAccess $access,GoodsReceiptBusinessObject $bo)
    {
        $ctx=$this->context($request,$businessId,$access); if(!$bo->businessIsActive($ctx['workspace_id'],$businessId)) abort(404);
        return response()->json(['data'=>$bo->stock($ctx['workspace_id'],$businessId)]);
    }
}
