<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ProfitLeakageController extends Controller
{
    private const TYPES = ['PURCHASE', 'SALE', 'RETURN', 'WASTAGE', 'STOCK_ADJUSTMENT'];

    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspace] = $this->scope($request, $businessId, $access);
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'event_type' => ['nullable', 'in:'.implode(',', self::TYPES)],
            'product' => ['nullable', 'string', 'max:200'],
        ]);
        $query = DB::table('f1_observations')->where('workspace_id', $workspace)->where('business_id', $businessId);
        if (! empty($data['from'])) $query->where('occurred_on', '>=', $data['from']);
        if (! empty($data['to'])) $query->where('occurred_on', '<=', $data['to']);
        if (! empty($data['event_type'])) $query->where('event_type', $data['event_type']);
        if (! empty($data['product'])) $query->where('product_name', $data['product']);
        return response()->json(['data' => ['observations' => $query->orderByDesc('occurred_on')->limit(500)->get()]]);
    }

    public function store(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspace, $user] = $this->scope($request, $businessId, $access);
        $data = $this->validateObservation($request->all());
        $id = (string) Str::uuid();
        DB::table('f1_observations')->insert($this->observationRow($id, $workspace, $businessId, $user, $data, 'MANUAL'));
        $audit->record('f1.observation.created', $workspace, $user, ['business_id' => $businessId, 'observation_id' => $id]);
        return response()->json(['data' => DB::table('f1_observations')->where('id', $id)->first()], 201);
    }

    public function importCsv(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspace, $user] = $this->scope($request, $businessId, $access);
        $file = $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']])['file'];
        $handle = fopen($file->getRealPath(), 'rb');
        abort_if($handle === false, 422, 'The CSV file could not be read.');
        $headers = fgetcsv($handle);
        if (! is_array($headers)) { fclose($handle); abort(422, 'The CSV file is empty.'); }
        $headers = array_map(fn ($v) => strtolower(trim((string) $v)), $headers);
        $required = ['event_type', 'occurred_on'];
        if (array_diff($required, $headers) !== []) {
            fclose($handle);
            abort(422, 'CSV must include event_type and occurred_on. Optional columns: product_name, supplier_name, quantity, unit_cost, unit_price, amount, currency, reference, notes.');
        }
        $rows = [];
        $line = 1;
        while (($values = fgetcsv($handle)) !== false) {
            $line++;
            if ($values === [null] || count(array_filter($values, fn ($v) => trim((string) $v) !== '')) === 0) continue;
            if (count($values) !== count($headers)) { fclose($handle); abort(422, "CSV row {$line} has an invalid column count."); }
            $row = Validator::make(array_combine($headers, $values), [
                'event_type' => ['required', 'in:'.implode(',', self::TYPES)],
                'occurred_on' => ['required', 'date_format:Y-m-d'],
                'product_name' => ['nullable', 'string', 'max:200'],
                'supplier_name' => ['nullable', 'string', 'max:200'],
                'quantity' => ['nullable', 'numeric', 'gt:0'],
                'unit_cost' => ['nullable', 'numeric', 'gte:0'],
                'unit_price' => ['nullable', 'numeric', 'gte:0'],
                'amount' => ['nullable', 'numeric', 'gte:0'],
                'currency' => ['nullable', 'string', 'size:3'],
                'reference' => ['nullable', 'string', 'max:120'],
                'notes' => ['nullable', 'string', 'max:1000'],
            ])->validate();
            $rows[] = $this->validateObservation($row);
            if (count($rows) > 1000) { fclose($handle); abort(422, 'A maximum of 1,000 rows can be imported per file.'); }
        }
        fclose($handle);
        abort_if($rows === [], 422, 'The CSV file contains no data rows.');
        $ids = DB::transaction(function () use ($rows, $workspace, $businessId, $user): array {
            $ids = [];
            foreach ($rows as $row) {
                $id = (string) Str::uuid();
                DB::table('f1_observations')->insert($this->observationRow($id, $workspace, $businessId, $user, $row, 'CSV'));
                $ids[] = $id;
            }
            return $ids;
        });
        $audit->record('f1.observations.csv_imported', $workspace, $user, ['business_id' => $businessId, 'count' => count($ids)]);
        return response()->json(['data' => ['imported_count' => count($ids), 'observation_ids' => $ids]], 201);
    }

    public function settings(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspace] = $this->scope($request, $businessId, $access);
        $settings = DB::table('f1_settings')->where('workspace_id', $workspace)->where('business_id', $businessId)->first();
        return response()->json(['data' => [
            'minimum_samples' => $settings->minimum_samples ?? 3,
            'custom_thresholds' => $settings?->custom_thresholds ? json_decode($settings->custom_thresholds, true) : [],
            'threshold_mode' => 'AI_RECOMMENDED_WITH_USER_OVERRIDES',
            'supported_history_days' => [30, 60, 90],
        ]]);
    }

    public function updateSettings(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspace, $user] = $this->scope($request, $businessId, $access);
        $data = $request->validate([
            'minimum_samples' => ['sometimes', 'integer', 'min:3', 'max:100'],
            'custom_thresholds' => ['sometimes', 'array'],
            'custom_thresholds.cost_increase_percent' => ['sometimes', 'numeric', 'gt:0', 'max:500'],
            'custom_thresholds.margin_drop_percentage_points' => ['sometimes', 'numeric', 'gt:0', 'max:100'],
            'custom_thresholds.anomaly_amount' => ['sometimes', 'numeric', 'gt:0'],
        ]);
        $existing = DB::table('f1_settings')->where('workspace_id', $workspace)->where('business_id', $businessId)->first();
        $thresholds = array_merge($existing?->custom_thresholds ? json_decode($existing->custom_thresholds, true) : [], $data['custom_thresholds'] ?? []);
        DB::table('f1_settings')->updateOrInsert(
            ['workspace_id' => $workspace, 'business_id' => $businessId],
            ['id' => $existing->id ?? (string) Str::uuid(), 'custom_thresholds' => json_encode($thresholds),
                'minimum_samples' => $data['minimum_samples'] ?? $existing->minimum_samples ?? 3,
                'updated_by_user_id' => $user, 'created_at' => $existing->created_at ?? now(), 'updated_at' => now()]
        );
        $audit->record('f1.settings.updated', $workspace, $user, ['business_id' => $businessId]);
        return $this->settings($request, $businessId, $access);
    }

    public function dashboard(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspace] = $this->scope($request, $businessId, $access);
        $days = (int) $request->query('days', 30);
        abort_unless(in_array($days, [30, 60, 90], true), 422, 'History days must be 30, 60 or 90.');
        $all = DB::table('f1_observations')->where('workspace_id', $workspace)->where('business_id', $businessId)
            ->where('occurred_on', '>=', now()->subDays(365)->toDateString())->orderBy('occurred_on')->get();
        $settings = DB::table('f1_settings')->where('workspace_id', $workspace)->where('business_id', $businessId)->first();
        $custom = $settings?->custom_thresholds ? json_decode($settings->custom_thresholds, true) : [];
        $minimum = (int) ($settings->minimum_samples ?? 3);
        $alerts = $this->detect($all, $days, $minimum, $custom);
        $actions = DB::table('f1_alert_actions')->where('workspace_id', $workspace)->where('business_id', $businessId)->get()->keyBy('alert_key');
        foreach ($alerts as &$alert) {
            $action = $actions->get($alert['id']);
            $alert['workflow_status'] = $action->action ?? 'OPEN';
            $alert['assigned_to_user_id'] = $action->assigned_to_user_id ?? null;
            $alert['action_reason'] = $action->reason ?? null;
            $alert['action_note'] = $action->note ?? null;
        }
        unset($alert);
        usort($alerts, fn ($a, $b) => [$b['severity_rank'], $b['estimated_impact']] <=> [$a['severity_rank'], $a['estimated_impact']]);
        return response()->json(['data' => [
            'period_days' => $days, 'alerts' => $alerts, 'alert_count' => count($alerts),
            'open_count' => count(array_filter($alerts, fn ($a) => $a['workflow_status'] === 'OPEN')),
            'observation_count' => $all->count(),
            'readiness' => $all->count() >= $minimum ? 'AVAILABLE' : 'NOT_ENOUGH_DATA',
            'thresholds' => $this->recommendThresholds($all, $minimum, $custom),
            'data_gaps' => $this->dataGaps($all),
        ]]);
    }

    public function action(Request $request, string $businessId, string $alertKey, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspace, $user] = $this->scope($request, $businessId, $access);
        $data = $request->validate([
            'action' => ['required', 'in:ACKNOWLEDGED,ASSIGNED,DISMISSED,RESOLVED'],
            'assigned_to_user_id' => ['nullable', 'uuid'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        abort_if($data['action'] === 'DISMISSED' && ! filled($data['reason'] ?? null), 422, 'A reason is required when dismissing an alert.');
        if ($data['action'] === 'ASSIGNED') {
            abort_if(empty($data['assigned_to_user_id']), 422, 'Choose a workspace member to assign this alert.');
            abort_unless(DB::table('workspace_memberships')->where('workspace_id', $workspace)
                ->where('user_id', $data['assigned_to_user_id'])->exists(), 422, 'The assignee is not a member of this workspace.');
        }
        $valid = $this->detect(
            DB::table('f1_observations')->where('workspace_id', $workspace)->where('business_id', $businessId)->where('occurred_on', '>=', now()->subDays(365)->toDateString())->orderBy('occurred_on')->get(),
            30, 3, []
        );
        abort_unless(collect($valid)->contains(fn ($a) => $a['id'] === $alertKey), 404, 'Profit leakage alert not found.');
        $now = now();
        DB::table('f1_alert_actions')->updateOrInsert(
            ['workspace_id' => $workspace, 'business_id' => $businessId, 'alert_key' => $alertKey],
            ['id' => (string) Str::uuid(), 'action' => $data['action'],
                'assigned_to_user_id' => $data['assigned_to_user_id'] ?? null,
                'reason' => $data['reason'] ?? null, 'note' => $data['note'] ?? null,
                'acted_by_user_id' => $user, 'created_at' => $now, 'updated_at' => $now]
        );
        $audit->record('f1.alert.'.$data['action'], $workspace, $user, ['business_id' => $businessId, 'alert_key' => $alertKey]);
        return response()->json(['data' => ['alert_key' => $alertKey, 'workflow_status' => $data['action']]]);
    }

    private function detect($observations, int $days, int $minimum, array $custom): array
    {
        $end = now()->subDay()->toDateString();
        $start = now()->subDays($days)->toDateString();
        $priorStart = now()->subDays($days * 2)->toDateString();
        $priorEnd = now()->subDays($days + 1)->toDateString();
        $alerts = [];
        $groups = $observations->filter(fn ($o) => filled($o->product_name))->groupBy(fn ($o) => mb_strtolower(trim($o->product_name)));
        foreach ($groups as $productKey => $items) {
            $purchase = $items->where('event_type', 'PURCHASE');
            $current = $purchase->filter(fn ($o) => $o->occurred_on >= $start && $o->occurred_on <= $end && $o->unit_cost !== null);
            $prior = $purchase->filter(fn ($o) => $o->occurred_on >= $priorStart && $o->occurred_on <= $priorEnd && $o->unit_cost !== null);
            if ($prior->count() >= $minimum && $current->isNotEmpty()) {
                $baseline = $this->median($prior->pluck('unit_cost')->map(fn ($v) => (float) $v)->all());
                $latest = (float) $current->sortByDesc('occurred_on')->first()->unit_cost;
                $change = $baseline > 0 ? (($latest - $baseline) / $baseline) * 100 : 0;
                $limit = (float) ($custom['cost_increase_percent'] ?? 15);
                if ($change >= $limit) {
                    $impact = max(0, ($latest - $baseline) * (float) ($current->sortByDesc('occurred_on')->first()->quantity ?? 1));
                    $alerts[] = $this->alert('PURCHASE_COST_INCREASE', $productKey, 'Purchase cost increased', $change >= 30 ? 'HIGH' : 'MEDIUM',
                        $impact, $change >= 30 ? 3 : 2, ['product' => $productKey, 'historical_average_unit_cost' => round($baseline, 2),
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
                $limit = (float) ($custom['margin_drop_percentage_points'] ?? 5);
                if ($drop >= $limit) {
                    $impact = $nowSales->sum(fn ($o) => max(0, ((float) $o->unit_cost - ((float) $o->unit_price * (1 - $oldMargin / 100))) * (float) ($o->quantity ?? 1)));
                    $alerts[] = $this->alert('MARGIN_DETERIORATION', $productKey, 'Product margin deteriorated', $drop >= 10 ? 'HIGH' : 'MEDIUM',
                        $impact, $drop >= 10 ? 3 : 2, ['product' => $productKey, 'previous_margin_percent' => round($oldMargin, 2),
                            'current_margin_percent' => round($newMargin, 2), 'drop_percentage_points' => round($drop, 2),
                            'threshold_percentage_points' => $limit, 'evidence_ids' => $nowSales->pluck('id')->values()->all(),
                            'comparison_ids' => $oldSales->pluck('id')->values()->all()]);
                }
            }
        }
        foreach (['RETURN', 'WASTAGE', 'STOCK_ADJUSTMENT'] as $type) {
            $events = $observations->where('event_type', $type)->filter(fn ($o) => $o->occurred_on >= $start && $o->occurred_on <= $end);
            $amounts = $events->pluck('amount')->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v);
            $limit = (float) ($custom['anomaly_amount'] ?? 0);
            if ($amounts->count() >= $minimum && $limit > 0 && $amounts->sum() >= $limit) {
                $alerts[] = $this->alert($type.'_RECORDED_VALUE', $type, 'Recorded '.$type.' value exceeded configured threshold', 'MEDIUM',
                    $amounts->sum(), 2, ['event_type' => $type, 'recorded_value' => round($amounts->sum(), 2),
                        'configured_threshold' => $limit, 'evidence_ids' => $events->pluck('id')->values()->all(),
                        'classification' => 'RECORDED_VALUE_NOT_PROOF_OF_LEAKAGE']);
            }
        }
        return $alerts;
    }

    private function recommendThresholds($observations, int $minimum, array $custom): array
    {
        $cutoff = now()->subDays(30)->toDateString();
        $costs = $observations->where('event_type', 'PURCHASE')
            ->filter(fn ($o) => $o->occurred_on < $cutoff && $o->unit_cost !== null)
            ->pluck('unit_cost')->map(fn ($v) => (float) $v)->all();
        $baseline = count($costs) >= $minimum ? $this->median($costs) : null;
        $recommended = ['cost_increase_percent' => 15, 'cost_increase_absolute' => $baseline === null ? null : round($baseline * 0.15, 2),
            'margin_drop_percentage_points' => 5, 'anomaly_amount' => null,
            'method' => 'Data-driven historical median where eligible; conservative default until sufficient business history exists.'];
        return ['recommended' => $recommended, 'configured' => $custom, 'effective' => array_merge($recommended, $custom)];
    }

    private function dataGaps($observations): array
    {
        return [
            'missing_product' => $observations->whereNull('product_name')->count(),
            'missing_unit_cost' => $observations->whereIn('event_type', ['PURCHASE', 'SALE'])->whereNull('unit_cost')->count(),
            'missing_unit_price' => $observations->where('event_type', 'SALE')->whereNull('unit_price')->count(),
            'missing_quantity' => $observations->whereNull('quantity')->count(),
            'note' => 'Detections requiring unavailable fields are suppressed; recorded returns, wastage or adjustments are not treated as proof of fraud or theft.',
        ];
    }

    private function alert(string $type, string $subject, string $title, string $severity, float $impact, int $rank, array $evidence): array
    {
        $key = strtoupper(substr(hash('sha256', $type.'|'.$subject.'|'.json_encode($evidence)), 0, 40));
        return ['id' => $key, 'type' => $type, 'subject' => $subject, 'title' => $title, 'severity' => $severity,
            'severity_rank' => $rank, 'estimated_impact' => round($impact, 2), 'currency' => 'INR',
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

    private function validateObservation(array $data): array
    {
        return Validator::make($data, [
            'event_type' => ['required', 'in:'.implode(',', self::TYPES)],
            'occurred_on' => ['required', 'date_format:Y-m-d'],
            'product_name' => ['nullable', 'string', 'max:200'],
            'supplier_name' => ['nullable', 'string', 'max:200'],
            'quantity' => ['nullable', 'numeric', 'gt:0'],
            'unit_cost' => ['nullable', 'numeric', 'gte:0'],
            'unit_price' => ['nullable', 'numeric', 'gte:0'],
            'amount' => ['nullable', 'numeric', 'gte:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ])->validate();
    }

    private function observationRow(string $id, string $workspace, string $business, string $user, array $data, string $source): array
    {
        return ['id' => $id, 'workspace_id' => $workspace, 'business_id' => $business,
            'event_type' => $data['event_type'], 'occurred_on' => $data['occurred_on'],
            'product_name' => $data['product_name'] ?? null, 'supplier_name' => $data['supplier_name'] ?? null,
            'quantity' => $data['quantity'] ?? null, 'unit_cost' => $data['unit_cost'] ?? null,
            'unit_price' => $data['unit_price'] ?? null, 'amount' => $data['amount'] ?? null,
            'currency' => strtoupper($data['currency'] ?? 'INR'), 'reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null, 'source_type' => $source, 'created_by_user_id' => $user,
            'created_at' => now(), 'updated_at' => now()];
    }

    private function scope(Request $request, string $businessId, WorkspaceBusinessAccess $access): array
    {
        $workspace = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $user = (string) $request->user()->id;
        abort_unless($access->allows($workspace, $user, (string) $membership->role_key, $businessId), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspace)->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);
        return [$workspace, $user];
    }
}
