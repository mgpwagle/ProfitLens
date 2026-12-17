<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ProfitLeakageController extends Controller
{
    private const TYPES = ['PURCHASE', 'SALE', 'RETURN', 'WASTAGE', 'STOCK_ADJUSTMENT', 'DISCOUNT'];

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
        if (isset($headers[0])) $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]) ?? $headers[0];
        abort_if(count($headers) !== count(array_unique($headers)), 422, 'CSV headers must be unique.');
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
                'category_name' => ['nullable', 'string', 'max:160'],
                'supplier_name' => ['nullable', 'string', 'max:200'],
                'quantity' => ['nullable', 'numeric', 'gt:0'],
                'stock_adjustment_direction' => ['nullable', 'in:INCREASE,DECREASE'],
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

    public function importXlsx(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspace, $user] = $this->scope($request, $businessId, $access);
        $file = $request->validate(['file' => ['required', 'file', 'mimes:xlsx', 'max:5120']])['file'];
        try {
            $extracted = app(\App\Services\XlsxInvoiceParser::class)->extract($file->get());
        } catch (\Throwable $exception) {
            Log::warning('Profit leakage XLSX import parsing failed.', [
                'workspace_id' => $workspace,
                'business_id' => $businessId,
                'exception_class' => $exception::class,
            ]);
            throw ValidationException::withMessages(['file' => ['The XLSX file could not be safely parsed.']]);
        }
        $documentType = $extracted['document_type'] ?? 'OTHER';
        abort_unless(in_array($documentType, ['PURCHASE_INVOICE', 'SALES_INVOICE'], true), 422,
            'The first worksheet must identify a purchase or sales invoice.');
        $eventType = $documentType === 'PURCHASE_INVOICE' ? 'PURCHASE' : 'SALE';
        $date = $extracted['invoice_date'] ?? null;
        abort_if(! is_string($date), 422, 'The XLSX invoice date is required.');
        $items = $extracted['line_items'] ?? [];
        abort_if(! is_array($items) || $items === [] || count($items) > 500, 422, 'The XLSX file must contain 1 to 500 valid line items.');
        $rows = [];
        foreach ($items as $index => $item) {
            $rows[] = $this->validateObservation([
                'event_type' => $eventType, 'occurred_on' => $date,
                'product_name' => $item['description'] ?? null,
                'supplier_name' => $extracted['supplier_name'] ?? null,
                'quantity' => $item['quantity'] ?? null,
                'unit_cost' => $eventType === 'PURCHASE' ? ($item['rate'] ?? null) : null,
                'unit_price' => $eventType === 'SALE' ? ($item['rate'] ?? null) : null,
                'amount' => $item['line_total'] ?? null,
                'currency' => $extracted['currency'] ?? 'INR',
                'reference' => $extracted['invoice_number'] ?? ('XLSX-ROW-'.($index + 2)),
                'notes' => 'Imported from XLSX worksheet row '.($index + 2).'; owner review required.',
            ]);
        }
        $ids = DB::transaction(function () use ($rows, $workspace, $businessId, $user): array {
            $ids = [];
            foreach ($rows as $row) {
                $id = (string) Str::uuid();
                DB::table('f1_observations')->insert($this->observationRow($id, $workspace, $businessId, $user, $row, 'XLSX'));
                $ids[] = $id;
            }
            return $ids;
        });
        $audit->record('f1.observations.xlsx_imported', $workspace, $user, ['business_id' => $businessId, 'count' => count($ids)]);
        return response()->json(['data' => ['imported_count' => count($ids), 'observation_ids' => $ids, 'source_type' => 'XLSX']], 201);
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
        $thresholds = array_key_exists('custom_thresholds', $data)
            ? $data['custom_thresholds']
            : ($existing?->custom_thresholds ? json_decode($existing->custom_thresholds, true) : []);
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

    public function history(Request $request, string $businessId, string $alertKey, WorkspaceBusinessAccess $access)
    {
        [$workspace] = $this->scope($request, $businessId, $access);
        $events = DB::table('f1_alert_action_events')
            ->where('workspace_id', $workspace)->where('business_id', $businessId)->where('alert_key', $alertKey)
            ->orderByDesc('created_at')->limit(100)->get();
        return response()->json(['data' => ['events' => $events]]);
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
                ->where('user_id', $data['assigned_to_user_id'])->where('status', 'ACTIVE')->exists(), 422, 'The assignee is not an active member of this workspace.');
        }
        $settings = DB::table('f1_settings')->where('workspace_id', $workspace)->where('business_id', $businessId)->first();
        $minimum = (int) ($settings->minimum_samples ?? 3);
        $custom = $settings?->custom_thresholds ? json_decode($settings->custom_thresholds, true) : [];
        $observations = DB::table('f1_observations')->where('workspace_id', $workspace)->where('business_id', $businessId)
            ->where('occurred_on', '>=', now()->subDays(365)->toDateString())->orderBy('occurred_on')->get();
        $valid = collect([30, 60, 90])->flatMap(fn ($days) => $this->detect($observations, $days, $minimum, $custom));
        abort_unless($valid->contains(fn ($alert) => $alert['id'] === $alertKey), 404, 'Profit leakage alert not found.');
        $now = now();
        DB::table('f1_alert_actions')->updateOrInsert(
            ['workspace_id' => $workspace, 'business_id' => $businessId, 'alert_key' => $alertKey],
            ['id' => (string) Str::uuid(), 'action' => $data['action'],
                'assigned_to_user_id' => $data['assigned_to_user_id'] ?? null,
                'reason' => $data['reason'] ?? null, 'note' => $data['note'] ?? null,
                'acted_by_user_id' => $user, 'created_at' => $now, 'updated_at' => $now]
        );
        DB::table('f1_alert_action_events')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace, 'business_id' => $businessId,
            'alert_key' => $alertKey, 'action' => $data['action'],
            'assigned_to_user_id' => $data['assigned_to_user_id'] ?? null,
            'reason' => $data['reason'] ?? null, 'note' => $data['note'] ?? null,
            'acted_by_user_id' => $user, 'created_at' => $now,
        ]);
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

    private function recommendThresholds($observations, int $minimum, array $custom): array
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

    private function dataGaps($observations): array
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

    private function validateObservation(array $data): array
    {
        return Validator::make($data, [
            'event_type' => ['required', 'in:'.implode(',', self::TYPES)],
            'occurred_on' => ['required', 'date_format:Y-m-d'],
            'product_name' => ['nullable', 'string', 'max:200'],
            'category_name' => ['nullable', 'string', 'max:160'],
            'supplier_name' => ['nullable', 'string', 'max:200'],
            'quantity' => ['nullable', 'numeric', 'gt:0'],
            'stock_adjustment_direction' => ['nullable', 'in:INCREASE,DECREASE'],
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
            'product_name' => $data['product_name'] ?? null, 'category_name' => $data['category_name'] ?? null, 'supplier_name' => $data['supplier_name'] ?? null,
            'quantity' => $data['quantity'] ?? null, 'stock_adjustment_direction' => $data['stock_adjustment_direction'] ?? null, 'unit_cost' => $data['unit_cost'] ?? null,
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
