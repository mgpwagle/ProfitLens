<?php

namespace App\BusinessObjects\Features;

use App\Http\Controllers\Controller;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\BusinessObjects\Features\F1ProfitLeakageBusinessObject;
use Illuminate\Http\Request;

use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class F1ProfitLeakageWorkflowBusinessObject extends Controller
{
    private const TYPES = ['PURCHASE', 'SALE', 'RETURN', 'WASTAGE', 'STOCK_ADJUSTMENT', 'DISCOUNT'];

    public function index(Request $request, string $businessId, F1ProfitLeakageBusinessObject $bo)
    {
        [$workspace] = $this->scope($request, $businessId, $bo);
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'event_type' => ['nullable', 'in:'.implode(',', self::TYPES)],
            'product' => ['nullable', 'string', 'max:200'],
        ]);
        $filters = [];
        if (! empty($data['from'])) $filters[] = ['occurred_on', '>=', $data['from']];
        if (! empty($data['to'])) $filters[] = ['occurred_on', '<=', $data['to']];
        if (! empty($data['event_type'])) $filters[] = ['event_type', '=', $data['event_type']];
        if (! empty($data['product'])) $filters[] = ['product_name', '=', $data['product']];
        return response()->json(['data' => ['observations' => $bo->observations($workspace, $businessId, $filters, [['occurred_on','desc']], 500)]]);
    }

    public function store(Request $request, string $businessId, AuditLogger $audit, F1ProfitLeakageBusinessObject $bo)
    {
        [$workspace, $user] = $this->scope($request, $businessId, $bo);
        $data = $this->validateObservation($request->all());
        $id = (string) Str::uuid();
        $record = $bo->createObservation($this->observationRow($id, $workspace, $businessId, $user, $data, 'MANUAL'), $audit, $workspace, $user, 'f1.observation.created');
        
        return response()->json(['data' => $record], 201);
    }

    public function importCsv(Request $request, string $businessId, AuditLogger $audit, F1ProfitLeakageBusinessObject $bo)
    {
        [$workspace, $user] = $this->scope($request, $businessId, $bo);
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
        $ids = $bo->importObservations($rows, $workspace, $businessId, $user, 'CSV', $audit, 'f1.observations.csv_imported');
        
        return response()->json(['data' => ['imported_count' => count($ids), 'observation_ids' => $ids]], 201);
    }

    public function importXlsx(Request $request, string $businessId, AuditLogger $audit, F1ProfitLeakageBusinessObject $bo)
    {
        [$workspace, $user] = $this->scope($request, $businessId, $bo);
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
        $ids = $bo->importObservations($rows, $workspace, $businessId, $user, 'XLSX', $audit, 'f1.observations.xlsx_imported');
        
        return response()->json(['data' => ['imported_count' => count($ids), 'observation_ids' => $ids, 'source_type' => 'XLSX']], 201);
    }

    public function settings(Request $request, string $businessId, F1ProfitLeakageBusinessObject $bo)
    {
        [$workspace] = $this->scope($request, $businessId, $bo);
        $settings = $bo->getSettings($workspace, $businessId);
        return response()->json(['data' => [
            'minimum_samples' => $settings->minimum_samples ?? 3,
            'custom_thresholds' => $settings?->custom_thresholds ? json_decode($settings->custom_thresholds, true) : [],
            'threshold_mode' => 'AI_RECOMMENDED_WITH_USER_OVERRIDES',
            'supported_history_days' => [30, 60, 90],
        ]]);
    }

    public function updateSettings(Request $request, string $businessId, AuditLogger $audit, F1ProfitLeakageBusinessObject $bo)
    {
        [$workspace, $user] = $this->scope($request, $businessId, $bo);
        $data = $request->validate([
            'minimum_samples' => ['sometimes', 'integer', 'min:3', 'max:100'],
            'custom_thresholds' => ['sometimes', 'array'],
            'custom_thresholds.cost_increase_percent' => ['sometimes', 'numeric', 'gt:0', 'max:500'],
            'custom_thresholds.margin_drop_percentage_points' => ['sometimes', 'numeric', 'gt:0', 'max:100'],
            'custom_thresholds.anomaly_amount' => ['sometimes', 'numeric', 'gt:0'],
        ]);
        $existing = $bo->getSettings($workspace, $businessId);
        $thresholds = array_key_exists('custom_thresholds', $data)
            ? $data['custom_thresholds']
            : ($existing?->custom_thresholds ? json_decode($existing->custom_thresholds, true) : []);
        $bo->saveSettings($workspace, $businessId, $user, $data, $audit);
        
        return $this->settings($request, $businessId, $bo);
    }

    public function dashboard(Request $request, string $businessId, F1ProfitLeakageBusinessObject $bo)
    {
        [$workspace] = $this->scope($request, $businessId, $bo);
        $days = (int) $request->query('days', 30);
        abort_unless(in_array($days, [30, 60, 90], true), 422, 'History days must be 30, 60 or 90.');
        $all = $bo->observations($workspace, $businessId, [['occurred_on', '>=', now()->subDays(365)->toDateString()]], [['occurred_on','asc']], 2000);
        $settings = $bo->getSettings($workspace, $businessId);
        $custom = $settings?->custom_thresholds ? json_decode($settings->custom_thresholds, true) : [];
        $minimum = (int) ($settings->minimum_samples ?? 3);
        $alerts = $bo->detect($all, $days, $minimum, $custom);
        $actions = $bo->actions($workspace, $businessId);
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
            'thresholds' => $bo->recommendThresholds($all, $minimum, $custom),
            'data_gaps' => $bo->dataGaps($all),
        ]]);
    }

    public function history(Request $request, string $businessId, string $alertKey, F1ProfitLeakageBusinessObject $bo)
    {
        [$workspace] = $this->scope($request, $businessId, $bo);
        $events = $bo->historyEvents($workspace, $businessId, $alertKey);
        return response()->json(['data' => ['events' => $events]]);
    }

    public function action(Request $request, string $businessId, string $alertKey, AuditLogger $audit, F1ProfitLeakageBusinessObject $bo)
    {
        [$workspace, $user] = $this->scope($request, $businessId, $bo);
        $data = $request->validate([
            'action' => ['required', 'in:ACKNOWLEDGED,ASSIGNED,DISMISSED,RESOLVED'],
            'assigned_to_user_id' => ['nullable', 'uuid'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        abort_if($data['action'] === 'DISMISSED' && ! filled($data['reason'] ?? null), 422, 'A reason is required when dismissing an alert.');
        if ($data['action'] === 'ASSIGNED') {
            abort_if(empty($data['assigned_to_user_id']), 422, 'Choose a workspace member to assign this alert.');
            abort_unless($bo->isActiveMember($workspace, $data['assigned_to_user_id']), 422, 'The assignee is not an active member of this workspace.');
        }
        $settings = $bo->getSettings($workspace, $businessId);
        $minimum = (int) ($settings->minimum_samples ?? 3);
        $custom = $settings?->custom_thresholds ? json_decode($settings->custom_thresholds, true) : [];
        $observations = $bo->observations($workspace, $businessId, [['occurred_on', '>=', now()->subDays(365)->toDateString()]], [['occurred_on','asc']], 2000);
        $valid = collect([30, 60, 90])->flatMap(fn ($days) => $bo->detect($observations, $days, $minimum, $custom));
        abort_unless($valid->contains(fn ($alert) => $alert['id'] === $alertKey), 404, 'Profit leakage alert not found.');
        $bo->saveAlertAction($workspace, $businessId, $alertKey, $user, $data, $audit);
        return response()->json(['data' => ['alert_key' => $alertKey, 'workflow_status' => $data['action']]]);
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

    private function scope(Request $request, string $businessId, F1ProfitLeakageBusinessObject $bo): array
    {
        $workspace = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $user = (string) $request->user()->id;
        abort_unless($bo->allowsBusinessAccess($workspace, $user, (string) $membership->role_key, $businessId), 404);
        $bo->assertBusiness($workspace, $businessId);
        return [$workspace, $user];
    }
}
