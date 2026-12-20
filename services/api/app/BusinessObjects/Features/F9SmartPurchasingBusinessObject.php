<?php

namespace App\BusinessObjects\Features;

use App\BusinessObjects\AbstractFeatureBusinessObject;
use App\Domain\Exceptions\DomainRuleViolation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Database\QueryException;

/**
 * Smart Purchasing domain operations. All persistence is routed through the
 * canonical table BOs; this class contains the F9 rules and calculations.
 */
final class F9SmartPurchasingBusinessObject extends AbstractFeatureBusinessObject
{
    private const SCALE = 1000000;

    protected function ownedTables(): array
    {
        return ['businesses','f9_planning_items','f9_demand_observations','f9_stock_snapshots','f9_inbound_supplies','f9_supplier_constraints','f9_recommendation_snapshots','f9_owner_decisions','f9_planning_settings'];
    }

    private function scope(string $workspaceId,string $businessId): array { return ['workspace_id'=>$workspaceId,'business_id'=>$businessId]; }
    private function requireDomain(bool $condition, string $message, int $status, string $code): void
    {
        if (! $condition) { throw new DomainRuleViolation($message, $status, $code); }
    }
    public function assertItem(string $w,string $b,string $id): object
    {
        $item=$this->findTable('f9_planning_items',$this->scope($w,$b),['id'=>$id,'active'=>true]);
        $this->requireDomain($item !== null, 'Planning item not found.', 404, 'NOT_FOUND');
        return $item;
    }
    public function activeBusiness(string $w,string $b): bool { return $this->findTable('businesses',['workspace_id'=>$w],['id'=>$b,'status'=>'ACTIVE']) !== null; }
    public function settings(string $w,string $b): object|array
    {
        $settings=$this->queryTable('f9_planning_settings',$this->scope($w,$b),[],[],1)->first();
        if($settings===null) return [
            'review_period_days'=>7,'safety_stock_base'=>'0.000000','demand_lookback_days'=>30,
            'stale_demand_days'=>7,'stale_stock_days'=>7,'is_default'=>true
        ];
        if(isset($settings->safety_stock_base)) $settings->safety_stock_base=number_format((float)$settings->safety_stock_base,6,'.','');
        return $settings;
    }
    public function saveSettings(string $w,string $b,string $user,array $data): object|array
    {
        $scope=$this->scope($w,$b); $existing=$this->queryTable('f9_planning_settings',$scope,[],[],1)->first();
        $values=$data+['updated_by_user_id'=>$user,'updated_at'=>now()];
        if($existing) $this->updateTableRow('f9_planning_settings',$scope,['id'=>$existing->id],$values);
        else $this->createTableRow('f9_planning_settings',$values+['id'=>(string)Str::uuid(),'workspace_id'=>$w,'business_id'=>$b,'created_at'=>now()]);
        return $this->settings($w,$b);
    }
    public function items(string $w,string $b): Collection { return $this->queryTable('f9_planning_items',$this->scope($w,$b),[['active','=',true]],[['name','asc']],500); }
    public function createItem(string $w,string $b,string $u,array $d): object
    {
        if(isset($d['sku']) && $this->queryTable('f9_planning_items',$this->scope($w,$b),[['sku','=',$d['sku']]],[],1)->isNotEmpty()) throw new DomainRuleViolation('SKU already exists in this business.', 409, 'CONFLICT');
        $id=(string)Str::uuid();
        $this->createTableRow('f9_planning_items',['id'=>$id,'workspace_id'=>$w,'business_id'=>$b,'name'=>$d['name'],'sku'=>$d['sku']??null,'base_unit'=>$d['base_unit'],'conversion_to_base'=>$d['conversion_to_base']??'1','external_product_reference'=>$d['external_product_reference']??null,'active'=>true,'created_by_user_id'=>$u,'created_at'=>now(),'updated_at'=>now()]);
        return $this->findTable('f9_planning_items',$this->scope($w,$b),['id'=>$id]);
    }
    public function createInput(string $table,string $w,string $b,string $u,string $itemId,array $data): object
    {
        $this->assertItem($w,$b,$itemId);
        $source=$data['source_reference']??null;
        if($source!==null && $this->queryTable($table,$this->scope($w,$b),[['source_type','=',$data['source_type']??'MANUAL'],['source_reference','=',$source]],[],1)->isNotEmpty()) throw new DomainRuleViolation('Source reference already exists.', 409, 'CONFLICT');
        $id=(string)Str::uuid(); $common=['id'=>$id,'workspace_id'=>$w,'business_id'=>$b,'planning_item_id'=>$itemId,'created_by_user_id'=>$u,'created_at'=>now()];
        $defaults=match($table) {
            'f9_demand_observations'=>['quantity_base'=>$data['quantity_base'],'observation_status'=>$data['observation_status']??'ACTIVE','period_start'=>$data['period_start'],'period_end'=>$data['period_end'],'source_type'=>$data['source_type']??'MANUAL','source_reference'=>$source,'observed_at'=>$data['observed_at']??now()],
            'f9_stock_snapshots'=>['location_reference'=>$data['location_reference']??'DEFAULT','on_hand_base'=>$data['on_hand_base'],'reserved_base'=>$data['reserved_base']??0,'blocked_base'=>$data['blocked_base']??0,'counted_at'=>$data['counted_at'],'source_type'=>$data['source_type']??'MANUAL','source_reference'=>$source],
            'f9_inbound_supplies'=>['supplier_name'=>$data['supplier_name']??null,'supplier_reference'=>$data['supplier_reference']??null,'quantity_base'=>$data['quantity_base'],'supply_status'=>$data['supply_status'],'expected_at'=>$data['expected_at']??null,'source_type'=>$data['source_type']??'MANUAL','source_reference'=>$source],
            'f9_supplier_constraints'=>['supplier_name'=>$data['supplier_name'],'lead_time_days'=>$data['lead_time_days']??null,'minimum_order_base'=>$data['minimum_order_base']??null,'order_multiple_base'=>$data['order_multiple_base']??null,'confirmed'=>$data['confirmed']??false,'valid_until'=>$data['valid_until']??null,'source_type'=>$data['source_type']??'MANUAL','source_reference'=>$source],
            default=>throw new \InvalidArgumentException('Unsupported F9 input table.')
        };
        $this->createTableRow($table,$common+$defaults);
        $row=$this->findTable($table,$this->scope($w,$b),['id'=>$id]);
        if($row!==null) foreach(['quantity_base','on_hand_base','reserved_base','blocked_base','minimum_order_base','order_multiple_base'] as $field) {
            if(isset($row->{$field})) $row->{$field}=number_format((float)$row->{$field},6,'.','');
        }
        return $row;
    }
    public function recommendation(string $w,string $b,string $itemId): array
    {
        $item=$this->assertItem($w,$b,$itemId); $business=$this->findTable('businesses',['workspace_id'=>$w],['id'=>$b]);
        $timezone=config('app.timezone'); $today=Carbon::now($timezone)->startOfDay();
        $s=$this->queryTable('f9_planning_settings',$this->scope($w,$b),[],[],1)->first();
        $lookback=(int)($s->demand_lookback_days??30); $staleDemand=(int)($s->stale_demand_days??7); $staleStock=(int)($s->stale_stock_days??7);
        $review=(int)($s->review_period_days??7); $safety=$this->micros((string)($s->safety_stock_base??'0')); $cutoff=$today->copy()->subDays($lookback-1);
        $obs=$this->queryTable('f9_demand_observations',$this->scope($w,$b),[['planning_item_id','=',$itemId],['observation_status','=','ACTIVE']], [['period_start','asc']],2000)
            ->filter(fn($o)=>Carbon::parse($o->period_start)->lte($today)&&Carbon::parse($o->period_end)->gte($cutoff))->values();
        $reasons=[];$covered=0;$demand=0;$last=null;$prev=null;
        foreach($obs as $o){$start=Carbon::parse($o->period_start)->max($cutoff);$end=Carbon::parse($o->period_end)->min($today);if($end->lt($start))continue;
            if($prev&&$start->lte($prev)){$reasons[]='OVERLAPPING_DEMAND_PERIODS';break;}
            if($prev&&$start->gt($prev->copy()->addDay()))$reasons[]='GAPS_IN_DEMAND_COVERAGE';
            $days=$start->diffInDays($end)+1;$full=Carbon::parse($o->period_start)->diffInDays(Carbon::parse($o->period_end))+1;
            $demand+=intdiv($this->micros((string)$o->quantity_base)*$days,max(1,$full));$covered+=$days;$prev=$end;$last=$o->observed_at;
        }
        if(!$covered)$reasons[]='NO_ITEM_LEVEL_DEMAND';
        if($last){$observed=Carbon::parse($last,$timezone);if($observed->gt($today->copy()->endOfDay()))$reasons[]='FUTURE_DEMAND_OBSERVATION';elseif($observed->lt($today->copy()->subDays($staleDemand)))$reasons[]='STALE_DEMAND_OBSERVATION';}
        if($covered<14)$reasons[]='INSUFFICIENT_DEMAND_COVERAGE';
        $stocks=$this->queryTable('f9_stock_snapshots',$this->scope($w,$b),[['planning_item_id','=',$itemId]],[['counted_at','desc']],2000);
        $locations=$stocks->pluck('location_reference')->unique()->count();if($locations>1)$reasons[]='MULTIPLE_LOCATIONS_REQUIRE_SEPARATE_PLANS';
        $stock=$locations===1?$stocks->first():null;$net=null;
        if(!$stock)$reasons[]='MISSING_STOCK_COUNT';else{$counted=Carbon::parse($stock->counted_at,$timezone);if($counted->gt($today->copy()->endOfDay()))$reasons[]='FUTURE_STOCK_COUNT';elseif($counted->copy()->startOfDay()->diffInDays($today,false)>$staleStock)$reasons[]='STALE_STOCK_COUNT';$net=$this->micros((string)$stock->on_hand_base)-$this->micros((string)$stock->reserved_base)-$this->micros((string)$stock->blocked_base);if($net<0)$reasons[]='NEGATIVE_AVAILABLE_STOCK';}
        $constraints=$this->queryTable('f9_supplier_constraints',$this->scope($w,$b),[['planning_item_id','=',$itemId],['confirmed','=',true]],[['created_at','desc']],500);
        $constraint=$constraints->first(fn($c)=>$c->valid_until===null||Carbon::parse($c->valid_until)->gte($today));
        if(!$constraint||$constraint->lead_time_days===null)$reasons[]='CONFIRMED_LEAD_TIME_REQUIRED';
        $daily=$covered?intdiv($demand,$covered):null;$lead=$constraint&&$constraint->lead_time_days!==null?(int)$constraint->lead_time_days:null;$inbound=0;
        $inbounds=$this->queryTable('f9_inbound_supplies',$this->scope($w,$b),[['planning_item_id','=',$itemId]],[],2000);
        foreach($inbounds as $row)if(in_array($row->supply_status,['CONFIRMED','IN_TRANSIT'],true)&&$row->expected_at&&Carbon::parse($row->expected_at)->betweenIncluded($today,$today->copy()->addDays(($lead??0)+7)))$inbound+=$this->micros((string)$row->quantity_base);
        $ready=!$reasons;$reorder=$target=$suggested=null;
        if($ready&&$daily!==null&&$net!==null&&$lead!==null){$reorder=$daily*$lead+$safety;$target=$daily*($lead+$review)+$safety;$suggested=max(0,$target-($net+$inbound));$multiple=$constraint->order_multiple_base!==null?$this->micros((string)$constraint->order_multiple_base):null;$moq=$constraint->minimum_order_base!==null?$this->micros((string)$constraint->minimum_order_base):null;if($suggested>0&&$moq!==null)$suggested=max($suggested,$moq);if($suggested>0&&$multiple!==null)$suggested=intdiv($suggested+$multiple-1,$multiple)*$multiple;}
        return ['item'=>['id'=>$item->id,'name'=>$item->name,'sku'=>$item->sku,'base_unit'=>$item->base_unit],'status'=>$ready?'READY':'NEEDS_SETUP','reason_codes'=>array_values(array_unique($reasons)),'formula_version'=>'f9-reorder-v2','inputs'=>['lookback_days'=>$lookback,'covered_demand_days'=>$covered,'observation_count'=>$obs->count(),'last_demand_observed_at'=>$last,'average_daily_demand'=>$daily===null?null:$this->quantity($daily),'stock_counted_at'=>$stock->counted_at??null,'net_stock_before_inbound'=>$net===null?null:$this->quantity($net),'eligible_confirmed_inbound'=>$this->quantity($inbound),'lead_time_days'=>$lead,'review_period_days'=>$review,'safety_stock'=>$this->quantity($safety),'stale_demand_days'=>$staleDemand,'stale_stock_days'=>$staleStock],'reorder_point'=>$reorder===null?null:$this->quantity($reorder),'target_stock'=>$target===null?null:$this->quantity($target),'suggested_quantity'=>$suggested===null?null:$this->quantity($suggested),'supplier_ready'=>$ready&&$constraint->minimum_order_base!==null&&$constraint->order_multiple_base!==null,'generated_at'=>now()->toIso8601String()];
    }
    public function saveSnapshot(string $w,string $b,string $u,string $item,array $result): object
    {
        $id=(string)Str::uuid();$this->createTableRow('f9_recommendation_snapshots',['id'=>$id,'workspace_id'=>$w,'business_id'=>$b,'planning_item_id'=>$item,'formula_version'=>$result['formula_version'],'readiness_status'=>$result['status'],'suggested_quantity'=>$result['suggested_quantity'],'snapshot_payload'=>json_encode($result,JSON_THROW_ON_ERROR),'generated_by_user_id'=>$u,'generated_at'=>now()]);
        return $this->findTable('f9_recommendation_snapshots',$this->scope($w,$b),['id'=>$id]);
    }
    public function history(string $w,string $b,string $item): Collection { $this->assertItem($w,$b,$item);return $this->queryTable('f9_recommendation_snapshots',$this->scope($w,$b),[['planning_item_id','=',$item]],[['generated_at','desc']],100); }
    public function decision(string $w,string $b,string $u,string $item,string $snapshotId,array $data): object
    {
        $this->assertItem($w,$b,$item);$snapshot=$this->findTable('f9_recommendation_snapshots',$this->scope($w,$b),['id'=>$snapshotId,'planning_item_id'=>$item]);$this->requireDomain($snapshot !== null, 'Recommendation snapshot not found.', 404, 'NOT_FOUND');
        if(in_array($data['decision_type'],['APPROVE_FOR_MANUAL_ORDERING','MARK_ORDERED'],true)&&$snapshot->readiness_status!=='READY')throw new DomainRuleViolation('Only a READY recommendation can be approved or marked ordered.', 422, 'VALIDATION_FAILED');
        $id=(string)Str::uuid();$this->createTableRow('f9_owner_decisions',['id'=>$id,'workspace_id'=>$w,'business_id'=>$b,'planning_item_id'=>$item,'recommendation_snapshot_id'=>$snapshotId,'decision_type'=>$data['decision_type'],'decision_quantity'=>$data['decision_quantity']??null,'reason'=>$data['reason']??null,'actor_user_id'=>$u,'created_at'=>now()]);
        return $this->findTable('f9_owner_decisions',$this->scope($w,$b),['id'=>$id]);
    }
    public function importDemandRow(string $w,string $b,string $u,array $data,string $source): void
    {
        $this->table('f9_planning_items')->transaction(function()use($w,$b,$u,$data,$source):void{
            $items=$this->queryTable('f9_planning_items',$this->scope($w,$b),[['sku','=',$data['sku']]],[],1);$item=$items->first();
            if(!$item){$id=(string)Str::uuid();$this->createTableRow('f9_planning_items',['id'=>$id,'workspace_id'=>$w,'business_id'=>$b,'name'=>$data['name'],'sku'=>$data['sku'],'base_unit'=>$data['base_unit'],'conversion_to_base'=>'1.000000','active'=>true,'created_by_user_id'=>$u,'created_at'=>now(),'updated_at'=>now()]);$item=(object)['id'=>$id,'base_unit'=>$data['base_unit']];}
            else $this->requireDomain($item->base_unit === $data['base_unit'], 'CSV unit does not match the existing planning item.', 422, 'VALIDATION_FAILED');
            $exists=$this->queryTable('f9_demand_observations',$this->scope($w,$b),[['source_type','=','CSV'],['source_reference','=',$source]],[],1)->isNotEmpty();$this->requireDomain(! $exists, 'CSV source reference has already been imported.', 409, 'CONFLICT');
            $this->createTableRow('f9_demand_observations',['id'=>(string)Str::uuid(),'workspace_id'=>$w,'business_id'=>$b,'planning_item_id'=>$item->id,'quantity_base'=>$data['quantity_base'],'observation_status'=>'ACTIVE','period_start'=>$data['period_start'],'period_end'=>$data['period_end'],'source_type'=>'CSV','source_reference'=>$source,'observed_at'=>now(),'created_by_user_id'=>$u,'created_at'=>now()]);
        });
    }
    private function micros(string $v): int { $neg=str_starts_with($v,'-');$v=ltrim($v,'+-');[$whole,$fraction]=array_pad(explode('.',$v,2),2,'');$n=((int)$whole*self::SCALE)+(int)str_pad(substr($fraction,0,6),6,'0');return $neg?-$n:$n; }
    private function quantity(int $v): string { return ($v<0?'-':'').intdiv(abs($v),self::SCALE).'.'.str_pad((string)(abs($v)%self::SCALE),6,'0',STR_PAD_LEFT); }
}
