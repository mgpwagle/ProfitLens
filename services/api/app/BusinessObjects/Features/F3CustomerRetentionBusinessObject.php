<?php
namespace App\BusinessObjects\Features;
use App\Domain\Exceptions\DomainRuleViolation;
use App\Repositories\F3CustomerRetentionRepository;
use Illuminate\Support\Str;
final class F3CustomerRetentionBusinessObject
{
    public function __construct(private readonly F3CustomerRetentionRepository $repository) {}
    public function tableNames(): array { return ['customers','business_transactions','sales_returns','businesses','workspace_business_access','workspace_memberships','f3_customer_segments','f3_customer_segment_memberships','f3_customer_activity_events','f3_retention_cohorts']; }
    public function allowsBusinessAccess(string $workspace,string $user,string $role,string $business): bool {
        return $this->repository->businessExists($workspace,$business) && (in_array(strtoupper($role),['OWNER','ADMIN'],true) || $this->repository->userHasBusinessAccess($workspace,$user,$business));
    }
    public function dashboard(string $workspace,string $business,string $from,string $to): array {
        if(!$this->repository->businessExists($workspace,$business)) throw new DomainRuleViolation('Business not found.',404,'F3_BUSINESS_NOT_FOUND');
        $rows=$this->repository->salesRows($workspace,$business,$to); $returns=$this->repository->returnsByTransaction($workspace,$business,$to);
        $history=[]; $active=[]; $anonymous=0; $identifiedSales=0;
        foreach($rows as $row) {
            $date=(string)$row->transaction_date;
            if($row->customer_id===null) { if($date >= $from) $anonymous++; continue; }
            $id=(string)$row->customer_id;
            $history[$id]??=['customer_id'=>$id,'customer_name'=>$row->customer_name,'first_purchase'=>$date,'last_purchase'=>$date];
            $history[$id]['first_purchase']=min($history[$id]['first_purchase'],$date);
            $history[$id]['last_purchase']=max($history[$id]['last_purchase'],$date);
            if($date >= $from && $date <= $to) {
                $identifiedSales++;
                $active[$id]??=['customer_id'=>$id,'customer_name'=>$row->customer_name,'orders'=>0,'last_purchase'=>$date,'net_revenue_by_currency'=>[]];
                $active[$id]['orders']++; $active[$id]['last_purchase']=max($active[$id]['last_purchase'],$date);
                $currency=(string)$row->currency;
                $active[$id]['net_revenue_by_currency'][$currency]=($active[$id]['net_revenue_by_currency'][$currency]??0.0)+max(0.0,(float)$row->grand_total-(float)($returns[$row->id]??0));
            }
        }
        $customers=array_values($active); $repeat=count(array_filter($customers,fn($c)=>$c['orders']>=2));
        $new=count(array_filter($customers,fn($c)=>$history[$c['customer_id']]['first_purchase'] >= $from));
        $cutoff=date('Y-m-d',strtotime($to.' -90 days'));
        $lapsed=count(array_filter($history,fn($c)=>$c['last_purchase'] < $cutoff));
        $cohorts=[];
        foreach($customers as $customer) {
            $first=$history[$customer['customer_id']]['first_purchase']; if($first<$from) continue;
            $month=substr($first,0,7); $cohorts[$month]??=['cohort_month'=>$month,'customers'=>0,'repeat_customers'=>0];
            $cohorts[$month]['customers']++; if($customer['orders']>=2)$cohorts[$month]['repeat_customers']++;
        }
        usort($customers,fn($a,$b)=>$b['last_purchase']<=>$a['last_purchase']);
        $total=$identifiedSales+$anonymous;
        return ['period'=>['from'=>$from,'to'=>$to],
            'summary'=>['active_customers'=>count($customers),'repeat_customers'=>$repeat,'new_customers'=>$new,'lapsed_customers'=>$lapsed,
                'repeat_purchase_rate_percent'=>count($customers)?round($repeat/count($customers)*100,2):0.0,
                'anonymous_sales_excluded'=>$anonymous,'identified_sales_coverage_percent'=>$total?round($identifiedSales/$total*100,2):0.0,
                'lapsed_definition_days'=>90,'revenue_currency_separated'=>true],
            'cohorts'=>array_values($cohorts),'customers'=>array_slice($customers,0,500),'segments'=>$this->repository->segments($workspace,$business)];
    }
    public function assignCustomer(string $workspace,string $business,string $transaction,?string $customer): bool {
        if(!$this->repository->businessExists($workspace,$business)) throw new DomainRuleViolation('Business not found.',404,'F3_BUSINESS_NOT_FOUND');
        if($customer!==null && !$this->repository->customerExists($workspace,$business,$customer)) throw new DomainRuleViolation('Customer not found in this business.',404,'F3_CUSTOMER_NOT_FOUND');
        if($this->repository->assignCustomerToSale($workspace,$business,$transaction,$customer)===0) throw new DomainRuleViolation('Sales transaction not found.',404,'F3_SALE_NOT_FOUND');
        return true;
    }
    public function validatePost(array $data): array {
        foreach(['workspace_id','business_id','user_id','segment_key','name'] as $key) if(!isset($data[$key])||!is_string($data[$key])||trim($data[$key])==='') throw new DomainRuleViolation($key.' is required.',422,'F3_REQUIRED_FIELD');
        if(!preg_match('/^[A-Z0-9_-]{2,80}$/',strtoupper($data['segment_key']))||mb_strlen($data['name'])>140) throw new DomainRuleViolation('Invalid customer segment.',422,'F3_INVALID_SEGMENT');
        return $data;
    }
    public function validatePut(string $id,array $data): array {
        $w=(string)($data['workspace_id']??''); $b=(string)($data['business_id']??''); $current=$this->repository->segment($w,$b,$id);
        if(!$current) throw new DomainRuleViolation('Customer segment not found.',404,'F3_SEGMENT_NOT_FOUND');
        $data['segment_key']=(string)$current->segment_key; $data['name']??=(string)$current->name;
        return $this->validatePost($data);
    }
    public function validateDelete(string $id,string $workspace,string $business): object {
        $segment=$this->repository->segment($workspace,$business,$id);
        if(!$segment) throw new DomainRuleViolation('Customer segment not found.',404,'F3_SEGMENT_NOT_FOUND');
        return $segment;
    }
    public function get(array $params): array {
        $w=(string)($params['workspace_id']??''); $b=(string)($params['business_id']??'');
        $from=(string)($params['from']??date('Y-m-d',strtotime('-30 days'))); $to=(string)($params['to']??date('Y-m-d'));
        if($w===''||$b===''||!strtotime($from)||!strtotime($to)||$from>$to) throw new DomainRuleViolation('Valid tenant scope and date period are required.',422,'F3_INVALID_PERIOD');
        return $this->dashboard($w,$b,$from,$to);
    }
    public function post(array $data): array {
        $d=$this->validatePost($data); $id=(string)Str::uuid();
        $this->repository->insertSegment(['id'=>$id,'workspace_id'=>$d['workspace_id'],'business_id'=>$d['business_id'],'segment_key'=>strtoupper($d['segment_key']),
            'name'=>$d['name'],'description'=>$d['description']??null,'criteria'=>isset($d['criteria'])?json_encode($d['criteria'],JSON_THROW_ON_ERROR):null,
            'is_system'=>false,'active'=>true,'created_by_user_id'=>$d['user_id'],'created_at'=>now(),'updated_at'=>now()]);
        return ['id'=>$id,'segment_key'=>strtoupper($d['segment_key']),'name'=>$d['name']];
    }
    public function put(string $id,array $data): array {
        $d=$this->validatePut($id,$data);
        $this->repository->updateSegment($d['workspace_id'],$d['business_id'],$id,['name'=>$d['name'],'description'=>$d['description']??null,
            'criteria'=>isset($d['criteria'])?json_encode($d['criteria'],JSON_THROW_ON_ERROR):null,'updated_at'=>now()]);
        return ['id'=>$id,'name'=>$d['name']];
    }
    public function delete($id): bool {
        if(!is_array($id)) throw new DomainRuleViolation('Tenant-scoped segment identity is required.',422,'F3_DELETE_SCOPE_REQUIRED');
        $this->validateDelete((string)$id['id'],(string)$id['workspace_id'],(string)$id['business_id']);
        return $this->repository->updateSegment((string)$id['workspace_id'],(string)$id['business_id'],(string)$id['id'],['active'=>false,'updated_at'=>now()])>0;
    }
}
