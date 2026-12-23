<?php
namespace App\BusinessObjects\Features;

use App\Domain\Exceptions\DomainRuleViolation;

use App\Repositories\SupplierPriceIntelligenceRepository;

final class F2SupplierPriceIntelligenceBusinessObject
{
    public function __construct(private readonly SupplierPriceIntelligenceRepository $repository) {}
    public function tableNames(): array { return ['supplier_product_prices','supplier_price_reviews','products','suppliers','units','product_unit_conversions','businesses','workspace_business_access','workspace_memberships']; }

    public function allowsBusinessAccess(string $workspace,string $user,string $role,string $business): bool
    {
        if (!$this->repository->businessExists($workspace,$business)) return false;
        return in_array(strtoupper($role),['OWNER','ADMIN'],true)
            || $this->repository->userHasBusinessAccess($workspace,$user,$business);
    }
    public function assertBusiness(string $workspace,string $business): void
    { if(!$this->repository->businessExists($workspace,$business))throw new DomainRuleViolation('Business not found.',404,'F2_BUSINESS_NOT_FOUND'); }
    public function dashboard(string $workspace,string $business): array
    {
        $prices=$this->repository->dashboardRows($workspace,$business);
        $observations=$prices->map(static fn($p)=>['id'=>$p->id,'product_id'=>$p->product_id,'product_name'=>$p->product_name,'sku'=>$p->sku,'supplier_id'=>$p->supplier_id,'supplier_name'=>$p->supplier_name,'currency'=>$p->currency,'tax_basis'=>$p->tax_inclusive?'TAX_INCLUSIVE':'TAX_EXCLUSIVE','quoted_price'=>$p->quoted_price,'discount_per_unit'=>$p->discount_per_unit,'pack_size'=>$p->pack_size??'1.0000','unit_code'=>$p->unit_code,'normalized_unit_price'=>$p->normalized_unit_price===null?null:(float)$p->normalized_unit_price,'observed_at'=>$p->observed_at  ])->sortBy('observed_at')->values();
        $latest=$observations->filter(fn($r)=>$r['normalized_unit_price']!==null)->groupBy(fn($r)=>$r['product_id'].'|'.$r['supplier_id'].'|'.$r['tax_basis'].'|'.$r['currency'])->map(fn($g)=>$g->last())->values();
        $trends=$observations->filter(fn($r)=>$r['normalized_unit_price']!==null)->groupBy(fn($r)=>$r['product_id'].'|'.$r['supplier_id'].'|'.$r['tax_basis'].'|'.$r['currency'])->map(function($g){if($g->count()<2)return null;$prior=$g->values()->get($g->count()-2);$last=$g->last();$change=$prior['normalized_unit_price']>0?(($last['normalized_unit_price']-$prior['normalized_unit_price'])/$prior['normalized_unit_price'])*100:null;return $change===null?null:['product_id'=>$last['product_id'],'product_name'=>$last['product_name'],'supplier_id'=>$last['supplier_id'],'supplier_name'=>$last['supplier_name'],'tax_basis'=>$last['tax_basis'],'currency'=>$last['currency'],'previous_price'=>$prior['normalized_unit_price'],'latest_price'=>$last['normalized_unit_price'],'change_percent'=>round($change,2),'previous_observed_at'=>$prior['observed_at'],'latest_observed_at'=>$last['observed_at'],'direction'=>$change>0.01?'UP':($change< -0.01?'DOWN':'UNCHANGED')];})->filter()->values();
        $alerts=$trends->filter(fn($t)=>$t['change_percent']>=10)->map(fn($t)=>['review_key'=>'PRICE_INCREASE:'.$t['product_id'].':'.$t['supplier_id'].':'.$t['tax_basis'],'type'=>'PRICE_INCREASE','severity'=>$t['change_percent']>=25?'HIGH':'MEDIUM',...$t]);
        $outliers=collect();foreach($latest->groupBy(fn($r)=>$r['product_id'].'|'.$r['tax_basis'].'|'.$r['currency']) as $group){if($group->count()<5)continue;$values=$group->pluck('normalized_unit_price')->map(fn($v)=>(float)$v)->sort()->values()->all();$median=$this->median($values);$dev=array_map(fn($v)=>abs($v-$median),$values);sort($dev);$mad=$this->median($dev);if($mad>0){$low=$median-3*1.4826*$mad;$high=$median+3*1.4826*$mad;}else{$q1=$this->percentile($values,.25);$q3=$this->percentile($values,.75);$iqr=$q3-$q1;$tol=$iqr>0?1.5*$iqr:max(.01,abs($median)*.10);$low=$q1-$tol;$high=$q3+$tol;}foreach($group as $peer){$price=(float)$peer['normalized_unit_price'];if($price<$low||$price>$high)$outliers->push(['review_key'=>'PRICE_OUTLIER:'.$peer['product_id'].':'.$peer['supplier_id'].':'.$peer['tax_basis'],'type'=>'SUPPLIER_PRICE_OUTLIER','severity'=>'HIGH','product_id'=>$peer['product_id'],'product_name'=>$peer['product_name'],'supplier_id'=>$peer['supplier_id'],'supplier_name'=>$peer['supplier_name'],'tax_basis'=>$peer['tax_basis'],'currency'=>$peer['currency'],'change_percent'=>0]);}}
        $alerts=$alerts->concat($outliers)->values();$reviews=$this->repository->reviews($workspace,$business)->keyBy('review_key');
        $alertRows=$alerts->map(function($a)use($reviews){$r=$reviews->get($a['review_key']);$a['review']=$r?['status'=>$r->status,'action'=>$r->action,'notes'=>$r->notes,'assigned_to_user_id'=>$r->assigned_to_user_id]:null;return $a;});
        return ['observations'=>$observations->sortByDesc('observed_at')->take(500)->values(),'latest_comparisons'=>$latest,'historical_trends'=>$trends,'alerts'=>$alertRows,'summary'=>['observation_count'=>$prices->count(),'sampled_observation_count'=>$observations->count(),'normalized_count'=>$observations->whereNotNull('normalized_unit_price')->count(),'tax_basis_separated'=>true,'fx_conversion_applied'=>false,'increase_alert_threshold_percent'=>10]];
    }
    private function median(array $v): float {$n=count($v);$m=(int)floor($n/2);return $n%2===0?($v[$m-1]+$v[$m])/2:$v[$m];}
    private function percentile(array $v,float $p): float {$pos=(count($v)-1)*$p;$lo=(int)floor($pos);$hi=(int)ceil($pos);if($lo===$hi)return (float)$v[$lo];$w=$pos-$lo;return (float)$v[$lo]*(1-$w)+(float)$v[$hi]*$w;}


    /** Validate the data needed to create or record a supplier-price review action. */
    public function validatePost(array $data): array
    {
        foreach (['workspace_id', 'business_id', 'user_id', 'review_key', 'product_id', 'supplier_id', 'action'] as $field) {
            if (!isset($data[$field]) || !is_string($data[$field]) || trim($data[$field]) === '') {
                throw new DomainRuleViolation("{$field} is required for a supplier-price review.", 422, 'F2_REQUIRED_FIELD');
            }
        }
        if (!in_array($data['action'], ['ACKNOWLEDGE', 'ASSIGN', 'DISMISS', 'RESOLVE'], true)) {
            throw new DomainRuleViolation('Unsupported supplier-price review action.', 422, 'F2_INVALID_REVIEW_ACTION');
        }
        if (strlen($data['review_key']) > 191 || !preg_match('/^(PRICE_INCREASE|PRICE_OUTLIER):[0-9a-fA-F-]{36}:[0-9a-fA-F-]{36}:(TAX_INCLUSIVE|TAX_EXCLUSIVE)$/', $data['review_key'])) {
            throw new DomainRuleViolation('Invalid supplier-price review key.', 422, 'F2_INVALID_REVIEW_KEY');
        }
        if (!in_array($data['review_key'], [
            'PRICE_INCREASE:'.$data['product_id'].':'.$data['supplier_id'].':TAX_INCLUSIVE',
            'PRICE_INCREASE:'.$data['product_id'].':'.$data['supplier_id'].':TAX_EXCLUSIVE',
            'PRICE_OUTLIER:'.$data['product_id'].':'.$data['supplier_id'].':TAX_INCLUSIVE',
            'PRICE_OUTLIER:'.$data['product_id'].':'.$data['supplier_id'].':TAX_EXCLUSIVE',
        ], true)) {
            throw new DomainRuleViolation('Review key does not match the supplied product and supplier.', 422, 'F2_REVIEW_SCOPE_MISMATCH');
        }
        if (isset($data['notes']) && (!is_string($data['notes']) || mb_strlen($data['notes']) > 4000)) {
            throw new DomainRuleViolation('Review notes must not exceed 4000 characters.', 422, 'F2_INVALID_NOTES');
        }
        if (isset($data['assigned_to_user_id']) && $data['assigned_to_user_id'] !== null && !is_string($data['assigned_to_user_id'])) {
            throw new DomainRuleViolation('assigned_to_user_id must be a valid member identifier.', 422, 'F2_INVALID_ASSIGNEE');
        }
        if ($data['action'] === 'ASSIGN' && empty($data['assigned_to_user_id'])) {
            throw new DomainRuleViolation('An assignee is required for the ASSIGN action.', 422, 'F2_ASSIGNEE_REQUIRED');
        }
        return $data;
    }

    /** Validate a review update against its tenant-scoped current record. */
    public function validatePut(string $reviewKey, array $data): array
    {
        $workspace = (string) ($data['workspace_id'] ?? '');
        $business = (string) ($data['business_id'] ?? '');
        if ($workspace === '' || $business === '') {
            throw new DomainRuleViolation('Tenant scope is required to update a supplier-price review.', 422, 'F2_TENANT_SCOPE_REQUIRED');
        }
        $current = $this->repository->findReview($workspace,$business,$reviewKey);
        if ($current === null) {
            throw new DomainRuleViolation('Supplier-price review not found.', 404, 'F2_REVIEW_NOT_FOUND');
        }
        $data['review_key'] = $reviewKey;
        $data['product_id'] = $data['product_id'] ?? $current->product_id;
        $data['supplier_id'] = $data['supplier_id'] ?? $current->supplier_id;
        if (!isset($data['action'])) {
            throw new DomainRuleViolation('An action is required to update a supplier-price review.', 422, 'F2_ACTION_REQUIRED');
        }
        return $this->validatePost($data);
    }

    /** Validate that a review exists before it is safely deactivated. */
    public function validateDelete(string $reviewKey, string $workspace, string $business): object
    {
        $current = $this->repository->findReview($workspace,$business,$reviewKey);
        if ($current === null) {
            throw new DomainRuleViolation('Supplier-price review not found.', 404, 'F2_REVIEW_NOT_FOUND');
        }
        return $current;
    }

    /** Read the F2 dashboard using mandatory workspace and business scope. */
    public function get(array $params): array
    {
        $workspace = (string) ($params['workspace_id'] ?? '');
        $business = (string) ($params['business_id'] ?? '');
        if ($workspace === '' || $business === '') {
            throw new DomainRuleViolation('workspace_id and business_id are required for F2 reads.', 422, 'F2_TENANT_SCOPE_REQUIRED');
        }
        $this->assertBusiness($workspace, $business);
        return $this->dashboard($workspace, $business);
    }

    /** Record a validated review action. Price observations themselves remain immutable evidence. */
    public function post(array $data): array
    {
        $validated = $this->validatePost($data);
        $this->assertBusiness($validated['workspace_id'], $validated['business_id']);
        return $this->saveReview($validated['workspace_id'],$validated['business_id'],$validated['user_id'],$validated);
    }

    /** Update a review through its action history; observations are not editable. */
    public function put(string $reviewKey, array $data): array
    {
        $validated = $this->validatePut($reviewKey, $data);
        $this->assertBusiness($validated['workspace_id'], $validated['business_id']);
        return $this->saveReview($validated['workspace_id'],$validated['business_id'],$validated['user_id'],$validated);
    }

    /** Safely deactivate a review by dismissing it; source price observations are retained. */
    public function delete($id): bool
    {
        if (!is_array($id)) {
            throw new DomainRuleViolation('Tenant-scoped review identity is required.', 422, 'F2_DELETE_SCOPE_REQUIRED');
        }
        $reviewKey = (string) ($id['review_key'] ?? '');
        $workspace = (string) ($id['workspace_id'] ?? '');
        $business = (string) ($id['business_id'] ?? '');
        $user = (string) ($id['user_id'] ?? '');
        if ($reviewKey === '' || $workspace === '' || $business === '' || $user === '') {
            throw new DomainRuleViolation('review_key, workspace_id, business_id and user_id are required for deletion.', 422, 'F2_DELETE_CONTEXT_REQUIRED');
        }
        $current = $this->validateDelete($reviewKey, $workspace, $business);
        $this->saveReview($workspace, $business, $user, [
            'review_key' => $reviewKey,
            'product_id' => $current->product_id,
            'supplier_id' => $current->supplier_id,
            'action' => 'DISMISS',
            'notes' => $current->notes,
            'assigned_to_user_id' => $current->assigned_to_user_id,
        ]);
        return true;
    }

    public function saveReview(string $workspace,string $business,string $user,array $data): array
    {
        $this->assertBusiness($workspace,$business);
        if (!$this->repository->productExists($workspace,$business,(string)$data['product_id'])) {
            throw new DomainRuleViolation('Product not found.',404,'F2_PRODUCT_NOT_FOUND');
        }
        if (!$this->repository->supplierExists($workspace,$business,(string)$data['supplier_id'])) {
            throw new DomainRuleViolation('Supplier not found.',404,'F2_SUPPLIER_NOT_FOUND');
        }
        if (!empty($data['assigned_to_user_id']) && !$this->repository->activeMemberExists($workspace,(string)$data['assigned_to_user_id'])) {
            throw new DomainRuleViolation('Assignee must be an active workspace member.',422,'F2_INVALID_ASSIGNEE');
        }
        $status=match($data['action']) {
            'ACKNOWLEDGE'=>'ACKNOWLEDGED','ASSIGN'=>'ASSIGNED','DISMISS'=>'DISMISSED','RESOLVE'=>'RESOLVED',
            default=>throw new DomainRuleViolation('Unsupported supplier-price review action.',422,'F2_INVALID_REVIEW_ACTION'),
        };
        return $this->repository->saveReview($workspace,$business,$user,$data,$status);
    }
}
