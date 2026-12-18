<?php
namespace App\BusinessObjects\Features;

use App\BusinessObjects\Features\F8ComplaintAnalysisBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class ComplaintAnalysisWorkflowBusinessObject extends Controller
{
    private const CHANNELS=['IN_PERSON','PHONE','EMAIL','MESSAGING','SOCIAL','WEBSITE','REVIEW_SITE','FEEDBACK_FORM','OTHER'];
    private const CATEGORIES=['PRODUCT_QUALITY','WRONG_ITEM','MISSING_ITEM','PRICING_BILLING','DELIVERY_WAIT','STAFF_SERVICE','CLEANLINESS_SAFETY','AVAILABILITY','REFUND_RETURN','COMMUNICATION','OTHER','UNCLASSIFIED'];
    private const SEVERITIES=['LOW','MEDIUM','HIGH','URGENT'];
    private const STATUSES=['NEW','ACKNOWLEDGED','IN_PROGRESS','AWAITING_CUSTOMER','RESOLVED','CLOSED','REOPENED','DISMISSED'];
    private function scope(Request $request,string $business,F8ComplaintAnalysisBusinessObject $bo): array
    { $workspace=(string)$request->attributes->get('workspace_id');$membership=$request->attributes->get('workspace_membership');$user=(string)$request->user()->id;abort_unless($bo->allowsBusinessAccess($workspace,$user,(string)$membership->role_key,$business),404);$bo->assertBusiness($workspace,$business);return [$workspace,$user]; }
    public function index(Request $request,string $businessId,F8ComplaintAnalysisBusinessObject $bo)
    { [$w]=$this->scope($request,$businessId,$bo);$d=$request->validate(['status'=>['nullable','string','in:'.implode(',',self::STATUSES)],'category'=>['nullable','string','in:'.implode(',',self::CATEGORIES)],'from'=>['nullable','date_format:Y-m-d'],'to'=>['nullable','date_format:Y-m-d','after_or_equal:from']]);$cases=$bo->index($w,$businessId,$d);return response()->json(['data'=>['cases'=>$cases,'count'=>$cases->count(),'categories'=>self::CATEGORIES,'channels'=>self::CHANNELS,'statuses'=>self::STATUSES]]); }
    public function store(Request $request,string $businessId,F8ComplaintAnalysisBusinessObject $bo,AuditLogger $audit)
    { [$w,$u]=$this->scope($request,$businessId,$bo);$d=$request->validate(['source_type'=>['sometimes','in:MANUAL,CSV,FEEDBACK_FORM,SUPPORT_MESSAGE,OTHER'],'source_reference'=>['nullable','string','max:160'],'occurred_at'=>['required','date'],'channel'=>['required','string','in:'.implode(',',self::CHANNELS)],'original_text'=>['required','string','min:3','max:12000'],'customer_reference'=>['nullable','string','max:160'],'product_reference'=>['nullable','string','max:160'],'issue_category'=>['nullable','string','in:'.implode(',',self::CATEGORIES)],'severity'=>['sometimes','string','in:'.implode(',',self::SEVERITIES)]]);return response()->json(['data'=>(array)$bo->createCase($w,$businessId,$u,$d,$audit)],201); }
    public function show(Request $request,string $businessId,string $caseId,F8ComplaintAnalysisBusinessObject $bo)
    { [$w]=$this->scope($request,$businessId,$bo);$m=$request->attributes->get('workspace_membership');abort_unless(in_array((string)$m->role_key,['OWNER','ADMIN','MANAGER','BUSINESS_MANAGER'],true),403,'Your role cannot view original complaint text.');return response()->json(['data'=>$bo->showCase($w,$businessId,$caseId)]); }
    public function update(Request $request,string $businessId,string $caseId,F8ComplaintAnalysisBusinessObject $bo,AuditLogger $audit)
    { [$w,$u]=$this->scope($request,$businessId,$bo);$d=$request->validate(['issue_category'=>['sometimes','string','in:'.implode(',',self::CATEGORIES)],'severity'=>['sometimes','string','in:'.implode(',',self::SEVERITIES)],'customer_reference'=>['nullable','string','max:160'],'product_reference'=>['nullable','string','max:160'],'owner_notes'=>['nullable','string','max:4000']]);return response()->json(['data'=>$bo->updateCase($w,$businessId,$caseId,$u,$d,$audit)]); }
    public function action(Request $request,string $businessId,string $caseId,F8ComplaintAnalysisBusinessObject $bo,AuditLogger $audit)
    { [$w,$u]=$this->scope($request,$businessId,$bo);$d=$request->validate(['action'=>['required','in:ACKNOWLEDGED,IN_PROGRESS,AWAITING_CUSTOMER,RESOLVED,CLOSED,REOPENED,DISMISSED'],'reason'=>['nullable','string','max:500'],'resolution_summary'=>['nullable','string','max:4000']]);return response()->json(['data'=>$bo->changeStatus($w,$businessId,$caseId,$u,$d,$audit)]); }
    public function dashboard(Request $request,string $businessId,F8ComplaintAnalysisBusinessObject $bo)
    { [$w]=$this->scope($request,$businessId,$bo);$from=$request->query('from',now()->subDays(29)->toDateString());$to=$request->query('to',now()->toDateString());validator(['from'=>$from,'to'=>$to],['from'=>['required','date_format:Y-m-d'],'to'=>['required','date_format:Y-m-d','after_or_equal:from']])->validate();return response()->json(['data'=>$bo->dashboard($w,$businessId,$from,$to)]); }
    public function importCsv(Request $request,string $businessId,F8ComplaintAnalysisBusinessObject $bo,AuditLogger $audit)
    {
        [$w,$u]=$this->scope($request,$businessId,$bo);$file=$request->validate(['file'=>['required','file','mimes:csv,txt','max:5120']])['file'];$h=fopen($file->getRealPath(),'rb');abort_if($h===false,422,'CSV unreadable.');$headers=fgetcsv($h);if(!is_array($headers)){fclose($h);abort(422,'CSV is empty.');}$headers=array_map(fn($v)=>strtolower(trim((string)$v)),$headers);if(count($headers)!==count(array_unique($headers))){fclose($h);abort(422,'CSV headers must be unique.');}$required=['occurred_at','channel','original_text'];if(array_diff($required,$headers)){fclose($h);abort(422,'CSV headers must include occurred_at, channel and original_text.');}
        $rows=[];$line=1;while(($values=fgetcsv($h))!==false){$line++;if(count($rows)>=500){fclose($h);abort(422,'Maximum 500 cases per import.');}if($values===[null]||count(array_filter($values,fn($v)=>trim((string)$v)!==''))===0)continue;if(count($values)!==count($headers)){fclose($h);abort(422,"CSV row {$line} has invalid column count.");}$row=array_combine($headers,$values);validator($row,['occurred_at'=>['required','date'],'channel'=>['required','in:'.implode(',',self::CHANNELS)],'original_text'=>['required','string','min:3','max:12000'],'source_reference'=>['nullable','max:160'],'customer_reference'=>['nullable','max:160'],'product_reference'=>['nullable','max:160'],'issue_category'=>['nullable','in:'.implode(',',self::CATEGORIES)],'severity'=>['nullable','in:'.implode(',',self::SEVERITIES)]])->validate();$rows[]=$row;}fclose($h);abort_if($rows===[],422,'CSV contains no complaint cases.');$ids=$bo->importCases($w,$businessId,$u,$rows,$audit);return response()->json(['data'=>['imported_count'=>count($ids),'case_ids'=>$ids]],201);
    }
}
