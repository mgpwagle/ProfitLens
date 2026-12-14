<?php

namespace App\Services\F9;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PurchasingRecommendationService
{
    private const SCALE = 1000000;

    public function forItem(string $workspaceId, string $businessId, string $itemId): array
    {
        $item = DB::table('f9_planning_items')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $itemId)->where('active', true)->first();
        abort_unless($item, 404);

        $business = DB::table('businesses')->where('workspace_id', $workspaceId)->where('id', $businessId)->first();
        $timezone = $business->timezone_name ?: config('app.timezone');
        $today = Carbon::now($timezone)->startOfDay();
        $settings = DB::table('f9_planning_settings')->where('workspace_id', $workspaceId)->where('business_id', $businessId)->first();
        $lookbackDays = (int) ($settings->demand_lookback_days ?? 30);
        $staleDemandDays = (int) ($settings->stale_demand_days ?? 7);
        $staleStockDays = (int) ($settings->stale_stock_days ?? 7);
        $reviewDays = (int) ($settings->review_period_days ?? 7);
        $safetyMicros = $this->toMicros((string) ($settings->safety_stock_base ?? '0'));
        $cutoff = $today->copy()->subDays($lookbackDays - 1);
        $observations = DB::table('f9_demand_observations')
            ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->where('planning_item_id', $itemId)->where('observation_status', 'ACTIVE')->whereDate('period_start', '<=', $today)
            ->whereDate('period_end', '>=', $cutoff)->orderBy('period_start')->get();

        $reasons = [];
        $coveredDays = 0;
        $demandMicros = 0;
        $lastDemandAt = null;
        $previousEnd = null;
        foreach ($observations as $observation) {
            $start = Carbon::parse($observation->period_start)->max($cutoff);
            $end = Carbon::parse($observation->period_end)->min($today);
            if ($end->lt($start)) continue;
            if ($previousEnd && $start->lte($previousEnd)) {
                $reasons[] = 'OVERLAPPING_DEMAND_PERIODS';
                break;
            }
            if ($previousEnd && $start->gt($previousEnd->copy()->addDay())) $reasons[] = 'GAPS_IN_DEMAND_COVERAGE';
            $days = $start->diffInDays($end) + 1;
            $fullPeriodDays = Carbon::parse($observation->period_start)->diffInDays(Carbon::parse($observation->period_end)) + 1;
            $quantity = $this->toMicros((string) $observation->quantity_base);
            $demandMicros += intdiv($quantity * $days, max(1, $fullPeriodDays));
            $coveredDays += $days;
            $previousEnd = $end;
            $lastDemandAt = $observation->observed_at;
        }
        if ($coveredDays === 0) $reasons[] = 'NO_ITEM_LEVEL_DEMAND';
        if ($lastDemandAt) {
            $demandObservedAt = Carbon::parse($lastDemandAt, $timezone);
            if ($demandObservedAt->gt($today->copy()->endOfDay())) $reasons[] = 'FUTURE_DEMAND_OBSERVATION';
            elseif ($demandObservedAt->lt($today->copy()->subDays($staleDemandDays))) $reasons[] = 'STALE_DEMAND_OBSERVATION';
        }
        if ($coveredDays < 14) $reasons[] = 'INSUFFICIENT_DEMAND_COVERAGE';

        $stockLocations = DB::table('f9_stock_snapshots')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('planning_item_id', $itemId)
            ->select('location_reference')->distinct()->count('location_reference');
        if ($stockLocations > 1) $reasons[] = 'MULTIPLE_LOCATIONS_REQUIRE_SEPARATE_PLANS';
        $stock = $stockLocations > 1 ? null : DB::table('f9_stock_snapshots')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('planning_item_id', $itemId)
            ->orderByDesc('counted_at')->first();
        if (!$stock) {
            $reasons[] = 'MISSING_STOCK_COUNT';
            $netStock = null;
        } else {
            $countedAt = Carbon::parse($stock->counted_at, $timezone);
            if ($countedAt->gt($today->copy()->endOfDay())) {
                $reasons[] = 'FUTURE_STOCK_COUNT';
            } else {
                // Compare calendar dates, not time-of-day: a count taken today
                // after midnight is current, not a future-dated observation.
                $stockAge = $countedAt->copy()->startOfDay()->diffInDays($today, false);
                if ($stockAge > $staleStockDays) $reasons[] = 'STALE_STOCK_COUNT';
            }
            $netStock = $this->toMicros((string) $stock->on_hand_base)
                - $this->toMicros((string) $stock->reserved_base)
                - $this->toMicros((string) $stock->blocked_base);
            if ($netStock < 0) $reasons[] = 'NEGATIVE_AVAILABLE_STOCK';
        }

        $constraint = DB::table('f9_supplier_constraints')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('planning_item_id', $itemId)
            ->where('confirmed', true)->where(function ($q) use ($today) {
                $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today);
            })->orderByDesc('created_at')->first();
        if (!$constraint || $constraint->lead_time_days === null) $reasons[] = 'CONFIRMED_LEAD_TIME_REQUIRED';

        $dailyDemand = $coveredDays > 0 ? intdiv($demandMicros, $coveredDays) : null;
        $leadTime = $constraint && $constraint->lead_time_days !== null ? (int) $constraint->lead_time_days : null;
        $inboundMicros = 0;
        $inboundRows = DB::table('f9_inbound_supplies')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('planning_item_id', $itemId)
            ->whereIn('supply_status', ['CONFIRMED', 'IN_TRANSIT'])
            ->whereNotNull('expected_at')->whereDate('expected_at', '>=', $today)->whereDate('expected_at', '<=', $today->copy()->addDays(($leadTime ?? 0) + 7))
            ->get();
        foreach ($inboundRows as $row) $inboundMicros += $this->toMicros((string) $row->quantity_base);

        $ready = count($reasons) === 0;
        $target = null;
        $suggested = null;
        $reorderPoint = null;
        if ($ready && $dailyDemand !== null && $netStock !== null && $leadTime !== null) {
            $reorderPoint = $dailyDemand * $leadTime + $safetyMicros;
            $target = $dailyDemand * ($leadTime + $reviewDays) + $safetyMicros;
            $available = $netStock + $inboundMicros;
            $suggested = max(0, $target - $available);
            $multiple = $constraint->order_multiple_base !== null ? $this->toMicros((string) $constraint->order_multiple_base) : null;
            $moq = $constraint->minimum_order_base !== null ? $this->toMicros((string) $constraint->minimum_order_base) : null;
            if ($suggested > 0 && $moq !== null) $suggested = max($suggested, $moq);
            if ($suggested > 0 && $multiple !== null) $suggested = intdiv($suggested + $multiple - 1, $multiple) * $multiple;
        }

        return [
            'item' => ['id' => $item->id, 'name' => $item->name, 'sku' => $item->sku, 'base_unit' => $item->base_unit],
            'status' => $ready ? 'READY' : 'NEEDS_SETUP',
            'reason_codes' => array_values(array_unique($reasons)),
            'formula_version' => 'f9-reorder-v2',
            'inputs' => [
                'lookback_days' => $lookbackDays, 'covered_demand_days' => $coveredDays,
                'observation_count' => $observations->count(), 'last_demand_observed_at' => $lastDemandAt,
                'average_daily_demand' => $dailyDemand === null ? null : $this->fromMicros($dailyDemand),
                'stock_counted_at' => $stock->counted_at ?? null,
                'net_stock_before_inbound' => $netStock === null ? null : $this->fromMicros($netStock),
                'eligible_confirmed_inbound' => $this->fromMicros($inboundMicros),
                'lead_time_days' => $leadTime, 'review_period_days' => $reviewDays, 'safety_stock' => $this->fromMicros($safetyMicros),
                'stale_demand_days' => $staleDemandDays, 'stale_stock_days' => $staleStockDays,
            ],
            'reorder_point' => $reorderPoint === null ? null : $this->fromMicros($reorderPoint),
            'target_stock' => $target === null ? null : $this->fromMicros($target),
            'suggested_quantity' => $suggested === null ? null : $this->fromMicros($suggested),
            'supplier_ready' => $ready && $constraint->minimum_order_base !== null && $constraint->order_multiple_base !== null,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    private function toMicros(string $value): int
    {
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '+-');
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $micros = ((int) $whole * self::SCALE) + (int) str_pad(substr($fraction, 0, 6), 6, '0');
        return $negative ? -$micros : $micros;
    }

    private function fromMicros(int $value): string
    {
        return ($value < 0 ? '-' : '') . intdiv(abs($value), self::SCALE) . '.' . str_pad((string) (abs($value) % self::SCALE), 6, '0', STR_PAD_LEFT);
    }
}
