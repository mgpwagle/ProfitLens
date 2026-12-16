<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use App\Services\AuditLogger;
use App\Services\F9\PurchasingRecommendationService;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SmartPurchasingController extends Controller
{
    public function settings(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId] = $this->scope($request, $businessId, $access);
        $settings = DB::table('f9_planning_settings')->where('workspace_id', $workspaceId)->where('business_id', $businessId)->first();
        if ($settings !== null) $settings->safety_stock_base = $this->formatQuantity((string) $settings->safety_stock_base);
        return response()->json(['data' => $settings ?? [
            'review_period_days' => 7, 'safety_stock_base' => '0.000000',
            'demand_lookback_days' => 30, 'stale_demand_days' => 7, 'stale_stock_days' => 7,
            'is_default' => true,
        ]]);
    }

    public function updateSettings(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $data = $request->validate([
            'review_period_days' => ['required', 'integer', 'min:1', 'max:90'],
            'safety_stock_base' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'demand_lookback_days' => ['required', 'integer', 'min:14', 'max:180'],
            'stale_demand_days' => ['required', 'integer', 'min:1', 'max:90'],
            'stale_stock_days' => ['required', 'integer', 'min:1', 'max:90'],
        ]);
        $existing = DB::table('f9_planning_settings')->where('workspace_id', $workspaceId)->where('business_id', $businessId)->first();
        $values = $data + ['updated_by_user_id' => $userId, 'updated_at' => now()];
        if ($existing) DB::table('f9_planning_settings')->where('id', $existing->id)->update($values);
        else DB::table('f9_planning_settings')->insert($values + [
            'id' => (string) Str::uuid(), 'workspace_id' => $workspaceId, 'business_id' => $businessId, 'created_at' => now(),
        ]);
        $audit->record('f9.planning_settings.updated', $workspaceId, $userId, ['business_id' => $businessId]);
        return $this->settings($request, $businessId, $access);
    }

    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId] = $this->scope($request, $businessId, $access);
        $items = DB::table('f9_planning_items')
            ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->where('active', true)->orderBy('name')->limit(500)->get();

        return response()->json(['data' => ['items' => $items, 'count' => $items->count()]]);
    }

    public function storeItem(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:180'],
            'sku' => ['nullable', 'string', 'max:100'],
            'base_unit' => ['required', 'string', 'max:32'],
            'conversion_to_base' => ['sometimes', 'numeric', 'gt:0', 'max:1000000000'],
            'external_product_reference' => ['nullable', 'string', 'max:160'],
        ]);
        if (isset($data['sku']) && DB::table('f9_planning_items')->where('workspace_id', $workspaceId)->where('business_id', $businessId)->where('sku', $data['sku'])->exists()) {
            return $this->conflict('SKU already exists in this business.');
        }
        $id = (string) Str::uuid();
        DB::table('f9_planning_items')->insert([
            'id' => $id, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
            'name' => $data['name'], 'sku' => $data['sku'] ?? null, 'base_unit' => $data['base_unit'],
            'conversion_to_base' => $data['conversion_to_base'] ?? '1',
            'external_product_reference' => $data['external_product_reference'] ?? null,
            'active' => true, 'created_by_user_id' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('f9.planning_item.created', $workspaceId, $userId, ['business_id' => $businessId, 'planning_item_id' => $id]);
        return response()->json(['data' => DB::table('f9_planning_items')->where('id', $id)->first()], 201);
    }

    public function storeDemand(Request $request, string $businessId, string $itemId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $this->itemExists($workspaceId, $businessId, $itemId);
        $data = $request->validate([
            'quantity_base' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'observation_status' => ['sometimes', 'in:ACTIVE,CANCELLED,REVERSED'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'source_type' => ['sometimes', 'in:MANUAL,CSV,EXTERNAL'],
            'source_reference' => ['nullable', 'string', 'max:160'],
            'observed_at' => ['sometimes', 'date'],
        ]);
        $id = (string) Str::uuid();
        try {
            DB::table('f9_demand_observations')->insert([
                'id' => $id, 'workspace_id' => $workspaceId, 'business_id' => $businessId, 'planning_item_id' => $itemId,
                'quantity_base' => $data['quantity_base'], 'observation_status' => $data['observation_status'] ?? 'ACTIVE',
                'period_start' => $data['period_start'], 'period_end' => $data['period_end'],
                'source_type' => $data['source_type'] ?? 'MANUAL', 'source_reference' => $data['source_reference'] ?? null,
                'observed_at' => $data['observed_at'] ?? now(), 'created_by_user_id' => $userId, 'created_at' => now(),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            if (($data['source_reference'] ?? null) !== null) return $this->conflict('Demand source reference already exists.');
            throw $e;
        }
        $audit->record('f9.demand_observation.created', $workspaceId, $userId, ['business_id' => $businessId, 'planning_item_id' => $itemId, 'observation_id' => $id]);
        $observation = DB::table('f9_demand_observations')->where('id', $id)->first();
        $observation->quantity_base = $this->formatQuantity((string) $observation->quantity_base);
        return response()->json(['data' => $observation], 201);
    }

    public function storeStock(Request $request, string $businessId, string $itemId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $this->itemExists($workspaceId, $businessId, $itemId);
        $data = $request->validate([
            'location_reference' => ['sometimes', 'string', 'max:120'],
            'on_hand_base' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'reserved_base' => ['sometimes', 'numeric', 'min:0', 'max:1000000000'],
            'blocked_base' => ['sometimes', 'numeric', 'min:0', 'max:1000000000'],
            'counted_at' => ['required', 'date'],
            'source_type' => ['sometimes', 'in:MANUAL,CSV,EXTERNAL'],
            'source_reference' => ['nullable', 'string', 'max:160'],
        ]);
        if (!empty($data['source_reference']) && DB::table('f9_stock_snapshots')->where('workspace_id', $workspaceId)->where('business_id', $businessId)->where('source_type', $data['source_type'] ?? 'MANUAL')->where('source_reference', $data['source_reference'])->exists()) {
            return $this->conflict('Stock source reference already exists.');
        }
        $id = (string) Str::uuid();
        DB::table('f9_stock_snapshots')->insert([
            'id' => $id, 'workspace_id' => $workspaceId, 'business_id' => $businessId, 'planning_item_id' => $itemId,
            'location_reference' => $data['location_reference'] ?? 'DEFAULT', 'on_hand_base' => $data['on_hand_base'],
            'reserved_base' => $data['reserved_base'] ?? 0, 'blocked_base' => $data['blocked_base'] ?? 0,
            'counted_at' => $data['counted_at'], 'source_type' => $data['source_type'] ?? 'MANUAL',
            'source_reference' => $data['source_reference'] ?? null, 'created_by_user_id' => $userId, 'created_at' => now(),
        ]);
        $audit->record('f9.stock_snapshot.created', $workspaceId, $userId, ['business_id' => $businessId, 'planning_item_id' => $itemId, 'snapshot_id' => $id]);
        return response()->json(['data' => DB::table('f9_stock_snapshots')->where('id', $id)->first()], 201);
    }

    public function storeInbound(Request $request, string $businessId, string $itemId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $this->itemExists($workspaceId, $businessId, $itemId);
        $data = $request->validate([
            'supplier_name' => ['nullable', 'string', 'max:180'],
            'supplier_reference' => ['nullable', 'string', 'max:160'],
            'quantity_base' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'supply_status' => ['required', 'in:ORDERED,CONFIRMED,IN_TRANSIT,RECEIVED,CANCELLED'],
            'expected_at' => ['nullable', 'date_format:Y-m-d'],
            'source_type' => ['sometimes', 'in:MANUAL,CSV,EXTERNAL'],
            'source_reference' => ['nullable', 'string', 'max:160'],
        ]);
        if (!empty($data['source_reference']) && DB::table('f9_inbound_supplies')->where('workspace_id', $workspaceId)->where('business_id', $businessId)->where('source_type', $data['source_type'] ?? 'MANUAL')->where('source_reference', $data['source_reference'])->exists()) {
            return $this->conflict('Inbound source reference already exists.');
        }
        $id = (string) Str::uuid();
        DB::table('f9_inbound_supplies')->insert([
            'id' => $id, 'workspace_id' => $workspaceId, 'business_id' => $businessId, 'planning_item_id' => $itemId,
            'supplier_name' => $data['supplier_name'] ?? null, 'supplier_reference' => $data['supplier_reference'] ?? null,
            'quantity_base' => $data['quantity_base'], 'supply_status' => $data['supply_status'],
            'expected_at' => $data['expected_at'] ?? null, 'source_type' => $data['source_type'] ?? 'MANUAL',
            'source_reference' => $data['source_reference'] ?? null, 'created_by_user_id' => $userId, 'created_at' => now(),
        ]);
        $audit->record('f9.inbound_supply.created', $workspaceId, $userId, ['business_id' => $businessId, 'planning_item_id' => $itemId, 'inbound_id' => $id]);
        return response()->json(['data' => DB::table('f9_inbound_supplies')->where('id', $id)->first()], 201);
    }

    public function storeSupplierConstraint(Request $request, string $businessId, string $itemId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $this->itemExists($workspaceId, $businessId, $itemId);
        $data = $request->validate([
            'supplier_name' => ['required', 'string', 'max:180'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'minimum_order_base' => ['nullable', 'numeric', 'gt:0', 'max:1000000000'],
            'order_multiple_base' => ['nullable', 'numeric', 'gt:0', 'max:1000000000'],
            'confirmed' => ['sometimes', 'boolean'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'source_type' => ['sometimes', 'in:MANUAL,CSV,EXTERNAL'],
            'source_reference' => ['nullable', 'string', 'max:160'],
        ]);
        if (!empty($data['source_reference']) && DB::table('f9_supplier_constraints')->where('workspace_id', $workspaceId)->where('business_id', $businessId)->where('source_type', $data['source_type'] ?? 'MANUAL')->where('source_reference', $data['source_reference'])->exists()) {
            return $this->conflict('Supplier constraint source reference already exists.');
        }
        $id = (string) Str::uuid();
        DB::table('f9_supplier_constraints')->insert([
            'id' => $id, 'workspace_id' => $workspaceId, 'business_id' => $businessId, 'planning_item_id' => $itemId,
            'supplier_name' => $data['supplier_name'], 'lead_time_days' => $data['lead_time_days'] ?? null,
            'minimum_order_base' => $data['minimum_order_base'] ?? null, 'order_multiple_base' => $data['order_multiple_base'] ?? null,
            'confirmed' => $data['confirmed'] ?? false, 'valid_until' => $data['valid_until'] ?? null,
            'source_type' => $data['source_type'] ?? 'MANUAL', 'source_reference' => $data['source_reference'] ?? null,
            'created_by_user_id' => $userId, 'created_at' => now(),
        ]);
        $audit->record('f9.supplier_constraint.created', $workspaceId, $userId, ['business_id' => $businessId, 'planning_item_id' => $itemId, 'constraint_id' => $id]);
        return response()->json(['data' => DB::table('f9_supplier_constraints')->where('id', $id)->first()], 201);
    }

    public function importCsv(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);
        $handle = fopen($request->file('file')->getRealPath(), 'rb');
        if ($handle === false) return $this->validationError('Unable to read CSV file.');
        try {
            $headers = fgetcsv($handle);
            if (!$headers) return $this->validationError('CSV is empty.');
            $headers = array_map(static function ($header) {
                return strtolower(trim(preg_replace('/^\\xEF\\xBB\\xBF/', '', (string) $header)));
            }, $headers);
            $required = ['sku', 'name', 'base_unit', 'quantity_base', 'period_start', 'period_end'];
            if (array_diff($required, $headers)) {
                return $this->validationError('CSV must include: '.implode(', ', $required));
            }
            $rows = [];
            $line = 1;
            while (($values = fgetcsv($handle)) !== false) {
                $line++;
                if (count($rows) >= 1000) return $this->validationError('CSV limit is 1000 data rows.');
                if (count($values) !== count($headers)) {
                    $rows[] = ['row' => $line, 'errors' => ['Column count does not match header.']];
                    continue;
                }
                $row = array_combine($headers, $values);
                $validator = Validator::make($row, [
                    'sku' => ['required', 'string', 'max:100'],
                    'name' => ['required', 'string', 'max:180'],
                    'base_unit' => ['required', 'string', 'max:32'],
                    'quantity_base' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
                    'period_start' => ['required', 'date_format:Y-m-d'],
                    'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
                    'source_reference' => ['nullable', 'string', 'max:160'],
                ]);
                if ($validator->fails()) {
                    $rows[] = ['row' => $line, 'errors' => $validator->errors()->all()];
                    continue;
                }
                $rows[] = ['row' => $line, 'data' => $validator->validated(), 'errors' => []];
            }
        } finally {
            fclose($handle);
        }

        $dryRun = $request->boolean('dry_run', true);
        $imported = 0;
        $errors = [];
        foreach ($rows as $entry) {
            if ($entry['errors']) { $errors[] = ['row' => $entry['row'], 'errors' => $entry['errors']]; continue; }
            if ($dryRun) continue;
            $data = $entry['data'];
            $sourceReference = $data['source_reference'] ?? hash('sha256', implode('|', [
                $data['sku'], $data['quantity_base'], $data['period_start'], $data['period_end'], (string) $entry['row'],
            ]));
            try {
                DB::transaction(function () use ($workspaceId, $businessId, $userId, $data, $sourceReference): void {
                    $item = DB::table('f9_planning_items')->where('workspace_id', $workspaceId)
                        ->where('business_id', $businessId)->where('sku', $data['sku'])->first();
                    if (!$item) {
                        $itemId = (string) Str::uuid();
                        DB::table('f9_planning_items')->insert([
                            'id' => $itemId, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                            'name' => $data['name'], 'sku' => $data['sku'], 'base_unit' => $data['base_unit'],
                            'conversion_to_base' => '1.000000', 'active' => true,
                            'created_by_user_id' => $userId, 'created_at' => now(), 'updated_at' => now(),
                        ]);
                    } else {
                        abort_unless($item->base_unit === $data['base_unit'], 422, 'CSV unit does not match the existing planning item.');
                        $itemId = $item->id;
                    }
                    $exists = DB::table('f9_demand_observations')->where('workspace_id', $workspaceId)
                        ->where('business_id', $businessId)->where('source_type', 'CSV')
                        ->where('source_reference', $sourceReference)->exists();
                    abort_unless(!$exists, 409, 'CSV source reference has already been imported.');
                    DB::table('f9_demand_observations')->insert([
                        'id' => (string) Str::uuid(), 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                        'planning_item_id' => $itemId, 'quantity_base' => $data['quantity_base'],
                        'observation_status' => 'ACTIVE', 'period_start' => $data['period_start'],
                        'period_end' => $data['period_end'], 'source_type' => 'CSV',
                        'source_reference' => $sourceReference, 'observed_at' => now(),
                        'created_by_user_id' => $userId, 'created_at' => now(),
                    ]);
                });
                $imported++;
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $errors[] = ['row' => $entry['row'], 'errors' => [$e->getMessage()]];
            } catch (\Illuminate\Database\QueryException $e) {
                $errors[] = ['row' => $entry['row'], 'errors' => [(string) $e->getCode() === '23000' ? 'Duplicate or conflicting source reference.' : 'The row could not be saved.']];
            } catch (\Throwable $e) {
                report($e);
                $errors[] = ['row' => $entry['row'], 'errors' => ['Unexpected import error. The row was not saved.']];
            }
        }
        if (!$dryRun && $imported > 0) {
            $audit->record('f9.csv_import.completed', $workspaceId, $userId, [
                'business_id' => $businessId, 'imported_rows' => $imported, 'error_rows' => count($errors),
            ]);
        }
        return response()->json(['data' => [
            'mode' => $dryRun ? 'PREVIEW' : 'IMPORTED',
            'rows_seen' => count($rows), 'valid_rows' => count(array_filter($rows, static fn ($row) => !$row['errors'])),
            'imported_rows' => $imported, 'errors' => $errors,
        ]]);
    }

    public function recommendation(Request $request, string $businessId, string $itemId, WorkspaceBusinessAccess $access, PurchasingRecommendationService $recommendations)
    {
        [$workspaceId] = $this->scope($request, $businessId, $access);
        return response()->json(['data' => $recommendations->forItem($workspaceId, $businessId, $itemId)]);
    }

    public function generateRecommendation(Request $request, string $businessId, string $itemId, WorkspaceBusinessAccess $access, PurchasingRecommendationService $recommendations)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $result = $recommendations->forItem($workspaceId, $businessId, $itemId);
        $id = (string) Str::uuid();
        DB::table('f9_recommendation_snapshots')->insert([
            'id' => $id, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
            'planning_item_id' => $itemId, 'formula_version' => $result['formula_version'],
            'readiness_status' => $result['status'], 'suggested_quantity' => $result['suggested_quantity'],
            'snapshot_payload' => json_encode($result, JSON_THROW_ON_ERROR),
            'generated_by_user_id' => $userId, 'generated_at' => now(),
        ]);
        return response()->json(['data' => ['snapshot_id' => $id, 'recommendation' => $result]], 201);
    }

    public function recommendationHistory(Request $request, string $businessId, string $itemId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId] = $this->scope($request, $businessId, $access);
        $this->itemExists($workspaceId, $businessId, $itemId);
        $rows = DB::table('f9_recommendation_snapshots')
            ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->where('planning_item_id', $itemId)->orderByDesc('generated_at')->limit(100)->get();
        return response()->json(['data' => ['snapshots' => $rows, 'count' => $rows->count()]]);
    }

    public function recordDecision(Request $request, string $businessId, string $itemId, string $snapshotId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $this->itemExists($workspaceId, $businessId, $itemId);
        $data = $request->validate([
            'decision_type' => ['required', 'in:APPROVE_FOR_MANUAL_ORDERING,EDIT_QUANTITY,DEFER,DISMISS,MARK_ORDERED'],
            'decision_quantity' => ['required_if:decision_type,EDIT_QUANTITY,APPROVE_FOR_MANUAL_ORDERING,MARK_ORDERED', 'nullable', 'numeric', 'gt:0', 'max:1000000000'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $snapshot = DB::table('f9_recommendation_snapshots')
            ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->where('planning_item_id', $itemId)->where('id', $snapshotId)->first();
        abort_unless($snapshot, 404);
        if (in_array($data['decision_type'], ['APPROVE_FOR_MANUAL_ORDERING', 'MARK_ORDERED'], true)
            && $snapshot->readiness_status !== 'READY') {
            return $this->validationError('Only a READY recommendation can be approved or marked ordered.');
        }
        $decisionId = (string) Str::uuid();
        DB::transaction(function () use ($decisionId, $workspaceId, $businessId, $itemId, $snapshotId, $data, $userId): void {
            DB::table('f9_owner_decisions')->insert([
                'id' => $decisionId, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                'planning_item_id' => $itemId, 'recommendation_snapshot_id' => $snapshotId,
                'decision_type' => $data['decision_type'], 'decision_quantity' => $data['decision_quantity'] ?? null,
                'reason' => $data['reason'] ?? null, 'actor_user_id' => $userId, 'created_at' => now(),
            ]);
        });
        $audit->record('f9.owner_decision.recorded', $workspaceId, $userId, [
            'business_id' => $businessId, 'planning_item_id' => $itemId,
            'snapshot_id' => $snapshotId, 'decision_id' => $decisionId, 'decision_type' => $data['decision_type'],
        ]);
        return response()->json(['data' => DB::table('f9_owner_decisions')->where('id', $decisionId)->first()], 201);
    }

    private function conflict(string $message)
    {
        return response()->json(['error' => ['code' => 'CONFLICT', 'message' => $message]], 409);
    }

    private function validationError(string $message)
    {
        return response()->json(['error' => ['code' => 'VALIDATION_FAILED', 'message' => $message]], 422);
    }

    private function itemExists(string $workspaceId, string $businessId, string $itemId): void
    {
        abort_unless(DB::table('f9_planning_items')->where('workspace_id', $workspaceId)->where('business_id', $businessId)->where('id', $itemId)->where('active', true)->exists(), 404);
    }


    private function formatQuantity(string $value): string
    {
        return BigDecimal::of($value)->toScale(6, RoundingMode::HALF_UP)->__toString();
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
