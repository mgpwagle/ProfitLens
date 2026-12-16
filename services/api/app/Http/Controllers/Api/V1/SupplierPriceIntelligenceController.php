<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use App\\Services\\AuditLogger;
use App\\Services\\WorkspaceBusinessAccess;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;

class SupplierPriceIntelligenceController extends Controller
{
    public function dashboard(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($access->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);

        $rows = DB::table('supplier_product_prices as p')
            ->join('products as pr', function ($join): void {
                $join->on('pr.id', '=', 'p.product_id')->on('pr.workspace_id', '=', 'p.workspace_id');
            })
            ->join('suppliers as s', function ($join): void {
                $join->on('s.id', '=', 'p.supplier_id')->on('s.workspace_id', '=', 'p.workspace_id');
            })
            ->join('units as u', function ($join): void {
                $join->on('u.id', '=', 'p.unit_id')->on('u.workspace_id', '=', 'p.workspace_id');
            })
            ->leftJoin('product_unit_conversions as c', function ($join): void {
                $join->on('c.workspace_id', '=', 'p.workspace_id')->on('c.business_id', '=', 'p.business_id')
                    ->on('c.product_id', '=', 'p.product_id')->on('c.from_unit_id', '=', 'p.unit_id')
                    ->on('c.to_unit_id', '=', 'pr.base_unit_id')->where('c.status', '=', 'CONFIRMED');
            })
            ->where('p.workspace_id', $workspaceId)->where('p.business_id', $businessId)
            ->where('p.status', 'CONFIRMED')->orderBy('p.observed_at')
            ->get(['p.id', 'p.product_id', 'pr.name as product_name', 'pr.sku', 'p.supplier_id',
                's.display_name as supplier_name', 'p.quoted_price', 'p.discount_per_unit', 'p.quantity',
                'p.pack_size', 'pr.base_unit_id', 'p.currency', 'p.tax_inclusive', 'p.observed_at', 'p.unit_id', 'u.unit_code',
                'c.conversion_factor']);

        $observations = $rows->map(function ($row): array {
            $normalizable = $row->unit_id === $row->base_unit_id || $row->conversion_factor !== null;
            $factor = $row->unit_id === $row->base_unit_id ? 1 : ($row->conversion_factor ?: null);
            $normalized = $normalizable
                ? ((float) $row->quoted_price - (float) $row->discount_per_unit)
                    / ((float) $factor * max(0.0001, (float) ($row->pack_size ?? 1)))
                : null;

            return [
                'id' => $row->id, 'product_id' => $row->product_id, 'product_name' => $row->product_name,
                'sku' => $row->sku, 'supplier_id' => $row->supplier_id, 'supplier_name' => $row->supplier_name,
                'currency' => $row->currency, 'tax_basis' => $row->tax_inclusive ? 'TAX_INCLUSIVE' : 'TAX_EXCLUSIVE',
                'quoted_price' => $row->quoted_price, 'discount_per_unit' => $row->discount_per_unit,
                'pack_size' => $row->pack_size ?? '1.0000', 'unit_code' => $row->unit_code,
                'normalized_unit_price' => $normalizable ? round($normalized, 4) : null,
                'observed_at' => $row->observed_at,
            ];
        });

        $latest = $observations->filter(fn ($r) => $r['normalized_unit_price'] !== null)
            ->groupBy(fn ($r) => $r['product_id'].'|'.$r['supplier_id'].'|'.$r['tax_basis'])
            ->map(fn ($g) => $g->last())->values();

        $trends = $observations->filter(fn ($r) => $r['normalized_unit_price'] !== null)
            ->groupBy(fn ($r) => $r['product_id'].'|'.$r['supplier_id'].'|'.$r['tax_basis'])
            ->map(function ($g): ?array {
                if ($g->count() < 2) return null;
                $prior = $g->values()->get($g->count() - 2);
                $last = $g->last();
                $change = $prior['normalized_unit_price'] > 0
                    ? (($last['normalized_unit_price'] - $prior['normalized_unit_price']) / $prior['normalized_unit_price']) * 100 : null;
                return $change === null ? null : [
                    'product_id' => $last['product_id'], 'product_name' => $last['product_name'],
                    'supplier_id' => $last['supplier_id'], 'supplier_name' => $last['supplier_name'],
                    'tax_basis' => $last['tax_basis'], 'previous_price' => $prior['normalized_unit_price'],
                    'latest_price' => $last['normalized_unit_price'], 'change_percent' => round($change, 2),
                    'previous_observed_at' => $prior['observed_at'], 'latest_observed_at' => $last['observed_at'],
                    'direction' => $change > 0.01 ? 'UP' : ($change < -0.01 ? 'DOWN' : 'UNCHANGED'),
                ];
            })->filter()->values();

        $alerts = $trends->filter(fn ($t) => $t['change_percent'] >= 10)->map(fn ($t) => [
            'review_key' => 'PRICE_INCREASE:'.$t['product_id'].':'.$t['supplier_id'].':'.$t['tax_basis'],
            'type' => 'PRICE_INCREASE', 'severity' => $t['change_percent'] >= 25 ? 'HIGH' : 'MEDIUM',
            ...$t,
        ])->values();

        $reviews = DB::table('supplier_price_reviews')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->get()->keyBy('review_key');
        $alertRows = $alerts->map(function ($alert) use ($reviews): array {
            $review = $reviews->get($alert['review_key']);
            $alert['review'] = $review ? [
                'status' => $review->status, 'action' => $review->action, 'notes' => $review->notes,
                'assigned_to_user_id' => $review->assigned_to_user_id,
            ] : null;
            return $alert;
        });

        return response()->json(['data' => [
            'observations' => $observations->sortByDesc('observed_at')->take(500)->values(),
            'latest_comparisons' => $latest,
            'historical_trends' => $trends,
            'alerts' => $alertRows,
            'summary' => [
                'observation_count' => $observations->count(),
                'normalized_count' => $observations->filter(fn ($r) => $r['normalized_unit_price'] !== null)->count(),
                'tax_basis_separated' => true, 'fx_conversion_applied' => false,
                'increase_alert_threshold_percent' => 10,
            ],
        ]]);
    }

    public function action(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($access->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId), 404);
        $data = $request->validate([
            'review_key' => ['required', 'string', 'max:191'],
            'product_id' => ['required', 'string', 'size:36'],
            'supplier_id' => ['nullable', 'string', 'size:36'],
            'action' => ['required', 'in:ACKNOWLEDGE,ASSIGN,DISMISS,RESOLVE'],
            'assigned_to_user_id' => ['nullable', 'string', 'size:36'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ]);
        abort_unless(DB::table('products')->where('workspace_id', $workspaceId)->where('business_id', $businessId)->where('id', $data['product_id'])->exists(), 404);
        if (!empty($data['supplier_id'])) {
            abort_unless(DB::table('suppliers')->where('workspace_id', $workspaceId)->where('business_id', $businessId)->where('id', $data['supplier_id'])->exists(), 404);
        }
        if (!empty($data['assigned_to_user_id'])) {
            abort_unless(DB::table('workspace_memberships')->where('workspace_id', $workspaceId)
                ->where('user_id', $data['assigned_to_user_id'])->where('status', 'ACTIVE')->exists(), 422, 'Assignee must be an active workspace member.');
        }

        $action = $data['action'];
        $status = match ($action) {
            'DISMISS' => 'DISMISSED', 'RESOLVE' => 'RESOLVED', default => 'OPEN',
        };
        $id = (string) Str::uuid();
        DB::table('supplier_price_reviews')->updateOrInsert(
            ['workspace_id' => $workspaceId, 'business_id' => $businessId, 'review_key' => $data['review_key']],
            ['id' => $id, 'product_id' => $data['product_id'], 'supplier_id' => $data['supplier_id'] ?? null,
                'status' => $status, 'action' => $action, 'notes' => $data['notes'] ?? null,
                'assigned_to_user_id' => $data['assigned_to_user_id'] ?? null,
                'created_by_user_id' => $request->user()->id, 'updated_at' => now(),
                'created_at' => now()]
        );
        $audit->record('SUPPLIER_PRICE_REVIEW_ACTION', $workspaceId, $request->user()->id, [
            'business_id' => $businessId, 'review_key' => $data['review_key'], 'action' => $action,
        ]);

        return response()->json(['data' => ['review_key' => $data['review_key'], 'status' => $status, 'action' => $action]]);
    }
}
