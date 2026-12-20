<?php

namespace App\Http\Workflows\Api\V1;

use App\BusinessObjects\Features\F9SmartPurchasingBusinessObject;
use App\Domain\Exceptions\DomainRuleViolation;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class F9SmartPurchasingWorkflowHandler
{
    public function settings(Request $request,string $businessId,WorkspaceBusinessAccess $access,F9SmartPurchasingBusinessObject $bo)
    {
        [$workspaceId]=$this->scope($request,$businessId,$access,$bo);
        return response()->json(['data'=>$bo->settings($workspaceId,$businessId)]);
    }

    public function updateSettings(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        [$w,$u]=$this->scope($request,$businessId,$access,$bo);
        $data=$request->validate(['review_period_days'=>['required','integer','min:1','max:90'],'safety_stock_base'=>['required','numeric','min:0','max:1000000000'],'demand_lookback_days'=>['required','integer','min:14','max:180'],'stale_demand_days'=>['required','integer','min:1','max:90'],'stale_stock_days'=>['required','integer','min:1','max:90']]);
        $result=$bo->saveSettings($w,$businessId,$u,$data);
        $audit->record('f9.planning_settings.updated',$w,$u,['business_id'=>$businessId]);
        return response()->json(['data'=>$result]);
    }

    public function index(Request $request,string $businessId,WorkspaceBusinessAccess $access,F9SmartPurchasingBusinessObject $bo)
    {
        [$w]=$this->scope($request,$businessId,$access,$bo);$items=$bo->items($w,$businessId);
        return response()->json(['data'=>['items'=>$items,'count'=>$items->count()]]);
    }

    public function storeItem(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        [$w,$u]=$this->scope($request,$businessId,$access,$bo);
        $data=$request->validate(['name'=>['required','string','min:1','max:180'],'sku'=>['nullable','string','max:100'],'base_unit'=>['required','string','max:32'],'conversion_to_base'=>['sometimes','numeric','gt:0','max:1000000000'],'external_product_reference'=>['nullable','string','max:160']]);
        $item=$bo->createItem($w,$businessId,$u,$data);
        $audit->record('f9.planning_item.created',$w,$u,['business_id'=>$businessId,'planning_item_id'=>$item->id]);
        return response()->json(['data'=>$item],201);
    }

    public function storeDemand(Request $request,string $businessId,string $itemId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        [$w,$u]=$this->scope($request,$businessId,$access,$bo);
        $bo->assertItem($w,$businessId,$itemId);
        $data=$request->validate(['quantity_base'=>['required','numeric','gt:0','max:1000000000'],'observation_status'=>['sometimes','in:ACTIVE,CANCELLED,REVERSED'],'period_start'=>['required','date_format:Y-m-d'],'period_end'=>['required','date_format:Y-m-d','after_or_equal:period_start'],'source_type'=>['sometimes','in:MANUAL,CSV,EXTERNAL'],'source_reference'=>['nullable','string','max:160'],'observed_at'=>['sometimes','date']]);
        $row=$bo->createInput('f9_demand_observations',$w,$businessId,$u,$itemId,$data);
        $audit->record('f9.demand_observation.created',$w,$u,['business_id'=>$businessId,'planning_item_id'=>$itemId,'observation_id'=>$row->id]);
        return response()->json(['data'=>$row],201);
    }

    public function storeStock(Request $request,string $businessId,string $itemId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        [$w,$u]=$this->scope($request,$businessId,$access,$bo);
        $bo->assertItem($w,$businessId,$itemId);
        $data=$request->validate(['location_reference'=>['sometimes','string','max:120'],'on_hand_base'=>['required','numeric','min:0','max:1000000000'],'reserved_base'=>['sometimes','numeric','min:0','max:1000000000'],'blocked_base'=>['sometimes','numeric','min:0','max:1000000000'],'counted_at'=>['required','date'],'source_type'=>['sometimes','in:MANUAL,CSV,EXTERNAL'],'source_reference'=>['nullable','string','max:160']]);
        $row=$bo->createInput('f9_stock_snapshots',$w,$businessId,$u,$itemId,$data);
        $audit->record('f9.stock_snapshot.created',$w,$u,['business_id'=>$businessId,'planning_item_id'=>$itemId,'snapshot_id'=>$row->id]);
        return response()->json(['data'=>$row],201);
    }

    public function storeInbound(Request $request,string $businessId,string $itemId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        [$w,$u]=$this->scope($request,$businessId,$access,$bo);
        $bo->assertItem($w,$businessId,$itemId);
        $data=$request->validate(['supplier_name'=>['nullable','string','max:180'],'supplier_reference'=>['nullable','string','max:160'],'quantity_base'=>['required','numeric','gt:0','max:1000000000'],'supply_status'=>['required','in:ORDERED,CONFIRMED,IN_TRANSIT,RECEIVED,CANCELLED'],'expected_at'=>['nullable','date_format:Y-m-d'],'source_type'=>['sometimes','in:MANUAL,CSV,EXTERNAL'],'source_reference'=>['nullable','string','max:160']]);
        $row=$bo->createInput('f9_inbound_supplies',$w,$businessId,$u,$itemId,$data);
        $audit->record('f9.inbound_supply.created',$w,$u,['business_id'=>$businessId,'planning_item_id'=>$itemId,'inbound_id'=>$row->id]);
        return response()->json(['data'=>$row],201);
    }

    public function storeSupplierConstraint(Request $request,string $businessId,string $itemId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        [$w,$u]=$this->scope($request,$businessId,$access,$bo);
        $bo->assertItem($w,$businessId,$itemId);
        $data=$request->validate(['supplier_name'=>['required','string','max:180'],'lead_time_days'=>['nullable','integer','min:0','max:3650'],'minimum_order_base'=>['nullable','numeric','gt:0','max:1000000000'],'order_multiple_base'=>['nullable','numeric','gt:0','max:1000000000'],'confirmed'=>['sometimes','boolean'],'valid_until'=>['nullable','date_format:Y-m-d'],'source_type'=>['sometimes','in:MANUAL,CSV,EXTERNAL'],'source_reference'=>['nullable','string','max:160']]);
        $row=$bo->createInput('f9_supplier_constraints',$w,$businessId,$u,$itemId,$data);
        $audit->record('f9.supplier_constraint.created',$w,$u,['business_id'=>$businessId,'planning_item_id'=>$itemId,'constraint_id'=>$row->id]);
        return response()->json(['data'=>$row],201);
    }

    public function importCsv(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        [$w,$u]=$this->scope($request,$businessId,$access,$bo);
        $request->validate(['file'=>['required','file','mimes:csv,txt','max:5120']]);
        $handle=fopen($request->file('file')->getRealPath(),'rb');
        if($handle===false)return $this->validationError('Unable to read CSV file.');
        try {
            $headers=fgetcsv($handle);if(!$headers)return $this->validationError('CSV is empty.');
            $headers=array_map(static fn($h)=>strtolower(trim(preg_replace('/^\xEF\xBB\xBF/','',(string)$h))),$headers);
            $required=['sku','name','base_unit','quantity_base','period_start','period_end'];
            if(array_diff($required,$headers))return $this->validationError('CSV must include: '.implode(', ',$required));
            $rows=[];$line=1;
            while(($values=fgetcsv($handle))!==false){
                $line++;if(count($rows)>=1000)return $this->validationError('CSV limit is 1000 data rows.');
                if(count($values)!==count($headers)){$rows[]=['row'=>$line,'errors'=>['Column count does not match header.']];continue;}
                $validator=Validator::make(array_combine($headers,$values),['sku'=>['required','string','max:100'],'name'=>['required','string','max:180'],'base_unit'=>['required','string','max:32'],'quantity_base'=>['required','numeric','gt:0','max:1000000000'],'period_start'=>['required','date_format:Y-m-d'],'period_end'=>['required','date_format:Y-m-d','after_or_equal:period_start'],'source_reference'=>['nullable','string','max:160']]);
                $rows[]=$validator->fails()?['row'=>$line,'errors'=>$validator->errors()->all()]:['row'=>$line,'data'=>$validator->validated(),'errors'=>[]];
            }
        } finally { fclose($handle); }
        $dry=$request->boolean('dry_run',true);$imported=0;$errors=[];
        foreach($rows as $entry){
            if($entry['errors']){$errors[]=['row'=>$entry['row'],'errors'=>$entry['errors']];continue;}
            if($dry)continue;
            $d=$entry['data'];$source=$d['source_reference']??hash('sha256',implode('|',[$d['sku'],$d['quantity_base'],$d['period_start'],$d['period_end'],(string)$entry['row']]));
            try{$bo->importDemandRow($w,$businessId,$u,$d,$source);$imported++;}
            catch(DomainRuleViolation $e){$errors[]=['row'=>$entry['row'],'errors'=>[$e->getMessage()]];}
            catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$errors[]=['row'=>$entry['row'],'errors'=>[$e->getMessage()]];}
            catch(\Throwable $e){report($e);$errors[]=['row'=>$entry['row'],'errors'=>[(string)$e->getCode()==='23000'?'Duplicate or conflicting source reference.':'The row could not be saved.']];}
        }
        if(!$dry&&$imported>0)$audit->record('f9.csv_import.completed',$w,$u,['business_id'=>$businessId,'imported_rows'=>$imported,'error_rows'=>count($errors)]);
        return response()->json(['data'=>['mode'=>$dry?'PREVIEW':'IMPORTED','rows_seen'=>count($rows),'valid_rows'=>count(array_filter($rows,static fn($r)=>!$r['errors'])),'imported_rows'=>$imported,'errors'=>$errors]]);
    }

    public function recommendation(Request $request,string $businessId,string $itemId,WorkspaceBusinessAccess $access,F9SmartPurchasingBusinessObject $bo)
    {
        [$w]=$this->scope($request,$businessId,$access,$bo);
        return response()->json(['data'=>$bo->recommendation($w,$businessId,$itemId)]);
    }

    public function generateRecommendation(Request $request,string $businessId,string $itemId,WorkspaceBusinessAccess $access,F9SmartPurchasingBusinessObject $bo)
    {
        [$w,$u]=$this->scope($request,$businessId,$access,$bo);$result=$bo->recommendation($w,$businessId,$itemId);
        $snapshot=$bo->saveSnapshot($w,$businessId,$u,$itemId,$result);
        return response()->json(['data'=>['snapshot_id'=>$snapshot->id,'recommendation'=>$result]],201);
    }

    public function recommendationHistory(Request $request,string $businessId,string $itemId,WorkspaceBusinessAccess $access,F9SmartPurchasingBusinessObject $bo)
    {
        [$w]=$this->scope($request,$businessId,$access,$bo);$rows=$bo->history($w,$businessId,$itemId);
        return response()->json(['data'=>['snapshots'=>$rows,'count'=>$rows->count()]]);
    }

    public function recordDecision(Request $request,string $businessId,string $itemId,string $snapshotId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        [$w,$u]=$this->scope($request,$businessId,$access,$bo);
        $data=$request->validate(['decision_type'=>['required','in:APPROVE_FOR_MANUAL_ORDERING,EDIT_QUANTITY,DEFER,DISMISS,MARK_ORDERED'],'decision_quantity'=>['required_if:decision_type,EDIT_QUANTITY,APPROVE_FOR_MANUAL_ORDERING,MARK_ORDERED','nullable','numeric','gt:0','max:1000000000'],'reason'=>['nullable','string','max:500']]);
        $decision=$bo->decision($w,$businessId,$u,$itemId,$snapshotId,$data);
        $audit->record('f9.owner_decision.recorded',$w,$u,['business_id'=>$businessId,'planning_item_id'=>$itemId,'snapshot_id'=>$snapshotId,'decision_id'=>$decision->id,'decision_type'=>$data['decision_type']]);
        return response()->json(['data'=>$decision],201);
    }

    private function validationError(string $message)
    {
        return response()->json(['error'=>['code'=>'VALIDATION_FAILED','message'=>$message]],422);
    }

    private function scope(Request $request,string $businessId,WorkspaceBusinessAccess $access,F9SmartPurchasingBusinessObject $bo): array
    {
        $workspace=(string)$request->attributes->get('workspace_id');$membership=$request->attributes->get('workspace_membership');$user=(string)$request->user()->id;
        abort_unless($membership && $access->allows($workspace,$user,(string)$membership->role_key,$businessId),404);
        abort_unless($bo->activeBusiness($workspace,$businessId),404);
        return [$workspace,$user];
    }
}
