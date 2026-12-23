<?php
namespace App\Repositories;
use App\Services\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class F1ProfitLeakageRepository
{
    public function __construct(private readonly AuditLogger $audit) {}
    public function allowsBusinessAccess(string $workspace,string $user,string $business): bool
    { return DB::table('workspace_business_access')->where('workspace_id',$workspace)->where('user_id',$user)->where('business_id',$business)->exists(); }
    public function businessExists(string $workspace,string $business): bool
    { return DB::table('businesses')->where('workspace_id',$workspace)->where('id',$business)->where('status','ACTIVE')->exists(); }
    public function isActiveMember(string $workspace,string $user): bool
    { return DB::table('workspace_memberships')->where('workspace_id',$workspace)->where('user_id',$user)->where('status','ACTIVE')->exists(); }
    public function observations(string $workspace,string $business,array $filters=[],array $orders=[],int $limit=2000,int $offset=0): Collection
    {
        $query=DB::table('f1_observations')->where('workspace_id',$workspace)->where('business_id',$business);
        foreach($filters as $filter) {
            if(!is_array($filter)||count($filter)!==3) continue;
            [$column,$operator,$value]=$filter;
            if(!in_array($column,['id','event_type','product_name','occurred_on'],true)||!in_array(strtolower($operator),['=','>=','<=','like'],true)) continue;
            $query->where($column,$operator,$value);
        }
        $allowed=['occurred_on','created_at','updated_at','event_type','product_name','id'];
        foreach($orders as $order) { [$column,$direction]=array_pad($order,2,'asc'); if(in_array($column,$allowed,true)&&in_array(strtolower($direction),['asc','desc'],true)) $query->orderBy($column,strtolower($direction)); }
        return $query->limit(max(1,min($limit,2000)))->offset(max(0,$offset))->get();
    }
    public function findObservation(string $workspace,string $business,string $id): ?object
    { return DB::table('f1_observations')->where('workspace_id',$workspace)->where('business_id',$business)->where('id',$id)->first(); }
    public function createObservation(array $row,string $workspace,string $user,string $event): object
    {
        DB::transaction(function()use($row,$workspace,$user,$event):void { DB::table('f1_observations')->insert($row); $this->audit->record($event,$workspace,$user,['business_id'=>$row['business_id'],'observation_id'=>$row['id']]); },3);
        return $this->findObservation($workspace,$row['business_id'],$row['id']);
    }
    public function importObservations(array $rows,string $workspace,string $business,string $user,string $source,string $event): array
    {
        $ids=[];
        DB::transaction(function()use($rows,$workspace,$business,$user,$source,$event,&$ids):void {
            foreach($rows as $data) { $id=(string)Str::uuid(); $ids[]=$id; DB::table('f1_observations')->insert([
                'id'=>$id,'workspace_id'=>$workspace,'business_id'=>$business,'event_type'=>$data['event_type'],'occurred_on'=>$data['occurred_on'],
                'product_name'=>$data['product_name']??null,'category_name'=>$data['category_name']??null,'supplier_name'=>$data['supplier_name']??null,
                'quantity'=>$data['quantity']??null,'stock_adjustment_direction'=>$data['stock_adjustment_direction']??null,
                'unit_cost'=>$data['unit_cost']??null,'unit_price'=>$data['unit_price']??null,'amount'=>$data['amount']??null,
                'currency'=>strtoupper($data['currency']??'INR'),'reference'=>$data['reference']??null,'notes'=>$data['notes']??null,
                'source_type'=>$source,'created_by_user_id'=>$user,'created_at'=>now(),'updated_at'=>now()
            ]); }
            $this->audit->record($event,$workspace,$user,['business_id'=>$business,'count'=>count($ids)]);
        },3);
        return $ids;
    }
    public function getSettings(string $workspace,string $business): ?object
    { return DB::table('f1_settings')->where('workspace_id',$workspace)->where('business_id',$business)->first(); }
    public function saveSettings(string $workspace,string $business,string $user,array $data): void
    {
        DB::transaction(function()use($workspace,$business,$user,$data):void {
            $old=DB::table('f1_settings')->where('workspace_id',$workspace)->where('business_id',$business)->lockForUpdate()->first();
            $thresholds=array_key_exists('custom_thresholds',$data)?$data['custom_thresholds']:($old?->custom_thresholds?json_decode($old->custom_thresholds,true):[]);
            $values=['custom_thresholds'=>json_encode($thresholds),'minimum_samples'=>$data['minimum_samples']??$old->minimum_samples??3,'updated_by_user_id'=>$user,'updated_at'=>now()];
            if($old===null) DB::table('f1_settings')->insert(array_merge($values,['id'=>(string)Str::uuid(),'workspace_id'=>$workspace,'business_id'=>$business,'created_at'=>now()]));
            else DB::table('f1_settings')->where('workspace_id',$workspace)->where('business_id',$business)->update($values);
            $this->audit->record('f1.settings.updated',$workspace,$user,['business_id'=>$business]);
        },3);
    }
    public function actions(string $workspace,string $business): Collection
    { return DB::table('f1_alert_actions')->where('workspace_id',$workspace)->where('business_id',$business)->limit(2000)->get(); }
    public function historyEvents(string $workspace,string $business,string $alert): Collection
    { return DB::table('f1_alert_action_events')->where('workspace_id',$workspace)->where('business_id',$business)->where('alert_key',$alert)->orderByDesc('created_at')->limit(100)->get(); }
    public function saveAlertAction(string $workspace,string $business,string $alert,string $user,array $data): void
    {
        DB::transaction(function()use($workspace,$business,$alert,$user,$data):void {
            $now=now(); $scope=['workspace_id'=>$workspace,'business_id'=>$business,'alert_key'=>$alert];
            $values=['action'=>$data['action'],'assigned_to_user_id'=>$data['assigned_to_user_id']??null,'reason'=>$data['reason']??null,'note'=>$data['note']??null,'acted_by_user_id'=>$user,'updated_at'=>$now];
            $existing=DB::table('f1_alert_actions')->where($scope)->lockForUpdate()->first();
            if($existing===null) DB::table('f1_alert_actions')->insert(array_merge($scope,$values,['id'=>(string)Str::uuid(),'created_at'=>$now]));
            else DB::table('f1_alert_actions')->where($scope)->update($values);
            DB::table('f1_alert_action_events')->insert(array_merge($scope,array_diff_key($values,['updated_at'=>true]),['id'=>(string)Str::uuid(),'created_at'=>$now]));
            $this->audit->record('f1.alert.'.$data['action'],$workspace,$user,['business_id'=>$business,'alert_key'=>$alert]);
        },3);
    }
    public function updateManualObservation(string $workspace,string $business,string $id,array $changes,string $actor): array
    {
        return DB::transaction(function()use($workspace,$business,$id,$changes,$actor):array {
            $row=DB::table('f1_observations')->where('workspace_id',$workspace)->where('business_id',$business)->where('id',$id)->lockForUpdate()->first();
            if($row===null) return ['status'=>'NOT_FOUND'];
            if(($row->source_type??'MANUAL')!=='MANUAL') return ['status'=>'READ_ONLY'];
            $changes['updated_at']=now();
            $count=DB::table('f1_observations')->where('workspace_id',$workspace)->where('business_id',$business)->where('id',$id)->update($changes);
            // A no-op update may report zero affected rows; the locked tenant-scoped row still exists.
            $this->audit->record('f1.observation.updated',$workspace,$actor,['business_id'=>$business,'observation_id'=>$id]);
            return ['status'=>'UPDATED','row'=>$this->findObservation($workspace,$business,$id)];
        },3);
    }
    public function deleteManualObservation(string $workspace,string $business,string $id,string $actor): string
    {
        return DB::transaction(function()use($workspace,$business,$id,$actor):string {
            $row=DB::table('f1_observations')->where('workspace_id',$workspace)->where('business_id',$business)->where('id',$id)->lockForUpdate()->first();
            if($row===null) return 'NOT_FOUND';
            if(($row->source_type??'MANUAL')!=='MANUAL') return 'READ_ONLY';
            $count=DB::table('f1_observations')->where('workspace_id',$workspace)->where('business_id',$business)->where('id',$id)->delete();
            if($count!==1) return 'CONFLICT';
            $this->audit->record('f1.observation.deleted',$workspace,$actor,['business_id'=>$business,'observation_id'=>$id]);
            return 'DELETED';
        },3);
    }
}
