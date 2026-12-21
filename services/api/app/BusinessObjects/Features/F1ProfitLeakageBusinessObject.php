<?php
namespace App\BusinessObjects\Features;

use App\BusinessObjects\AbstractFeatureBusinessObject;
use App\Domain\Exceptions\DomainRuleViolation;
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
    { if (app(TableBusinessObjectRegistry::class)->get('businesses')->find(['workspace_id'=>$workspace],['id'=>$business,'status'=>'ACTIVE']) === null) { throw new DomainRuleViolation('Business not found.', 404, 'F1_BUSINESS_NOT_FOUND'); } }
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

    /**
     * Validate the domain data required to create an observation.
     * HTTP request-shape validation remains in the workflow handler.
     */
    public function validatePost(array $data): array
    {
        $allowedTypes = ['PURCHASE', 'SALE', 'RETURN', 'WASTAGE', 'STOCK_ADJUSTMENT', 'DISCOUNT'];
        if (! in_array($data['event_type'] ?? null, $allowedTypes, true)) {
            throw new DomainRuleViolation('A supported observation event_type is required.', 422, 'F1_INVALID_EVENT_TYPE');
        }

        $date = $data['occurred_on'] ?? null;
        $parsedDate = is_string($date) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $date) {
            throw new DomainRuleViolation('occurred_on must be a valid date in YYYY-MM-DD format.', 422, 'F1_INVALID_DATE');
        }

        foreach (['quantity' => 0, 'unit_cost' => 0, 'unit_price' => 0, 'amount' => 0] as $field => $minimum) {
            if (array_key_exists($field, $data) && $data[$field] !== null
                && (! is_numeric($data[$field]) || (float) $data[$field] < $minimum
                    || ($field === 'quantity' && (float) $data[$field] <= 0))) {
                throw new DomainRuleViolation("{$field} must be a valid non-negative number.".($field === 'quantity' ? ' Quantity must be greater than zero.' : ''), 422, 'F1_INVALID_'.$field);
            }
        }

        foreach (['product_name' => 200, 'category_name' => 160, 'supplier_name' => 200, 'reference' => 120, 'notes' => 1000] as $field => $max) {
            if (array_key_exists($field, $data) && $data[$field] !== null
                && (! is_string($data[$field]) || mb_strlen($data[$field]) > $max)) {
                throw new DomainRuleViolation("{$field} must be text no longer than {$max} characters.", 422, 'F1_INVALID_'.$field);
            }
        }

        if (isset($data['currency']) && (! is_string($data['currency']) || ! preg_match('/^[A-Za-z]{3}$/', $data['currency']))) {
            throw new DomainRuleViolation('currency must be a three-letter currency code.', 422, 'F1_INVALID_CURRENCY');
        }
        if (isset($data['stock_adjustment_direction'])
            && ! in_array(strtoupper((string) $data['stock_adjustment_direction']), ['INCREASE', 'DECREASE'], true)) {
            throw new DomainRuleViolation('stock_adjustment_direction must be INCREASE or DECREASE.', 422, 'F1_INVALID_STOCK_DIRECTION');
        }

        return [
            'event_type' => $data['event_type'],
            'occurred_on' => $date,
            'product_name' => $data['product_name'] ?? null,
            'category_name' => $data['category_name'] ?? null,
            'supplier_name' => $data['supplier_name'] ?? null,
            'quantity' => $data['quantity'] ?? null,
            'stock_adjustment_direction' => isset($data['stock_adjustment_direction']) ? strtoupper((string) $data['stock_adjustment_direction']) : null,
            'unit_cost' => $data['unit_cost'] ?? null,
            'unit_price' => $data['unit_price'] ?? null,
            'amount' => $data['amount'] ?? null,
            'currency' => strtoupper($data['currency'] ?? 'INR'),
            'reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
    }

    /** Validate an update against the current tenant-scoped observation. */
    public function validatePut(string $id, array $data, string $workspace, string $business): array
    {
        $current = $this->findTable('f1_observations',
            ['workspace_id' => $workspace, 'business_id' => $business],
            ['id' => $id]
        );
        if ($current === null) {
            throw new DomainRuleViolation('Profit leakage observation not found.', 404, 'F1_OBSERVATION_NOT_FOUND');
        }
        if (($current->source_type ?? 'MANUAL') !== 'MANUAL') {
            throw new DomainRuleViolation('Imported observations are read-only; correct the source file and import the corrected record.', 409, 'F1_IMPORTED_OBSERVATION_READ_ONLY');
        }

        $mutable = ['event_type', 'occurred_on', 'product_name', 'category_name', 'supplier_name',
            'quantity', 'stock_adjustment_direction', 'unit_cost', 'unit_price', 'amount', 'currency', 'reference', 'notes'];
        $changes = array_intersect_key($data, array_flip($mutable));
        if ($changes === []) {
            throw new DomainRuleViolation('At least one observation field must be supplied for an update.', 422, 'F1_EMPTY_UPDATE');
        }

        $validated = $this->validatePost(array_merge((array) $current, $changes));

        return array_intersect_key($validated, $changes);
    }

    /** Imported evidence is retained; only manually entered observations are deletable. */
    public function validateDelete(string $id, string $workspace, string $business): object
    {
        $current = $this->findTable('f1_observations',
            ['workspace_id' => $workspace, 'business_id' => $business],
            ['id' => $id]
        );
        if ($current === null) {
            throw new DomainRuleViolation('Profit leakage observation not found.', 404, 'F1_OBSERVATION_NOT_FOUND');
        }
        if (($current->source_type ?? 'MANUAL') !== 'MANUAL') {
            throw new DomainRuleViolation('Imported observations cannot be deleted because they are retained as source evidence.', 409, 'F1_IMPORTED_OBSERVATION_DELETE_BLOCKED');
        }

        return $current;
    }

    /** Fetch observations with mandatory tenant scope, filters and bounded pagination. */
    public function get(array $params): Collection
    {
        $workspace = (string) ($params['workspace_id'] ?? '');
        $business = (string) ($params['business_id'] ?? '');
        if ($workspace === '' || $business === '') {
            throw new DomainRuleViolation('workspace_id and business_id are required for F1 reads.', 422, 'F1_TENANT_SCOPE_REQUIRED');
        }

        $filters = [];
        if (! empty($params['id'])) $filters[] = ['id', '=', (string) $params['id']];
        if (! empty($params['event_type'])) $filters[] = ['event_type', '=', (string) $params['event_type']];
        if (! empty($params['product'])) $filters[] = ['product_name', '=', (string) $params['product']];
        elseif (! empty($params['product_name'])) $filters[] = ['product_name', 'like', '%'.(string) $params['product_name'].'%'];
        if (! empty($params['from'])) $filters[] = ['occurred_on', '>=', (string) $params['from']];
        if (! empty($params['to'])) $filters[] = ['occurred_on', '<=', (string) $params['to']];

        $limit = max(1, min((int) ($params['limit'] ?? 50), 500));
        $page = max(1, (int) ($params['page'] ?? 1));
        $rows = $this->queryTable('f1_observations',
            ['workspace_id' => $workspace, 'business_id' => $business],
            $filters,
            [['occurred_on', 'desc'], ['created_at', 'desc']],
            2000
        );

        return $rows->slice(($page - 1) * $limit, $limit)->values();
    }

    /** Create one manually entered observation. */
    public function post(array $data): object
    {
        foreach (['workspace_id', 'business_id', 'created_by_user_id'] as $required) {
            if (empty($data[$required]) || ! is_string($data[$required])) {
                throw new DomainRuleViolation("{$required} is required to create an F1 observation.", 422, 'F1_CREATE_CONTEXT_REQUIRED');
            }
        }

        $validated = $this->validatePost($data);
        $id = (string) Str::uuid();
        $now = now();
        $row = array_merge($validated, [
            'id' => $id, 'workspace_id' => $data['workspace_id'], 'business_id' => $data['business_id'],
            'source_type' => 'MANUAL', 'created_by_user_id' => $data['created_by_user_id'],
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $table = $this->table('f1_observations');
        $table->transaction(function () use ($table, $row, $data, $id): void {
            $table->create($row);
            app(AuditLogger::class)->record('f1.observation.created', $data['workspace_id'], $data['created_by_user_id'], [
                'business_id' => $data['business_id'], 'observation_id' => $id,
            ]);
        });

        return $this->findTable('f1_observations',
            ['workspace_id' => $data['workspace_id'], 'business_id' => $data['business_id']],
            ['id' => $id]
        );
    }

    /** Update one tenant-scoped, manually entered observation. */
    public function put(string $id, array $data): object
    {
        $workspace = (string) ($data['workspace_id'] ?? '');
        $business = (string) ($data['business_id'] ?? '');
        $actor = (string) ($data['updated_by_user_id'] ?? $data['actor_user_id'] ?? '');
        if ($workspace === '' || $business === '' || $actor === '') {
            throw new DomainRuleViolation('workspace_id, business_id and actor_user_id are required to update an F1 observation.', 422, 'F1_UPDATE_CONTEXT_REQUIRED');
        }

        $changes = $this->validatePut($id, $data, $workspace, $business);
        $changes['updated_at'] = now();
        $table = $this->table('f1_observations');
        $updated = $table->transaction(function () use ($table, $workspace, $business, $id, $changes, $actor): int {
            $count = $table->update(['workspace_id' => $workspace, 'business_id' => $business], ['id' => $id], $changes);
            if ($count === 1) {
                app(AuditLogger::class)->record('f1.observation.updated', $workspace, $actor, [
                    'business_id' => $business, 'observation_id' => $id,
                ]);
            }
            return $count;
        });
        if ($updated !== 1) {
            throw new DomainRuleViolation('The F1 observation could not be updated.', 409, 'F1_OBSERVATION_UPDATE_CONFLICT');
        }

        return $this->findTable('f1_observations',
            ['workspace_id' => $workspace, 'business_id' => $business],
            ['id' => $id]
        );
    }

    /**
     * Delete an eligible manual observation.
     * $id must contain id, workspace_id, business_id and actor_user_id.
     * An unscoped delete is deliberately rejected to preserve tenant isolation.
     */
    public function delete($id): bool
    {
        if (! is_array($id)) {
            throw new DomainRuleViolation('A tenant-scoped observation identity is required for deletion.', 422, 'F1_DELETE_SCOPE_REQUIRED');
        }
        $observationId = (string) ($id['id'] ?? '');
        $workspace = (string) ($id['workspace_id'] ?? '');
        $business = (string) ($id['business_id'] ?? '');
        $actor = (string) ($id['actor_user_id'] ?? '');
        if ($observationId === '' || $workspace === '' || $business === '' || $actor === '') {
            throw new DomainRuleViolation('id, workspace_id, business_id and actor_user_id are required for deletion.', 422, 'F1_DELETE_CONTEXT_REQUIRED');
        }

        $this->validateDelete($observationId, $workspace, $business);
        $table = $this->table('f1_observations');
        $deleted = $table->transaction(function () use ($table, $workspace, $business, $observationId, $actor): int {
            $count = $table->delete(['workspace_id' => $workspace, 'business_id' => $business], ['id' => $observationId]);
            if ($count === 1) {
                app(AuditLogger::class)->record('f1.observation.deleted', $workspace, $actor, [
                    'business_id' => $business, 'observation_id' => $observationId,
                ]);
            }
            return $count;
        });
        if ($deleted !== 1) {
            throw new DomainRuleViolation('The F1 observation could not be deleted.', 409, 'F1_OBSERVATION_DELETE_CONFLICT');
        }

        return true;
    }

    public function detect($observations, int $days, int $minimum, array $custom): array
    {
        $end = now()->subDay()->toDateString();
        $start = now()->subDays($days)->toDateString();
        $priorStart = now()->subDays($days * 2)->toDateString();
        $priorEnd = now()->subDays($days + 1)->toDateString();
        $alerts = [];
        $recommendedThresholds = $this->recommendThresholds($observations, $minimum, $custom)['recommended'];
        $groups = $observations->filter(fn ($o) => filled($o->product_name))->groupBy(fn ($o) => mb_strtolower(trim($o->product_name)).'|'.strtoupper((string) $o->currency));
        foreach ($groups as $productKey => $items) {
            $productName = (string) ($items->first()->product_name ?? $productKey);
            $currency = strtoupper((string) ($items->first()->currency ?? 'INR'));
            // Supplier-labelled purchases are evaluated only in the supplier-specific pass below.
            // Mixing them here would create a misleading cross-supplier baseline.
            $purchase = $items->where('event_type', 'PURCHASE')->filter(fn ($o) => ! filled($o->supplier_name));
            $current = $purchase->filter(fn ($o) => $o->occurred_on >= $start && $o->occurred_on <= $end && $o->unit_cost !== null);
            $prior = $purchase->filter(fn ($o) => $o->occurred_on >= $priorStart && $o->occurred_on <= $priorEnd && $o->unit_cost !== null);
            // Compare supplier purchase cost with recorded selling price when the
            // sale has no cost snapshot. This catches a negative unit spread without
            // inventing a cost for the sale or treating missing cost as zero.
            $latestPurchase = $items->where('event_type', 'PURCHASE')
                ->filter(fn ($o) => $o->occurred_on >= $start && $o->occurred_on <= $end && $o->unit_cost !== null)
                ->sortByDesc('occurred_on')->first();
            $latestUncostedSale = $items->where('event_type', 'SALE')
                ->filter(fn ($o) => $o->occurred_on >= $start && $o->occurred_on <= $end
                    && $o->unit_price !== null && $o->unit_cost === null)
                ->sortByDesc('occurred_on')->first();
            if ($latestPurchase !== null && $latestUncostedSale !== null
                && (float) $latestPurchase->unit_cost > (float) $latestUncostedSale->unit_price) {
                $shortfall = ((float) $latestPurchase->unit_cost - (float) $latestUncostedSale->unit_price)
                    * (float) ($latestUncostedSale->quantity ?? 1);
                $alerts[] = $this->alert('SUPPLIER_COST_ABOVE_SELLING_PRICE', $productName,
                    'Supplier cost is above recorded selling price', 'HIGH', max(0, $shortfall), 3,
                    ['product' => $productName, 'currency' => $currency,
                        'supplier' => $latestPurchase->supplier_name,
                        'purchase_unit_cost' => round((float) $latestPurchase->unit_cost, 2),
                        'selling_unit_price' => round((float) $latestUncostedSale->unit_price, 2),
                        'estimated_unit_shortfall' => round((float) $latestPurchase->unit_cost - (float) $latestUncostedSale->unit_price, 2),
                        'evidence_ids' => [$latestPurchase->id, $latestUncostedSale->id],
                        'classification' => 'PURCHASE_COST_VS_SALE_PRICE_REQUIRES_OWNER_REVIEW']);
            }

            if ($prior->count() >= $minimum && $current->isNotEmpty()) {
                $baseline = $this->median($prior->pluck('unit_cost')->map(fn ($v) => (float) $v)->all());
                $latest = (float) $current->sortByDesc('occurred_on')->first()->unit_cost;
                $change = $baseline > 0 ? (($latest - $baseline) / $baseline) * 100 : 0;
                $limit = (float) ($custom['cost_increase_percent'] ?? ($recommendedThresholds['cost_increase_percent'] ?? 15));
                if ($change >= $limit) {
                    $impact = max(0, ($latest - $baseline) * (float) ($current->sortByDesc('occurred_on')->first()->quantity ?? 1));
                    $alerts[] = $this->alert('PURCHASE_COST_INCREASE', $productName, 'Purchase cost increased', $change >= 30 ? 'HIGH' : 'MEDIUM',
                        $impact, $change >= 30 ? 3 : 2, ['product' => $productName, 'currency' => $currency, 'historical_average_unit_cost' => round($baseline, 2),
                            'latest_unit_cost' => round($latest, 2), 'change_percent' => round($change, 2), 'threshold_percent' => $limit,
                            'evidence_ids' => $current->pluck('id')->values()->all(), 'comparison_ids' => $prior->pluck('id')->values()->all()]);
                }
            }

            $sales = $items->where('event_type', 'SALE')->filter(fn ($o) => $o->unit_price !== null && $o->unit_cost !== null);
            $nowSales = $sales->filter(fn ($o) => $o->occurred_on >= $start && $o->occurred_on <= $end);
            $oldSales = $sales->filter(fn ($o) => $o->occurred_on >= $priorStart && $o->occurred_on <= $priorEnd);
            if ($nowSales->count() >= $minimum && $oldSales->count() >= $minimum) {
                $margin = fn ($o) => (float) $o->unit_price > 0 ? (((float) $o->unit_price - (float) $o->unit_cost) / (float) $o->unit_price) * 100 : 0;
                $oldMargin = $this->median($oldSales->map($margin)->all());
                $newMargin = $this->median($nowSales->map($margin)->all());
                $drop = $oldMargin - $newMargin;
                $limit = (float) ($custom['margin_drop_percentage_points'] ?? ($recommendedThresholds['margin_drop_percentage_points'] ?? 5));
                if ($drop >= $limit) {
                    $impact = $nowSales->sum(fn ($o) => max(0, ((float) $o->unit_cost - ((float) $o->unit_price * (1 - $oldMargin / 100))) * (float) ($o->quantity ?? 1)));
                    $alerts[] = $this->alert('MARGIN_DETERIORATION', $productName, 'Product margin deteriorated', $drop >= 10 ? 'HIGH' : 'MEDIUM',
                        $impact, $drop >= 10 ? 3 : 2, ['product' => $productName, 'currency' => $currency, 'previous_margin_percent' => round($oldMargin, 2),
                            'current_margin_percent' => round($newMargin, 2), 'drop_percentage_points' => round($drop, 2),
                            'threshold_percentage_points' => $limit, 'evidence_ids' => $nowSales->pluck('id')->values()->all(),
                            'comparison_ids' => $oldSales->pluck('id')->values()->all()]);
                }
            }
        }
        // Supplier-specific purchase histories prevent one supplier's pricing
        // from masking another supplier's increase for the same product.
        $supplierPurchases = $observations->where('event_type', 'PURCHASE')
            ->filter(fn ($o) => filled($o->supplier_name) && filled($o->product_name) && $o->unit_cost !== null)
            ->groupBy(fn ($o) => mb_strtolower(trim($o->product_name)).'|'.mb_strtolower(trim($o->supplier_name)).'|'.strtoupper((string) $o->currency));
        foreach ($supplierPurchases as $key => $items) {
            $currentSupplier = $items->filter(fn ($o) => $o->occurred_on >= $start && $o->occurred_on <= $end);
            $priorSupplier = $items->filter(fn ($o) => $o->occurred_on >= $priorStart && $o->occurred_on <= $priorEnd);
            if ($currentSupplier->isEmpty() || $priorSupplier->count() < $minimum) continue;
            $baseline = $this->median($priorSupplier->pluck('unit_cost')->map(fn ($v) => (float) $v)->all());
            $latestRow = $currentSupplier->sortByDesc('occurred_on')->first();
            $latestCost = (float) $latestRow->unit_cost;
            $change = $baseline > 0 ? (($latestCost - $baseline) / $baseline) * 100 : 0;
            $supplierValues = $priorSupplier->pluck('unit_cost')->map(fn ($v) => (float) $v)->values()->all();
            $supplierMad = $this->median(array_map(fn ($v) => abs($v - $baseline), $supplierValues));
            $supplierRecommendedThreshold = $baseline > 0
                ? min(100, max(1, round(($supplierMad / $baseline) * 300, 2)))
                : 15;
            $threshold = (float) ($custom['cost_increase_percent'] ?? $supplierRecommendedThreshold);
            if ($change >= $threshold) {
                $supplierImpact = max(0, ($latestCost - $baseline) * (float) ($latestRow->quantity ?? 1));
                $alerts[] = $this->alert('SUPPLIER_PURCHASE_COST_INCREASE', (string) $latestRow->product_name,
                    'Supplier-specific purchase cost increased', $change >= 30 ? 'HIGH' : 'MEDIUM',
                    $supplierImpact, $change >= 30 ? 3 : 2,
                    ['product' => $latestRow->product_name, 'supplier' => $latestRow->supplier_name,
                        'currency' => strtoupper((string) $latestRow->currency),
                        'historical_median_unit_cost' => round($baseline, 2), 'latest_unit_cost' => round($latestCost, 2),
                        'change_percent' => round($change, 2), 'threshold_percent' => $threshold,
                        'evidence_ids' => $currentSupplier->pluck('id')->values()->all(),
                        'comparison_ids' => $priorSupplier->pluck('id')->values()->all()]);
            }
        }

        foreach ($groups as $items) {
            $sales = $items->where('event_type', 'SALE')->filter(fn ($o) => $o->unit_price !== null && $o->unit_cost !== null);
            $belowCost = $sales->filter(fn ($o) => $o->occurred_on >= $start && $o->occurred_on <= $end && (float) $o->unit_price < (float) $o->unit_cost);
            if ($belowCost->count() >= $minimum) {
                $first = $belowCost->first();
                $loss = $belowCost->sum(fn ($o) => ((float) $o->unit_cost - (float) $o->unit_price) * (float) ($o->quantity ?? 1));
                $alerts[] = $this->alert('SELLING_PRICE_BELOW_COST', (string) $first->product_name,
                    'Selling price is below recorded unit cost', 'HIGH', max(0, $loss), 3,
                    ['product' => $first->product_name, 'currency' => strtoupper((string) $first->currency),
                        'below_cost_sale_count' => $belowCost->count(), 'estimated_shortfall' => round(max(0, $loss), 2),
                        'evidence_ids' => $belowCost->pluck('id')->values()->all(),
                        'classification' => 'RECORDED_PRICE_COST_MISMATCH_REQUIRES_REVIEW']);
            }
        }

        $categoryGroups = $observations->filter(fn ($o) => filled($o->category_name))
            ->groupBy(fn ($o) => mb_strtolower(trim($o->category_name)).'|'.strtoupper((string) $o->currency));
        foreach ($categoryGroups as $categoryKey => $items) {
            $parts = explode('|', $categoryKey, 2);
            $category = (string) ($items->first()->category_name ?? $parts[0]);
            $currency = strtoupper((string) ($items->first()->currency ?? 'INR'));
            $sales = $items->where('event_type', 'SALE')->filter(fn ($o) => $o->unit_price !== null && $o->unit_cost !== null);
            $currentSales = $sales->filter(fn ($o) => $o->occurred_on >= $start && $o->occurred_on <= $end);
            $priorSales = $sales->filter(fn ($o) => $o->occurred_on >= $priorStart && $o->occurred_on <= $priorEnd);
            if ($currentSales->count() >= $minimum && $priorSales->count() >= $minimum) {
                $margin = fn ($o) => (float) $o->unit_price > 0 ? (((float) $o->unit_price - (float) $o->unit_cost) / (float) $o->unit_price) * 100 : 0;
                $oldMargin = $this->median($priorSales->map($margin)->all());
                $newMargin = $this->median($currentSales->map($margin)->all());
                $drop = $oldMargin - $newMargin;
                $limit = (float) ($custom['margin_drop_percentage_points'] ?? 5);
                if ($drop >= $limit) {
                    $impact = $currentSales->sum(fn ($o) => max(0, ((float) $o->unit_cost - ((float) $o->unit_price * (1 - $oldMargin / 100))) * (float) ($o->quantity ?? 1)));
                    $alerts[] = $this->alert('CATEGORY_MARGIN_DETERIORATION', $category, 'Category margin deteriorated', $drop >= 10 ? 'HIGH' : 'MEDIUM',
                        $impact, $drop >= 10 ? 3 : 2, ['category' => $category, 'currency' => $currency,
                            'previous_margin_percent' => round($oldMargin, 2), 'current_margin_percent' => round($newMargin, 2),
                            'drop_percentage_points' => round($drop, 2), 'threshold_percentage_points' => $limit,
                            'evidence_ids' => $currentSales->pluck('id')->values()->all(),
                            'comparison_ids' => $priorSales->pluck('id')->values()->all()]);
                }
            }
        }

        // Compare returns and wastage to comparable product sales, not merely to prior
        // return/wastage event amounts. Missing denominators suppress the alert.
        foreach ($groups as $productItems) {
            $product = (string) ($productItems->first()->product_name ?? 'Unknown product');
            $currency = strtoupper((string) ($productItems->first()->currency ?? 'INR'));
            $salesCurrent = $productItems->where('event_type', 'SALE')->filter(fn ($o) => $o->occurred_on >= $start && $o->occurred_on <= $end);
            $salesPrior = $productItems->where('event_type', 'SALE')->filter(fn ($o) => $o->occurred_on >= $priorStart && $o->occurred_on <= $priorEnd);
            foreach (['RETURN' => 'RETURN_RATE_ANOMALY', 'WASTAGE' => 'WASTAGE_RATE_ANOMALY'] as $eventType => $alertType) {
                $currentEvents = $productItems->where('event_type', $eventType)->filter(fn ($o) => $o->occurred_on >= $start && $o->occurred_on <= $end);
                $priorEvents = $productItems->where('event_type', $eventType)->filter(fn ($o) => $o->occurred_on >= $priorStart && $o->occurred_on <= $priorEnd);
                $currentSalesQty = (float) $salesCurrent->sum(fn ($o) => (float) ($o->quantity ?? 0));
                $priorSalesQty = (float) $salesPrior->sum(fn ($o) => (float) ($o->quantity ?? 0));
                $currentQty = (float) $currentEvents->sum(fn ($o) => (float) ($o->quantity ?? 0));
                $priorQty = (float) $priorEvents->sum(fn ($o) => (float) ($o->quantity ?? 0));
                if ($salesCurrent->count() < $minimum || $salesPrior->count() < $minimum || $currentEvents->count() < $minimum || $priorEvents->count() < $minimum || $currentSalesQty <= 0 || $priorSalesQty <= 0) continue;
                $currentRate = $currentQty / $currentSalesQty;
                $priorRate = $priorQty / $priorSalesQty;
                $currentValue = $currentEvents->sum(fn ($o) => $o->amount !== null ? (float) $o->amount : ((float) ($o->quantity ?? 0) * (float) ($o->unit_cost ?? 0)));
                $priorValue = $priorEvents->sum(fn ($o) => $o->amount !== null ? (float) $o->amount : ((float) ($o->quantity ?? 0) * (float) ($o->unit_cost ?? 0)));
                $currentValueRate = $currentValue / max(0.0001, (float) $salesCurrent->sum(fn ($o) => (float) ($o->amount ?? ((float) ($o->quantity ?? 0) * (float) ($o->unit_price ?? 0)))));
                $priorValueRate = $priorValue / max(0.0001, (float) $salesPrior->sum(fn ($o) => (float) ($o->amount ?? ((float) ($o->quantity ?? 0) * (float) ($o->unit_price ?? 0)))));
                $rateLimit = max($priorRate * 1.5, $priorRate + 0.02);
                if ($currentRate > $rateLimit || ($priorValueRate > 0 && $currentValueRate > $priorValueRate * 1.5)) {
                    $alerts[] = $this->alert($alertType, $product, $eventType.' rate is unusually high', 'MEDIUM',
                        max(0, $currentValue - ($priorValueRate * (float) $salesCurrent->sum(fn ($o) => (float) ($o->amount ?? ((float) ($o->quantity ?? 0) * (float) ($o->unit_price ?? 0)))))),
                        2, ['product' => $product, 'currency' => $currency, 'current_quantity_rate' => round($currentRate, 4),
                            'historical_quantity_rate' => round($priorRate, 4), 'current_value_rate' => round($currentValueRate, 4),
                            'historical_value_rate' => round($priorValueRate, 4), 'evidence_ids' => $currentEvents->pluck('id')->values()->all(),
                            'comparison_ids' => $priorEvents->pluck('id')->values()->all(), 'sales_evidence_ids' => $salesCurrent->pluck('id')->values()->all()]);
                }
            }
            $adjustments = $productItems->where('event_type', 'STOCK_ADJUSTMENT');
            foreach (['INCREASE', 'DECREASE'] as $direction) {
                $currentMoves = $adjustments->filter(fn ($o) => $o->occurred_on >= $start && $o->occurred_on <= $end && strtoupper((string) ($o->stock_adjustment_direction ?? '')) === $direction);
                $priorMoves = $adjustments->filter(fn ($o) => $o->occurred_on >= $priorStart && $o->occurred_on <= $priorEnd && strtoupper((string) ($o->stock_adjustment_direction ?? '')) === $direction);
                if ($currentMoves->count() < $minimum || $priorMoves->count() < $minimum) continue;
                $currentQty = $currentMoves->sum(fn ($o) => (float) ($o->quantity ?? 0));
                $priorQty = $priorMoves->sum(fn ($o) => (float) ($o->quantity ?? 0));
                $currentCost = $currentMoves->sum(fn ($o) => (float) ($o->quantity ?? 0) * (float) ($o->unit_cost ?? 0));
                $priorCost = $priorMoves->sum(fn ($o) => (float) ($o->quantity ?? 0) * (float) ($o->unit_cost ?? 0));
                $quantityBaseline = $priorQty / $priorMoves->count();
                $valueBaseline = $priorCost / $priorMoves->count();
                if ($currentQty / $currentMoves->count() > max($quantityBaseline * 1.5, $quantityBaseline + 1)
                    || $currentCost / $currentMoves->count() > max($valueBaseline * 1.5, $valueBaseline + 1)) {
                    $alerts[] = $this->alert('STOCK_ADJUSTMENT_'.$direction, $product, 'Unusual stock '.$direction, 'MEDIUM',
                        max(0, $currentCost - $valueBaseline * $currentMoves->count()), 2,
                        ['product' => $product, 'currency' => $currency, 'direction' => $direction,
                            'current_quantity' => round($currentQty, 4), 'historical_quantity_per_event' => round($quantityBaseline, 4),
                            'current_cost_value' => round($currentCost, 2), 'historical_cost_per_event' => round($valueBaseline, 2),
                            'evidence_ids' => $currentMoves->pluck('id')->values()->all(), 'comparison_ids' => $priorMoves->pluck('id')->values()->all()]);
                }
            }
        }

        foreach (['RETURN', 'WASTAGE', 'STOCK_ADJUSTMENT', 'DISCOUNT'] as $type) {
            foreach ($observations->where('event_type', $type)->groupBy('currency') as $currency => $currencyEvents) {
                // Prefer recorded amount; for stock movements and wastage derive value
                // from quantity × unit cost when amount was not supplied.
                $valueOf = fn ($o) => $o->amount !== null ? (float) $o->amount
                    : (($o->quantity !== null && $o->unit_cost !== null) ? abs((float) $o->quantity * (float) $o->unit_cost) : null);
                $events = $currencyEvents->filter(fn ($o) => $o->occurred_on >= $start && $o->occurred_on <= $end && $valueOf($o) !== null);
                $amounts = $events->map($valueOf);
                if ($type === 'DISCOUNT') {
                    $prior = $currencyEvents->filter(fn ($o) => $o->occurred_on >= $priorStart && $o->occurred_on <= $priorEnd && $o->amount !== null)
                        ->pluck('amount')->map(fn ($v) => (float) $v)->all();
                    if (count($prior) >= $minimum && $amounts->count() >= $minimum) {
                        $baseline = $this->median($prior);
                        $expected = $baseline * $amounts->count();
                        if ($expected > 0 && $amounts->sum() >= $expected * 1.25) {
                            $impact = max(0, $amounts->sum() - $expected);
                            $alerts[] = $this->alert('DISCOUNT_SPIKE', (string) $currency, 'Recorded discounts increased against historical baseline',
                                'MEDIUM', $impact, 2, ['event_type' => $type, 'currency' => (string) $currency,
                                    'historical_median_discount' => round($baseline, 2), 'current_discount_total' => round($amounts->sum(), 2),
                                    'expected_total' => round($expected, 2), 'increase_percent' => round(($amounts->sum() - $expected) / $expected * 100, 2),
                                    'evidence_ids' => $events->pluck('id')->values()->all(),
                                    'classification' => 'RECORDED_DISCOUNT_VARIANCE_REQUIRES_REVIEW']);
                        }
                    }
                    continue;
                }
                $priorEvents = $currencyEvents->filter(fn ($o) => $o->occurred_on >= $priorStart && $o->occurred_on <= $priorEnd && $valueOf($o) !== null);
                $priorValues = $priorEvents->map($valueOf)->values()->all();
                if ($amounts->count() >= $minimum && count($priorValues) >= $minimum) {
                    $baseline = $this->median($priorValues);
                    $mad = $this->median(array_map(fn ($v) => abs($v - $baseline), $priorValues));
                    $recommendedLimit = max($baseline * 1.5, $baseline + (3 * $mad));
                    $configured = (float) ($custom['anomaly_amount'] ?? ($recommendedThresholds['anomaly_amount_by_currency'][$currency] ?? 0));
                    $limit = $configured > 0 ? $configured : $recommendedLimit;
                    if ($amounts->sum() >= $limit * max(1, $amounts->count() / max(1, count($priorValues)))) {
                        $alerts[] = $this->alert($type.'_RECORDED_VALUE', (string) $currency, 'Recorded '.$type.' value is unusually high', 'MEDIUM',
                            max(0, $amounts->sum() - ($baseline * $amounts->count())), 2,
                            ['event_type' => $type, 'currency' => (string) $currency,
                                'recorded_value' => round($amounts->sum(), 2), 'historical_median_event_value' => round($baseline, 2),
                                'recommended_event_threshold' => round($recommendedLimit, 2), 'effective_event_threshold' => round($limit, 2),
                                'evidence_ids' => $events->pluck('id')->values()->all(),
                                'comparison_ids' => $priorEvents->pluck('id')->values()->all(),
                                'classification' => 'HISTORICAL_VARIANCE_REQUIRES_OWNER_REVIEW']);
                    }
                }
            }
        }
        return $alerts;
    }

    public function recommendThresholds($observations, int $minimum, array $custom): array
    {
        $cutoff = now()->subDays(30)->toDateString();
        $costsByCurrency = $observations->where('event_type', 'PURCHASE')
            ->filter(fn ($o) => $o->occurred_on < $cutoff && $o->unit_cost !== null)->groupBy('currency');
        $absoluteByCurrency = [];
        foreach ($costsByCurrency as $currency => $items) {
            $values = $items->pluck('unit_cost')->map(fn ($v) => (float) $v)->all();
            if (count($values) >= $minimum) $absoluteByCurrency[strtoupper((string) $currency)] = round($this->median($values) * 0.15, 2);
        }
        $absolute = count($absoluteByCurrency) === 1 ? reset($absoluteByCurrency) : null;
        $costChanges = [];
        foreach ($costsByCurrency as $items) {
            $values = $items->pluck('unit_cost')->map(fn ($v) => (float) $v)->values()->all();
            if (count($values) >= $minimum) {
                $median = $this->median($values);
                $mad = $this->median(array_map(fn ($v) => abs($v - $median), $values));
                $costChanges[] = $median > 0 ? min(100, max(1, round(($mad / $median) * 300, 2))) : 15;
            }
        }
        $recommendedCostPercent = $costChanges === [] ? 15 : round($this->median($costChanges), 2);
        $marginDrops = [];
        $marginRows = $observations->where('event_type', 'SALE')->filter(fn ($o) => $o->unit_price !== null && $o->unit_cost !== null && (float) $o->unit_price > 0);
        foreach ($marginRows->groupBy(fn ($o) => strtoupper((string) $o->currency)) as $currency => $rows) {
            $margins = $rows->map(fn ($o) => (((float) $o->unit_price - (float) $o->unit_cost) / (float) $o->unit_price) * 100)->values()->all();
            if (count($margins) >= $minimum) {
                $center = $this->median($margins);
                $mad = $this->median(array_map(fn ($v) => abs($v - $center), $margins));
                $marginDrops[strtoupper((string) $currency)] = round(max(1, min(25, 3 * 1.4826 * $mad)), 2);
            }
        }
        $anomalyAmounts = [];
        foreach ($observations->whereIn('event_type', ['RETURN', 'WASTAGE', 'STOCK_ADJUSTMENT', 'DISCOUNT'])->groupBy('currency') as $currency => $rows) {
            $values = $rows->map(fn ($o) => $o->amount !== null ? (float) $o->amount :
                (($o->quantity !== null && $o->unit_cost !== null) ? abs((float) $o->quantity * (float) $o->unit_cost) : null))
                ->filter(fn ($v) => $v !== null)->values()->all();
            if (count($values) >= $minimum) {
                $center = $this->median($values);
                $mad = $this->median(array_map(fn ($v) => abs($v - $center), $values));
                $anomalyAmounts[strtoupper((string) $currency)] = round(max($center * 1.5, $center + (3 * 1.4826 * $mad)), 2);
            }
        }
        $marginDefault = count($marginDrops) === 1 ? reset($marginDrops) : null;
        $anomalyDefault = count($anomalyAmounts) === 1 ? reset($anomalyAmounts) : null;
        $recommended = ['cost_increase_percent' => $recommendedCostPercent, 'cost_increase_absolute' => $absolute, 'cost_increase_absolute_by_currency' => $absoluteByCurrency,
            'margin_drop_percentage_points' => $marginDefault, 'margin_drop_percentage_points_by_currency' => $marginDrops,
            'anomaly_amount' => $anomalyDefault, 'anomaly_amount_by_currency' => $anomalyAmounts,
            'historical_median_unit_cost_by_currency' => array_map(fn ($amount) => round($amount / 0.15, 2), $absoluteByCurrency),
            'method' => 'Robust median absolute deviation (MAD), currency-separated, with minimum sample safeguards. A missing recommendation means insufficient comparable history.'];
        return ['recommended' => $recommended, 'configured' => $custom, 'effective' => array_merge($recommended, $custom)];
    }

    public function dataGaps($observations): array
    {
        return [
            'missing_product' => $observations->whereNull('product_name')->count(),
            'missing_category' => $observations->whereNull('category_name')->count(),
            'missing_unit_cost' => $observations->whereIn('event_type', ['PURCHASE', 'SALE'])->whereNull('unit_cost')->count(),
            'missing_unit_price' => $observations->where('event_type', 'SALE')->whereNull('unit_price')->count(),
            'missing_quantity' => $observations->whereNull('quantity')->count(),
            'note' => 'Detections requiring unavailable fields are suppressed; recorded returns, wastage or adjustments are not treated as proof of fraud or theft.',
        ];
    }

    private function alert(string $type, string $subject, string $title, string $severity, float $impact, int $rank, array $evidence): array
    {
        $identity = [$type, mb_strtolower(trim($subject)), strtoupper((string) ($evidence['currency'] ?? 'INR')), mb_strtolower(trim((string) ($evidence['supplier'] ?? '')))];
        // Alert identity must not include changing evidence IDs or amounts: otherwise
        // each new observation creates a new alert and hides its saved workflow/history.
        $key = strtoupper(substr(hash('sha256', implode('|', $identity)), 0, 40));
        return ['id' => $key, 'type' => $type, 'subject' => $subject, 'title' => $title, 'severity' => $severity,
            'severity_rank' => $rank, 'estimated_impact' => round($impact, 2), 'currency' => strtoupper((string) ($evidence['currency'] ?? 'INR')),
            'confidence' => count($evidence['evidence_ids'] ?? []) >= 3 ? 'HIGH' : 'MEDIUM',
            'classification' => 'POTENTIAL_LEAKAGE_OR_ANOMALY', 'evidence' => $evidence];
    }

    private function median(array $values): float
    {
        if ($values === []) return 0;
        sort($values, SORT_NUMERIC);
        $mid = intdiv(count($values), 2);
        return count($values) % 2 ? (float) $values[$mid] : ((float) $values[$mid - 1] + (float) $values[$mid]) / 2;
    }

}
