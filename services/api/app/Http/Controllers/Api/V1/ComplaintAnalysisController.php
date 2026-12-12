<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ComplaintAnalysisController extends Controller
{
    private const CHANNELS = ['IN_PERSON','PHONE','EMAIL','MESSAGING','SOCIAL','WEBSITE','REVIEW_SITE','FEEDBACK_FORM','OTHER'];
    private const CATEGORIES = ['PRODUCT_QUALITY','WRONG_ITEM','MISSING_ITEM','PRICING_BILLING','DELIVERY_WAIT','STAFF_SERVICE','CLEANLINESS_SAFETY','AVAILABILITY','REFUND_RETURN','COMMUNICATION','OTHER','UNCLASSIFIED'];
    private const SEVERITIES = ['LOW','MEDIUM','HIGH','URGENT'];
    private const STATUSES = ['NEW','ACKNOWLEDGED','IN_PROGRESS','AWAITING_CUSTOMER','RESOLVED','CLOSED','REOPENED','DISMISSED'];

    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId] = $this->scope($request, $businessId, $access);
        $data = $request->validate([
            'status' => ['nullable','string','in:'.implode(',', self::STATUSES)],
            'category' => ['nullable','string','in:'.implode(',', self::CATEGORIES)],
            'from' => ['nullable','date_format:Y-m-d'], 'to' => ['nullable','date_format:Y-m-d','after_or_equal:from'],
        ]);
        $query = DB::table('f8_complaint_cases')->where('workspace_id',$workspaceId)->where('business_id',$businessId);
        if (!empty($data['status'])) $query->where('status',$data['status']);
        if (!empty($data['category'])) $query->where('issue_category',$data['category']);
        if (!empty($data['from'])) $query->whereDate('occurred_at','>=',$data['from']);
        if (!empty($data['to'])) $query->whereDate('occurred_at','<=',$data['to']);
        $cases = $query->orderByDesc('occurred_at')->limit(300)->get()->map(fn($case) => $this->present($case,false));
        return response()->json(['data'=>['cases'=>$cases,'count'=>$cases->count(),'categories'=>self::CATEGORIES,'channels'=>self::CHANNELS,'statuses'=>self::STATUSES]]);
    }

    public function store(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId,$userId] = $this->scope($request,$businessId,$access);
        $data = $request->validate([
            'source_type'=>['sometimes','in:MANUAL,CSV,FEEDBACK_FORM,SUPPORT_MESSAGE,OTHER'],
            'source_reference'=>['nullable','string','max:160'],
            'occurred_at'=>['required','date'],
            'channel'=>['required','string','in:'.implode(',',self::CHANNELS)],
            'original_text'=>['required','string','min:3','max:12000'],
            'customer_reference'=>['nullable','string','max:160'],
            'product_reference'=>['nullable','string','max:160'],
            'issue_category'=>['nullable','string','in:'.implode(',',self::CATEGORIES)],
            'severity'=>['sometimes','string','in:'.implode(',',self::SEVERITIES)],
        ]);
        $id=(string)Str::uuid(); $classification=$this->classify($data['original_text']);
        try {
            DB::transaction(function() use($id,$workspaceId,$businessId,$userId,$data,$classification): void {
                DB::table('f8_complaint_cases')->insert([
                    'id'=>$id,'workspace_id'=>$workspaceId,'business_id'=>$businessId,
                    'source_type'=>$data['source_type']??'MANUAL','source_reference'=>$data['source_reference']??null,
                    'occurred_at'=>$data['occurred_at'],'channel'=>$data['channel'],'original_text'=>$data['original_text'],
                    'customer_reference'=>$data['customer_reference']??null,'product_reference'=>$data['product_reference']??null,
                    'issue_category'=>$data['issue_category']??$classification['category'],'severity'=>$data['severity']??'MEDIUM',
                    'status'=>'NEW','classification_label'=>$classification['label'],'sentiment_label'=>null,
                    'classification_confidence'=>$classification['confidence'],'classifier_version'=>'rules-v1',
                    'review_required'=>$classification['confidence']<0.85,'created_by_user_id'=>$userId,
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
                $this->event($workspaceId,$businessId,$id,$userId,'CREATED',null,'NEW',null);
            });
        } catch (\Illuminate\Database\QueryException $e) {
            if (($data['source_reference']??null)!==null) abort(409,'This source reference has already been imported.');
            throw $e;
        }
        $audit->record('f8.case.created',$workspaceId,$userId,['business_id'=>$businessId,'case_id'=>$id]);
        return response()->json(['data'=>$this->present(DB::table('f8_complaint_cases')->where('id',$id)->first(),true)],201);
    }

    public function show(Request $request,string $businessId,string $caseId,WorkspaceBusinessAccess $access)
    {
        [$workspaceId]=$this->scope($request,$businessId,$access);
        $membership=$request->attributes->get('workspace_membership');
        abort_unless(in_array((string)$membership->role_key,['OWNER','ADMIN','MANAGER','BUSINESS_MANAGER'],true),403,'Your role cannot view original complaint text.');
        $case=DB::table('f8_complaint_cases')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$caseId)->first();
        abort_if(!$case,404);
        $events=DB::table('f8_complaint_case_events')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('case_id',$caseId)->orderBy('created_at')->get();
        return response()->json(['data'=>['case'=>$this->present($case,true),'events'=>$events]]);
    }

    public function update(Request $request,string $businessId,string $caseId,WorkspaceBusinessAccess $access,AuditLogger $audit)
    {
        [$workspaceId,$userId]=$this->scope($request,$businessId,$access);
        $data=$request->validate([
            'issue_category'=>['sometimes','string','in:'.implode(',',self::CATEGORIES)],
            'severity'=>['sometimes','string','in:'.implode(',',self::SEVERITIES)],
            'customer_reference'=>['nullable','string','max:160'],'product_reference'=>['nullable','string','max:160'],
            'owner_notes'=>['nullable','string','max:4000'],
        ]);
        abort_if($data===[],422,'No correction fields supplied.');
        $case=DB::table('f8_complaint_cases')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$caseId)->first();
        abort_if(!$case,404);
        $updates=$data; $updates['updated_at']=now();
        if (array_key_exists('issue_category',$data)) $updates['review_required']=false;
        DB::table('f8_complaint_cases')->where('id',$caseId)->update($updates);
        $this->event($workspaceId,$businessId,$caseId,$userId,'CORRECTED',$case->status,$case->status,'Structured fields corrected');
        $audit->record('f8.case.corrected',$workspaceId,$userId,['business_id'=>$businessId,'case_id'=>$caseId,'fields'=>array_keys($data)]);
        return response()->json(['data'=>$this->present(DB::table('f8_complaint_cases')->where('id',$caseId)->first(),true)]);
    }

    public function action(Request $request,string $businessId,string $caseId,WorkspaceBusinessAccess $access,AuditLogger $audit)
    {
        [$workspaceId,$userId]=$this->scope($request,$businessId,$access);
        $data=$request->validate(['action'=>['required','in:ACKNOWLEDGED,IN_PROGRESS,AWAITING_CUSTOMER,RESOLVED,CLOSED,REOPENED,DISMISSED'],'reason'=>['nullable','string','max:500'],'resolution_summary'=>['nullable','string','max:4000']]);
        $result=DB::transaction(function() use($workspaceId,$businessId,$caseId,$userId,$data): array {
            $case=DB::table('f8_complaint_cases')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$caseId)->lockForUpdate()->first();
            abort_if(!$case,404);
            $next=$data['action'];
            if (in_array($next,['DISMISSED','REOPENED'],true)) abort_unless(filled($data['reason']??null),422,'A reason is required for this status change.');
            if ($next==='RESOLVED') abort_unless(filled($data['resolution_summary']??null),422,'A resolution summary is required.');
            $allowed=[
                'NEW'=>['ACKNOWLEDGED','IN_PROGRESS','DISMISSED'],
                'ACKNOWLEDGED'=>['IN_PROGRESS','AWAITING_CUSTOMER','RESOLVED','DISMISSED'],
                'IN_PROGRESS'=>['AWAITING_CUSTOMER','RESOLVED','DISMISSED'],
                'AWAITING_CUSTOMER'=>['IN_PROGRESS','RESOLVED','DISMISSED'],
                'RESOLVED'=>['CLOSED','REOPENED'],
                'CLOSED'=>['REOPENED'],
                'REOPENED'=>['ACKNOWLEDGED','IN_PROGRESS','DISMISSED'],
                'DISMISSED'=>[],
            ];
            abort_unless(in_array($next,$allowed[$case->status]??[],true),409,'This complaint status transition is not allowed.');
            $now=now(); $updates=['status'=>$next,'updated_at'=>$now];
            if($next==='ACKNOWLEDGED' && !$case->acknowledged_at) $updates['acknowledged_at']=$now;
            if($next==='RESOLVED') {$updates['resolved_at']=$now;$updates['resolution_summary']=$data['resolution_summary'];}
            if($next==='CLOSED') $updates['closed_at']=$now;
            if($next==='REOPENED') {$updates['resolved_at']=null;$updates['closed_at']=null;}
            DB::table('f8_complaint_cases')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('id',$caseId)->update($updates);
            $this->event($workspaceId,$businessId,$caseId,$userId,'STATUS_CHANGED',$case->status,$next,$data['reason']??null);
            return ['from'=>$case->status,'to'=>$next];
        });
        $audit->record('f8.case.status_changed',$workspaceId,$userId,['business_id'=>$businessId,'case_id'=>$caseId,'from'=>$result['from'],'to'=>$result['to']]);
        return response()->json(['data'=>['case_id'=>$caseId,'status'=>$result['to']]]);
    }

    public function dashboard(Request $request,string $businessId,WorkspaceBusinessAccess $access)
    {
        [$workspaceId]=$this->scope($request,$businessId,$access);
        $from=$request->query('from',now()->subDays(29)->toDateString()); $to=$request->query('to',now()->toDateString());
        validator(['from'=>$from,'to'=>$to],['from'=>['required','date_format:Y-m-d'],'to'=>['required','date_format:Y-m-d','after_or_equal:from']])->validate();
        $cases=DB::table('f8_complaint_cases')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->whereDate('occurred_at','>=',$from)->whereDate('occurred_at','<=',$to)->get();
        $resolved=$cases->filter(fn($c)=>$c->resolved_at!==null && $c->acknowledged_at!==null);
        $durations=$resolved->map(fn($c)=>max(0,strtotime($c->resolved_at)-strtotime($c->acknowledged_at)))->sort()->values();
        $median=$durations->isEmpty()?null:($durations->count()%2?(int)$durations[intdiv($durations->count(),2)]:(int)round(($durations[intdiv($durations->count(),2)-1]+$durations[intdiv($durations->count(),2)])/2));
        $themes=$cases->groupBy('issue_category')->map(function($items,$category){
            return ['category'=>$category,'count'=>$items->count(),'case_ids'=>$items->pluck('id')->values()];
        })->filter(fn($item)=>$item['count']>=5)->values();
        return response()->json(['data'=>[
            'period'=>['from'=>$from,'to'=>$to],'total_cases'=>$cases->count(),
            'open_cases'=>$cases->whereNotIn('status',['RESOLVED','CLOSED','DISMISSED'])->count(),
            'resolved_cases'=>$cases->whereIn('status',['RESOLVED','CLOSED'])->count(),
            'review_required'=>$cases->where('review_required',true)->count(),
            'median_resolution_seconds'=>$median,'resolution_sample_count'=>$durations->count(),
            'resolution_denominator'=>$cases->count(),'unresolved_ageing_count'=>$cases->whereNotIn('status',['RESOLVED','CLOSED','DISMISSED'])->count(),
            'themes'=>$themes,'theme_minimum_cases'=>5,
        ]]);
    }

    public function importCsv(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit)
    {
        [$workspaceId,$userId]=$this->scope($request,$businessId,$access);
        $file=$request->validate(['file'=>['required','file','mimes:csv,txt','max:5120']])['file'];
        $h=fopen($file->getRealPath(),'rb'); abort_if($h===false,422,'CSV unreadable.');
        $headers=fgetcsv($h); if(!is_array($headers)){fclose($h);abort(422,'CSV is empty.');}
        $headers=array_map(fn($v)=>strtolower(trim((string)$v)),$headers);
        if(count($headers)!==count(array_unique($headers))){fclose($h);abort(422,'CSV headers must be unique.');}
        $required=['occurred_at','channel','original_text'];
        if(array_diff($required,$headers)){fclose($h);abort(422,'CSV headers must include occurred_at, channel and original_text.');}
        $rows=[];$line=1;
        while(($values=fgetcsv($h))!==false){
            $line++; if(count($rows)>=500){fclose($h);abort(422,'Maximum 500 cases per import.');}
            if($values===[null]||count(array_filter($values,fn($v)=>trim((string)$v)!==''))===0)continue;
            if(count($values)!==count($headers)){fclose($h);abort(422,"CSV row {$line} has invalid column count.");}
            $row=array_combine($headers,$values);
            validator($row,[
                'occurred_at'=>['required','date'],'channel'=>['required','in:'.implode(',',self::CHANNELS)],
                'original_text'=>['required','string','min:3','max:12000'],'source_reference'=>['nullable','max:160'],
                'customer_reference'=>['nullable','max:160'],'product_reference'=>['nullable','max:160'],
                'issue_category'=>['nullable','in:'.implode(',',self::CATEGORIES)],'severity'=>['nullable','in:'.implode(',',self::SEVERITIES)],
            ])->validate();
            $rows[]=$row;
        }
        fclose($h); abort_if($rows===[],422,'CSV contains no complaint cases.');
        $created=[]; DB::transaction(function()use($rows,$workspaceId,$businessId,$userId,&$created):void{
            foreach($rows as $row){
                $sourceReference=$row['source_reference']??null;
                if($sourceReference!==null && DB::table('f8_complaint_cases')->where('workspace_id',$workspaceId)->where('business_id',$businessId)->where('source_type','CSV')->where('source_reference',$sourceReference)->exists()) abort(409,'A complaint with this source reference already exists.');
                $data=['source_type'=>'CSV','source_reference'=>$sourceReference,'occurred_at'=>$row['occurred_at'],
                    'channel'=>$row['channel'],'original_text'=>$row['original_text'],'customer_reference'=>$row['customer_reference']??null,
                    'product_reference'=>$row['product_reference']??null,'issue_category'=>$row['issue_category']??null,'severity'=>$row['severity']??'MEDIUM'];
                $classification=$this->classify($data['original_text']);$id=(string)Str::uuid();
                DB::table('f8_complaint_cases')->insert([
                    'id'=>$id,'workspace_id'=>$workspaceId,'business_id'=>$businessId,'source_type'=>'CSV','source_reference'=>$data['source_reference'],
                    'occurred_at'=>$data['occurred_at'],'channel'=>$data['channel'],'original_text'=>$data['original_text'],
                    'customer_reference'=>$data['customer_reference'],'product_reference'=>$data['product_reference'],
                    'issue_category'=>$data['issue_category']??$classification['category'],'severity'=>$data['severity'],
                    'status'=>'NEW','classification_label'=>$classification['label'],'sentiment_label'=>null,
                    'classification_confidence'=>$classification['confidence'],'classifier_version'=>'rules-v1',
                    'review_required'=>$classification['confidence']<0.85,'created_by_user_id'=>$userId,'created_at'=>now(),'updated_at'=>now(),
                ]);
                $this->event($workspaceId,$businessId,$id,$userId,'CREATED',null,'NEW',null);$created[]=$id;
            }
        });
        $audit->record('f8.cases.csv_imported',$workspaceId,$userId,['business_id'=>$businessId,'count'=>count($created),'case_ids'=>$created]);
        return response()->json(['data'=>['imported_count'=>count($created),'case_ids'=>$created]],201);
    }

    private function classify(string $text): array
    {
        $t=mb_strtolower($text);
        $rules=[
            'PRODUCT_QUALITY'=>['broken','damaged','defective','quality','spoiled','expired'],
            'WRONG_ITEM'=>['wrong item','incorrect item','different item'],
            'MISSING_ITEM'=>['missing','not included','short delivered'],
            'PRICING_BILLING'=>['overcharged','billing','charged twice','price'],
            'DELIVERY_WAIT'=>['late','delay','waiting','not delivered'],
            'STAFF_SERVICE'=>['rude','staff','service','behaviour'],
            'REFUND_RETURN'=>['refund','return','replacement'],
            'CLEANLINESS_SAFETY'=>['dirty','unsafe','hygiene','cleanliness'],
            'COMMUNICATION'=>['no response','not responding','communication'],
        ];
        $matches=[];foreach($rules as $category=>$words)foreach($words as $word)if(str_contains($t,$word))$matches[$category]=($matches[$category]??0)+1;
        arsort($matches);$category=array_key_first($matches);$count=$category===null?0:$matches[$category];
        $confidence=$count===0?0.0:min(0.95,0.60+($count*0.12));
        return ['category'=>$category??'UNCLASSIFIED','label'=>$category,'confidence'=>number_format($confidence,4,'.','')];
    }

    private function present(object $case,bool $full): array
    {
        $row=(array)$case;
        if(!$full){$row['original_text']=null;$row['customer_reference']=$this->mask($row['customer_reference']??null);}
        return $row;
    }

    private function mask(?string $value): ?string
    {
        if($value===null)return null;
        return preg_replace('/(?<=.).(?=.*@)/u','*',$value) ?? '***';
    }

    private function event(string $workspace,string $business,string $case,string $actor,string $type,?string $previous,?string $next,?string $reason):void
    {
        DB::table('f8_complaint_case_events')->insert(['id'=>(string)Str::uuid(),'workspace_id'=>$workspace,'business_id'=>$business,
            'case_id'=>$case,'actor_user_id'=>$actor,'event_type'=>$type,'previous_status'=>$previous,'new_status'=>$next,
            'reason'=>$reason,'metadata'=>null,'created_at'=>now()]);
    }

    private function scope(Request $request,string $businessId,WorkspaceBusinessAccess $access):array
    {
        $workspace=(string)$request->attributes->get('workspace_id');$membership=$request->attributes->get('workspace_membership');
        $user=(string)$request->user()->id;
        abort_unless($access->allows($workspace,$user,(string)$membership->role_key,$businessId),404);
        abort_unless(DB::table('businesses')->where('workspace_id',$workspace)->where('id',$businessId)->where('status','ACTIVE')->exists(),404);
        return [$workspace,$user];
    }
}
