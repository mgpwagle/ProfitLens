<?php
namespace App\BusinessObjects\Features;

use App\BusinessObjects\AbstractFeatureBusinessObject;
use App\BusinessObjects\TableBusinessObjectRegistry;
use App\Services\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class F1ProfitLeakageBusinessObject extends AbstractFeatureBusinessObject
{
    protected function ownedTables(): array { return ['f1_observations','f1_settings','f1_alert_actions','f1_alert_action_events']; }
    public function allowsBusinessAccess(string $workspace,string $user,string $role,string $business): bool
    { if(in_array(strtoupper($role),['OWNER','ADMIN'],true)) return true; return app(TableBusinessObjectRegistry::class)->get('workspace_business_access')->find(['workspace_id'=>$workspace,'user_id'=>$user],['business_id'=>$business])!==null; }
    public function assertBusiness(string $workspace,string $business): void
    { abort_unless(app(TableBusinessObjectRegistry::class)->get('businesses')->find(['workspace_id'=>$workspace],['id'=>$business,'status'=>'ACTIVE'])!==null,404); }
    public function observations(string $workspace,string $business,array $filters=[],array $orders=[],int $limit=2000): Collection
    { return $this->queryTable('f1_observations',['workspace_id'=>$workspace,'business_id'=>$business],$filters,$orders,$limit); }
    public function createObservation(array $row,AuditLogger $audit,string $workspace,string $user,string $event): object
    { $t=$this->table('f1_observations');$t->transaction(function()use($t,$row,$audit,$workspace,$user,$event){$t->create($row);$audit->record($event,$workspace,$user,['business_id'=>$row['business_id'],'observation_id'=>$row['id']]);});return $t->find(['workspace_id'=>$workspace,'business_id'=>$row['business_id']],['id'=>$row['id']]); }
    public function importObservations(array $rows,string $workspace,string $business,string $user,string $source,AuditLogger $audit,string $event): array
    { $t=$this->table('f1_observations');$ids=[];$t->transaction(function()use($t,$rows,$workspace,$business,$user,$source,$audit,$event,&$ids){foreach($rows as $d){$id=(string)Str::uuid();$ids[]=$id;$t->create(['id'=>$id,'workspace_id'=>$workspace,'business_id'=>$business,'event_type'=>$d['event_type'],'occurred_on'=>$d['occurred_on'],'product_name'=>$d['product_name']??null,'category_name'=>$d['category_name']??null,'supplier_name'=>$d['supplier_name']??null,'quantity'=>$d['quantity']??null,'stock_adjustment_direction'=>$d['stock_adjustment_direction']??null,'unit_cost'=>$d['unit_cost']??null,'unit_price'=>$d['unit_price']??null,'amount'=>$d['amount']??null,'currency'=>strtoupper($d['currency']??'INR'),'reference'=>$d['reference']??null,'notes'=>$d['notes']??null,'source_type'=>$source,'created_by_user_id'=>$user,'created_at'=>now(),'updated_at'=>now()]);}$audit->record($event,$workspace,$user,['business_id'=>$business,'count'=>count($ids)]);});return $ids; }
    public function getSettings(string $workspace,string $business): ?object
    { return $this->findTable('f1_settings',['workspace_id'=>$workspace,'business_id'=>$business],['business_id'=>$business]); }
    public function saveSettings(string $workspace,string $business,string $user,array $data,AuditLogger $audit): void
    { $t=$this->table('f1_settings');$old=$this->getSettings($workspace,$business);$thresholds=array_key_exists('custom_thresholds',$data)?$data['custom_thresholds']:($old?->custom_thresholds?json_decode($old->custom_thresholds,true):[]);$t->upsert(['workspace_id'=>$workspace,'business_id'=>$business],['id'=>$old->id??(string)Str::uuid(),'custom_thresholds'=>json_encode($thresholds),'minimum_samples'=>$data['minimum_samples']??$old->minimum_samples??3,'updated_by_user_id'=>$user,'created_at'=>$old->created_at??now(),'updated_at'=>now()]);$audit->record('f1.settings.updated',$workspace,$user,['business_id'=>$business]); }
    public function actions(string $workspace,string $business): Collection
    { return $this->queryTable('f1_alert_actions',['workspace_id'=>$workspace,'business_id'=>$business],[],[],2000)->keyBy('alert_key'); }
    public function historyEvents(string $workspace,string $business,string $alert): Collection
    { return $this->queryTable('f1_alert_action_events',['workspace_id'=>$workspace,'business_id'=>$business,'alert_key'=>$alert],[],[['created_at','desc']],100); }
    public function isActiveMember(string $workspace,string $user): bool
    { return app(TableBusinessObjectRegistry::class)->get('workspace_memberships')->find(['workspace_id'=>$workspace,'user_id'=>$user],['user_id'=>$user,'status'=>'ACTIVE'])!==null; }
    public function saveAlertAction(string $workspace,string $business,string $alert,string $user,array $data,AuditLogger $audit): void
    { $a=$this->table('f1_alert_actions');$e=$this->table('f1_alert_action_events');$now=now();$a->transaction(function()use($a,$e,$workspace,$business,$alert,$user,$data,$audit,$now){$a->upsert(['workspace_id'=>$workspace,'business_id'=>$business,'alert_key'=>$alert],['id'=>(string)Str::uuid(),'action'=>$data['action'],'assigned_to_user_id'=>$data['assigned_to_user_id']??null,'reason'=>$data['reason']??null,'note'=>$data['note']??null,'acted_by_user_id'=>$user,'created_at'=>$now,'updated_at'=>$now]);$e->create(['id'=>(string)Str::uuid(),'workspace_id'=>$workspace,'business_id'=>$business,'alert_key'=>$alert,'action'=>$data['action'],'assigned_to_user_id'=>$data['assigned_to_user_id']??null,'reason'=>$data['reason']??null,'note'=>$data['note']??null,'acted_by_user_id'=>$user,'created_at'=>$now]);$audit->record('f1.alert.'.$data['action'],$workspace,$user,['business_id'=>$business,'alert_key'=>$alert]);}); }
}