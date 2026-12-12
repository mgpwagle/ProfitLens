<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\F9\PurchasingRecommendationService;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SmartPurchasingController extends Controller
{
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
            return response()->json(['message' => 'SKU already exists in this business.'], 409);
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
            if (($data['source_reference'] ?? null) !== null) return response()->json(['message' => 'Demand source reference already exists.'], 409);
            throw $e;
        }
        $audit->record('f9.demand_observation.created', $workspaceId, $userId, ['business_id' => $businessId, 'planning_item_id' => $itemId, 'observation_id' => $id]);
        return response()->json(['data' => DB::table('f9_demand_observations')->where('id', $id)->first()], 201);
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
            return response()->json(['message' => 'Stock source reference already exists.'], 409);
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
            return response()->json(['message' => 'Inbound source reference already exists.'], 409);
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
            return response()->json(['message' => 'Supplier constraint source reference already exists.'], 409);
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
            return response()->json(['message' => 'Only a READY recommendation can be approved or marked ordered.'], 422);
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

    private function itemExists(string $workspaceId, string $businessId, string $itemId): void
    {
        abort_unless(DB::table('f9_planning_items')->where('workspace_id', $workspaceId)->where('business_id', $businessId)->where('id', $itemId)->where('active', true)->exists(), 404);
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
