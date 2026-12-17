<?php

namespace App\BusinessObjects\Features;

use App\BusinessObjects\AbstractFeatureBusinessObject;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class F7ExpenseLeakBusinessObject extends AbstractFeatureBusinessObject
{
    protected function ownedTables(): array { return ['businesses','f7_expenses','f7_expense_alert_actions']; }
    private function scope(string $w,string $b): array { return ['workspace_id'=>$w,'business_id'=>$b]; }
    public function activeBusiness(string $w,string $b): bool { return $this->findTable('businesses',['workspace_id'=>$w],['id'=>$b,'status'=>'ACTIVE']) !== null; }
    public function expenses(string $w,string $b,int $limit=2000): Collection { return $this->queryTable('f7_expenses',$this->scope($w,$b),[],[], $limit); }
    public function expense(string $w,string $b,string $id,?string $status=null): ?object {
        $filters=[['id','=',$id]]; if($status!==null)$filters[]=['status','=',$status];
        return $this->queryTable('f7_expenses',$this->scope($w,$b),$filters,[],1)->first();
    }
    public function createExpense(array $data): void { $this->createTableRow('f7_expenses',$data); }
    public function createExpenses(array $rows): void {
        $this->table('f7_expenses')->transaction(function()use($rows):void { foreach($rows as $row)$this->createTableRow('f7_expenses',$row); });
    }
    public function updateExpense(string $w,string $b,string $id,array $values,?string $status=null): int {
        $identity=['id'=>$id]; if($status!==null)$identity['status']=$status;
        return $this->updateTableRow('f7_expenses',$this->scope($w,$b),$identity,$values);
    }
    public function actions(string $w,string $b): Collection { return $this->queryTable('f7_expense_alert_actions',$this->scope($w,$b),[],[],2000); }
    public function saveAction(string $w,string $b,string $key,array $data): void {
        $existing=$this->queryTable('f7_expense_alert_actions',$this->scope($w,$b),[['alert_key','=',$key]],[],1)->first();
        if($existing)$this->updateTableRow('f7_expense_alert_actions',$this->scope($w,$b),['id'=>$existing->id],$data);
        else $this->createTableRow('f7_expense_alert_actions',$data+['id'=>(string)Str::uuid(),'workspace_id'=>$w,'business_id'=>$b,'alert_key'=>$key,'created_at'=>now()]);
    }
}
