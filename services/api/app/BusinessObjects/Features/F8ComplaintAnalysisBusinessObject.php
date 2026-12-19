<?php
namespace App\BusinessObjects\Features;

use App\BusinessObjects\AbstractFeatureBusinessObject;
use App\BusinessObjects\TableBusinessObjectRegistry;
use App\Domain\Exceptions\F8ComplaintRuleViolation;
use App\Repositories\F8ComplaintAnalysisRepository;
use App\Services\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class F8ComplaintAnalysisBusinessObject extends AbstractFeatureBusinessObject
{
    public function __construct(TableBusinessObjectRegistry $tables, private readonly F8ComplaintAnalysisRepository $repository)
    {
        parent::__construct($tables);
    }

    protected function ownedTables(): array
    {
        return ['f8_complaint_cases', 'f8_complaint_case_events', 'businesses', 'workspace_business_access'];
    }
    public function allowsBusinessAccess(string $workspace,string $user,string $role,string $business): bool
    { return in_array(strtoupper($role),['OWNER','ADMIN'],true) || $this->repository->businessAccess($workspace,$user)->contains($business); }
    public function assertBusiness(string $workspace,string $business): void
    { if(!$this->repository->businessExists($workspace,$business)) throw new F8ComplaintRuleViolation('NOT_FOUND','Business not found.',404); }
    public function classify(string $text): array
    {
        $t=mb_strtolower($text);$rules=['PRODUCT_QUALITY'=>['broken','damaged','defective','quality','spoiled','expired'],'WRONG_ITEM'=>['wrong item','incorrect item','different item'],'MISSING_ITEM'=>['missing','not included','short delivered'],'PRICING_BILLING'=>['overcharged','billing','charged twice','price'],'DELIVERY_WAIT'=>['late','delay','waiting','not delivered'],'STAFF_SERVICE'=>['rude','staff','service','behaviour'],'REFUND_RETURN'=>['refund','return','replacement'],'CLEANLINESS_SAFETY'=>['dirty','unsafe','hygiene','cleanliness'],'COMMUNICATION'=>['no response','not responding','communication']];
        $matches=[];foreach($rules as $category=>$words)foreach($words as $word)if(str_contains($t,$word))$matches[$category]=($matches[$category]??0)+1;
        arsort($matches);$category=array_key_first($matches);$count=$category===null?0:$matches[$category];$confidence=$count===0?0.0:min(.95,.60+($count*.12));
        return ['category'=>$category??'UNCLASSIFIED','label'=>$category,'confidence'=>number_format($confidence,4,'.','')];
    }
    private function present(object $case,bool $full): array
    { $row=(array)$case;if(!$full){$row['original_text']=null;$row['customer_reference']=$this->mask($row['customer_reference']??null);}return $row; }
    private function mask(?string $value): ?string
    { if($value===null)return null;return preg_replace('/(?<=.).(?=.*@)/u','*',$value)??'***'; }
    private function event(string $w,string $b,string $c,string $u,string $type,?string $prev,?string $next,?string $reason): void
    { $this->repository->insertEvent(['id'=>(string)Str::uuid(),'workspace_id'=>$w,'business_id'=>$b,'case_id'=>$c,'actor_user_id'=>$u,'event_type'=>$type,'previous_status'=>$prev,'new_status'=>$next,'reason'=>$reason,'metadata'=>null,'created_at'=>now()]); }
    private function caseRow(string $w,string $b,string $id): ?object { return $this->repository->case($w,$b,$id); }
    public function index(string $w,string $b,array $filters): Collection
    { return $this->repository->cases($w,$b)->filter(function($c)use($filters){if(!empty($filters['status'])&&$c->status!==$filters['status'])return false;if(!empty($filters['category'])&&$c->issue_category!==$filters['category'])return false;if(!empty($filters['from'])&&substr((string)$c->occurred_at,0,10)<$filters['from'])return false;if(!empty($filters['to'])&&substr((string)$c->occurred_at,0,10)>$filters['to'])return false;return true;})->take(300)->map(fn($c)=>$this->present($c,false))->values(); }
    private function attributes(string $id,string $w,string $b,string $u,array $d,array $cl,string $source): array
    { return ['id'=>$id,'workspace_id'=>$w,'business_id'=>$b,'source_type'=>$source,'source_reference'=>$d['source_reference']??null,'occurred_at'=>$d['occurred_at'],'channel'=>$d['channel'],'original_text'=>$d['original_text'],'customer_reference'=>$d['customer_reference']??null,'product_reference'=>$d['product_reference']??null,'issue_category'=>$d['issue_category']??$cl['category'],'severity'=>$d['severity']??'MEDIUM','status'=>'NEW','classification_label'=>$cl['label'],'sentiment_label'=>null,'classification_confidence'=>$cl['confidence'],'classifier_version'=>'rules-v1','review_required'=>$cl['confidence']<.85,'created_by_user_id'=>$u,'created_at'=>now(),'updated_at'=>now()]; }
    public function createCase(string $w,string $b,string $u,array $d,AuditLogger $audit): object
    {
        $id=(string)Str::uuid();$cl=$this->classify($d['original_text']);
        $this->repository->transaction(function()use($w,$b,$u,$d,$cl,$id){if(!empty($d['source_reference'])&&$this->repository->sourceExists($w,$b,$d['source_type']??'MANUAL',$d['source_reference']))throw new F8ComplaintRuleViolation('DUPLICATE_SOURCE','This source reference has already been imported.',409);$this->repository->insertCase($this->attributes($id,$w,$b,$u,$d,$cl,$d['source_type']??'MANUAL'));$this->event($w,$b,$id,$u,'CREATED',null,'NEW',null);});
        $audit->record('f8.case.created',$w,$u,['business_id'=>$b,'case_id'=>$id]);return $this->caseRow($w,$b,$id);
    }
    public function showCase(string $w,string $b,string $id): array
    { $case=$this->caseRow($w,$b,$id);if(!$case)throw new F8ComplaintRuleViolation('NOT_FOUND','Complaint case not found.',404);return ['case'=>$this->present($case,true),'events'=>$this->repository->events($w,$b,$id)]; }
    public function updateCase(string $w,string $b,string $id,string $u,array $d,AuditLogger $audit): array
    { if($d===[])throw new F8ComplaintRuleViolation('EMPTY_CORRECTION','No correction fields supplied.');$case=$this->caseRow($w,$b,$id);if(!$case)throw new F8ComplaintRuleViolation('NOT_FOUND','Complaint case not found.',404);$updates=$d+['updated_at'=>now()];if(array_key_exists('issue_category',$d))$updates['review_required']=false;$this->repository->updateCase($w,$b,$id,$updates);$this->event($w,$b,$id,$u,'CORRECTED',$case->status,$case->status,'Structured fields corrected');$audit->record('f8.case.corrected',$w,$u,['business_id'=>$b,'case_id'=>$id,'fields'=>array_keys($d)]);return $this->present($this->caseRow($w,$b,$id),true); }
    public function changeStatus(string $w,string $b,string $id,string $u,array $d,AuditLogger $audit): array
    {
        $result=$this->repository->transaction(function()use($w,$b,$id,$u,$d){$case=$this->caseRow($w,$b,$id);if(!$case)throw new F8ComplaintRuleViolation('NOT_FOUND','Complaint case not found.',404);$next=$d['action'];if(in_array($next,['DISMISSED','REOPENED'],true)&&empty($d['reason']))throw new F8ComplaintRuleViolation('REASON_REQUIRED','A reason is required.');if($next==='RESOLVED'&&empty($d['resolution_summary']))throw new F8ComplaintRuleViolation('RESOLUTION_REQUIRED','A resolution summary is required.');$allowed=['NEW'=>['ACKNOWLEDGED','IN_PROGRESS','DISMISSED'],'ACKNOWLEDGED'=>['IN_PROGRESS','AWAITING_CUSTOMER','RESOLVED','DISMISSED'],'IN_PROGRESS'=>['AWAITING_CUSTOMER','RESOLVED','DISMISSED'],'AWAITING_CUSTOMER'=>['IN_PROGRESS','RESOLVED','DISMISSED'],'RESOLVED'=>['CLOSED','REOPENED'],'CLOSED'=>['REOPENED'],'REOPENED'=>['ACKNOWLEDGED','IN_PROGRESS','DISMISSED'],'DISMISSED'=>[]];if(!in_array($next,$allowed[$case->status]??[],true))throw new F8ComplaintRuleViolation('INVALID_TRANSITION','This complaint status transition is not allowed.',409);$now=now();$u2=['status'=>$next,'updated_at'=>$now];if($next==='ACKNOWLEDGED'&&!$case->acknowledged_at)$u2['acknowledged_at']=$now;if($next==='RESOLVED'){$u2['resolved_at']=$now;$u2['resolution_summary']=$d['resolution_summary'];}if($next==='CLOSED')$u2['closed_at']=$now;if($next==='REOPENED'){$u2['resolved_at']=null;$u2['closed_at']=null;}$this->repository->updateCase($w,$b,$id,$u2);$this->event($w,$b,$id,$u,'STATUS_CHANGED',$case->status,$next,$d['reason']??null);return ['from'=>$case->status,'to'=>$next];});
        $audit->record('f8.case.status_changed',$w,$u,['business_id'=>$b,'case_id'=>$id,'from'=>$result['from'],'to'=>$result['to']]);return ['case_id'=>$id,'status'=>$result['to']];
    }
    public function dashboard(string $w,string $b,string $from,string $to): array
    { $cases=$this->repository->cases($w,$b)->filter(fn($c)=>substr((string)$c->occurred_at,0,10)>=$from&&substr((string)$c->occurred_at,0,10)<=$to);$resolved=$cases->filter(fn($c)=>$c->resolved_at!==null&&$c->acknowledged_at!==null);$durations=$resolved->map(fn($c)=>max(0,strtotime($c->resolved_at)-strtotime($c->acknowledged_at)))->sort()->values();$n=$durations->count();$median=$n===0?null:($n%2?(int)$durations[intdiv($n,2)]:(int)round(($durations[intdiv($n,2)-1]+$durations[intdiv($n,2)])/2));$themes=$cases->groupBy('issue_category')->map(fn($items,$category)=>['category'=>$category,'count'=>$items->count(),'case_ids'=>$items->pluck('id')->values()])->filter(fn($item)=>$item['count']>=5)->values();$open=$cases->whereNotIn('status',['RESOLVED','CLOSED','DISMISSED']);return ['period'=>['from'=>$from,'to'=>$to],'total_cases'=>$cases->count(),'open_cases'=>$open->count(),'resolved_cases'=>$cases->whereIn('status',['RESOLVED','CLOSED'])->count(),'review_required'=>$cases->where('review_required',true)->count(),'median_resolution_seconds'=>$median,'resolution_sample_count'=>$n,'resolution_denominator'=>$cases->count(),'unresolved_ageing_count'=>$open->count(),'themes'=>$themes,'theme_minimum_cases'=>5]; }
    public function importCases(string $w,string $b,string $u,array $rows,AuditLogger $audit): array
    { $ids=[];$this->repository->transaction(function()use($w,$b,$u,$rows,&$ids){foreach($rows as $row){$ref=$row['source_reference']??null;if($ref!==null&&$this->repository->sourceExists($w,$b,'CSV',$ref))throw new F8ComplaintRuleViolation('DUPLICATE_SOURCE','A complaint with this source reference already exists.',409);$cl=$this->classify($row['original_text']);$id=(string)Str::uuid();$this->repository->insertCase($this->attributes($id,$w,$b,$u,$row,$cl,'CSV'));$this->event($w,$b,$id,$u,'CREATED',null,'NEW',null);$ids[]=$id;}});$audit->record('f8.cases.csv_imported',$w,$u,['business_id'=>$b,'count'=>count($ids),'case_ids'=>$ids]);return $ids; }
}
