<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SupplierPriceIntelligenceController extends Controller
{
    public function dashboard(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($access->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);

        $totalObservationCount = DB::table('supplier_product_prices')
            ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->where('status', 'CONFIRMED')->count();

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
            ->where('p.status', 'CONFIRMED')->orderByDesc('p.observed_at')->limit(500)
            ->get(['p.id', 'p.product_id', 'pr.name as product_name', 'pr.sku', 'p.supplier_id',
                's.display_name as supplier_name', 'p.quoted_price', 'p.discount_per_unit', 'p.quantity',
                'p.pack_size', 'pr.base_unit_id', 'p.currency', 'p.tax_inclusive', 'p.observed_at', 'p.unit_id', 'u.unit_code',
                'c.conversion_factor']);

        $rows = $rows->sortBy('observed_at')->values();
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
            ->groupBy(fn ($r) => $r['product_id'].'|'.$r['supplier_id'].'|'.$r['tax_basis'].'|'.$r['currency'])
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

        $outlierAlerts = collect();
        foreach ($latest->groupBy(fn ($r) => $r['product_id'].'|'.$r['tax_basis'].'|'.$r['currency']) as $group) {
            if ($group->count() < 5) continue;
            $values = $group->pluck('normalized_unit_price')->map(fn ($v) => (float) $v)->sort()->values()->all();
            $median = $this->median($values);
            $deviations = array_map(fn ($v) => abs($v - $median), $values);
            sort($deviations);
            $mad = $this->median($deviations);
            if ($mad > 0) {
                $low = $median - 3 * 1.4826 * $mad;
                $high = $median + 3 * 1.4826 * $mad;
            } else {
                $q1 = $this->percentile($values, 0.25);
                $q3 = $this->percentile($values, 0.75);
                $iqr = $q3 - $q1;
                $tolerance = $iqr > 0 ? 1.5 * $iqr : max(0.01, abs($median) * 0.10);
                $low = $q1 - $tolerance;
                $high = $q3 + $tolerance;
            }
            foreach ($group as $peer) {
                $price = (float) $peer['normalized_unit_price'];
                if ($price < $low || $price > $high) {
                    $outlierAlerts->push([
                        'review_key' => 'PRICE_OUTLIER:'.$peer['product_id'].':'.$peer['supplier_id'].':'.$peer['tax_basis'],
                        'type' => 'SUPPLIER_PRICE_OUTLIER', 'severity' => 'HIGH',
                        'product_id' => $peer['product_id'], 'product_name' => $peer['product_name'],
                        'supplier_id' => $peer['supplier_id'], 'supplier_name' => $peer['supplier_name'],
                        'tax_basis' => $peer['tax_basis'], 'change_percent' => 0,
                    ]);
                }
            }
        }
        $alerts = $alerts->concat($outlierAlerts)->values();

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
                'observation_count' => $totalObservationCount,
                'sampled_observation_count' => $observations->count(),
                'normalized_count' => $observations->filter(fn ($r) => $r['normalized_unit_price'] !== null)->count(),
                'tax_basis_separated' => true, 'fx_conversion_applied' => false,
                'increase_alert_threshold_percent' => 10,
            ],
        ]]);
    }

    private function median(array $values): float
    {
        $count = count($values);
        $middle = (int) floor($count / 2);
        return $count % 2 === 0 ? ($values[$middle - 1] + $values[$middle]) / 2 : $values[$middle];
    }

    private function percentile(array $values, float $percentile): float
    {
        $position = (count($values) - 1) * $percentile;
        $lower = (int) floor($position);
        $upper = (int) ceil($position);
        if ($lower === $upper) return (float) $values[$lower];
        $weight = $position - $lower;
        return (float) $values[$lower] * (1 - $weight) + (float) $values[$upper] * $weight;
    }

    public function action(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $userId = (string) $request->user()->id;
        abort_unless($access->allows($workspaceId, $userId, (string) $membership->role_key, $businessId), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);

        $data = $request->validate([
            'review_key' => ['required', 'string', 'max:191'],
            'product_id' => ['required', 'uuid'],
            'supplier_id' => ['required', 'uuid'],
            'action' => ['required', 'in:ACKNOWLEDGE,ASSIGN,DISMISS,RESOLVE'],
            'assigned_to_user_id' => ['nullable', 'required_if:action,ASSIGN', 'uuid'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ]);

        abort_unless(DB::table('products')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $data['product_id'])->exists(), 404);
        abort_unless(DB::table('suppliers')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $data['supplier_id'])->exists(), 404);

        $validReviewKeys = [];
        foreach (['PRICE_INCREASE', 'PRICE_OUTLIER'] as $type) {
            foreach (['TAX_INCLUSIVE', 'TAX_EXCLUSIVE'] as $taxBasis) {
                $validReviewKeys[] = $type.':'.$data['product_id'].':'.$data['supplier_id'].':'.$taxBasis;
            }
        }
        abort_unless(in_array($data['review_key'], $validReviewKeys, true), 404);

        if (! empty($data['assigned_to_user_id'])) {
            abort_unless(DB::table('workspace_memberships')->where('workspace_id', $workspaceId)
                ->where('user_id', $data['assigned_to_user_id'])->where('status', 'ACTIVE')
                ->whereNull('revoked_at')->exists(), 422, 'Assignee must be an active workspace member.');
        }

        $action = $data['action'];
        $status = match ($action) {
            'ACKNOWLEDGE' => 'ACKNOWLEDGED',
            'ASSIGN' => 'ASSIGNED',
            'DISMISS' => 'DISMISSED',
            'RESOLVE' => 'RESOLVED',
        };

        DB::transaction(function () use ($workspaceId, $businessId, $data, $status, $action, $userId, $audit): void {
            $existing = DB::table('supplier_price_reviews')
                ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                ->where('review_key', $data['review_key'])->lockForUpdate()->first();

            $values = [
                'product_id' => $data['product_id'],
                'supplier_id' => $data['supplier_id'],
                'status' => $status,
                'action' => $action,
                'notes' => $data['notes'] ?? null,
                'assigned_to_user_id' => $data['assigned_to_user_id'] ?? null,
                'created_by_user_id' => $userId,
                'updated_at' => now(),
            ];

            if ($existing) {
                DB::table('supplier_price_reviews')->where('id', $existing->id)->update($values);
            } else {
                DB::table('supplier_price_reviews')->insert($values + [
                    'id' => (string) Str::uuid(),
                    'workspace_id' => $workspaceId,
                    'business_id' => $businessId,
                    'review_key' => $data['review_key'],
                    'created_at' => now(),
                ]);
            }

            $audit->record('SUPPLIER_PRICE_REVIEW_ACTION', $workspaceId, $userId, [
                'business_id' => $businessId,
                'review_key' => $data['review_key'],
                'action' => $action,
            ]);
        });

        return response()->json(['data' => [
            'review_key' => $data['review_key'],
            'status' => $status,
            'action' => $action,
        ]]);
    }
}
