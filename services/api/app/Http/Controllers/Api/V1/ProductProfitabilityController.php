<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\WorkspaceBusinessAccess;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductProfitabilityController extends Controller
{
    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($access->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);

        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'coverage_threshold' => ['nullable', 'numeric', 'min:0.01', 'max:1'],
        ]);
        $to = $data['to'] ?? now()->toDateString();
        $from = $data['from'] ?? now()->subDays(29)->toDateString();
        abort_if($to < $from, 422, 'The reporting end date must be on or after the start date.');
        abort_if(now()->parse($from)->diffInDays(now()->parse($to)) > 365, 422, 'The reporting period cannot exceed 366 days.');
        $threshold = BigDecimal::of((string) ($data['coverage_threshold'] ?? '0.95'));

        $lines = DB::table('sales_fulfilment_lines as fl')
            ->join('sales_fulfilments as f', function ($join): void {
                $join->on('f.id', '=', 'fl.fulfilment_id')->on('f.workspace_id', '=', 'fl.workspace_id');
            })
            ->join('business_transactions as t', function ($join): void {
                $join->on('t.id', '=', 'f.sales_transaction_id')->on('t.workspace_id', '=', 'f.workspace_id');
            })
            ->join('business_transaction_lines as tl', function ($join): void {
                $join->on('tl.id', '=', 'fl.source_transaction_line_id')->on('tl.workspace_id', '=', 'fl.workspace_id');
            })
            ->join('products as p', function ($join): void {
                $join->on('p.id', '=', 'fl.product_id')->on('p.workspace_id', '=', 'fl.workspace_id');
            })
            ->leftJoin('product_categories as pc', function ($join): void {
                $join->on('pc.id', '=', 'p.category_id')->on('pc.workspace_id', '=', 'p.workspace_id')
                    ->on('pc.business_id', '=', 'p.business_id');
            })
            ->where('fl.workspace_id', $workspaceId)->where('f.business_id', $businessId)
            ->where('f.status', 'POSTED')->whereBetween('f.fulfilled_date', [$from, $to])
            ->orderBy('f.fulfilled_date')->get([
                'fl.id as fulfilment_line_id', 'fl.product_id', 'fl.quantity_fulfilled', 'fl.quantity_base',
                'fl.cogs_total', 'fl.cost_status', 't.currency', 't.subtotal', 't.discount_total',
                'tl.quantity as ordered_quantity', 'tl.line_total', 'p.name as product_name', 'p.sku',
                'f.fulfilled_date', 'f.id as fulfilment_id', 'f.sales_transaction_id',
                'fl.source_transaction_line_id', 'p.category_id', 'pc.name as category_name',
            ]);

        if ($lines->pluck('currency')->unique()->count() > 1) {
            abort(422, 'A business profitability report cannot combine different currencies.');
        }

        $fulfilmentLineIds = $lines->pluck('fulfilment_line_id')->map(fn ($id) => (string) $id)->all();
        $returns = DB::table('sales_return_lines as rl')
            ->join('sales_returns as r', function ($join): void {
                $join->on('r.id', '=', 'rl.sales_return_id')->on('r.workspace_id', '=', 'rl.workspace_id');
            })
            ->where('rl.workspace_id', $workspaceId)->where('r.business_id', $businessId)
            ->where('r.status', 'POSTED')->whereIn('rl.source_fulfilment_line_id', $fulfilmentLineIds)
            ->get(['rl.source_fulfilment_line_id', 'rl.credit_subtotal', 'rl.quantity_base', 'rl.cogs_reversed', 'rl.cost_status']);

        $returnsByLine = [];
        foreach ($returns as $return) {
            $key = (string) $return->source_fulfilment_line_id;
            $returnsByLine[$key] ??= ['sales' => BigDecimal::zero(), 'cogs' => BigDecimal::zero(), 'qty' => BigDecimal::zero(), 'cost_qty' => BigDecimal::zero()];
            $returnsByLine[$key]['sales'] = $returnsByLine[$key]['sales']->plus(BigDecimal::of((string) $return->credit_subtotal));
            $returnsByLine[$key]['qty'] = $returnsByLine[$key]['qty']->plus(BigDecimal::of((string) $return->quantity_base));
            if ($return->cost_status === 'VERIFIED' && $return->cogs_reversed !== null) {
                $returnsByLine[$key]['cogs'] = $returnsByLine[$key]['cogs']->plus(BigDecimal::of((string) $return->cogs_reversed));
                $returnsByLine[$key]['cost_qty'] = $returnsByLine[$key]['cost_qty']->plus(BigDecimal::of((string) $return->quantity_base));
            }
        }

        $totals = [];
        $trendTotals = [];
        foreach ($lines as $line) {
            $key = (string) $line->product_id;
            $totals[$key] ??= [
                'product_id' => $key, 'product_name' => $line->product_name, 'sku' => $line->sku,
                'currency' => $line->currency, 'category_id' => $line->category_id, 'category_name' => $line->category_name ?? 'Uncategorized',
                'sources' => [], 'gross_sales' => BigDecimal::zero(), 'discounts' => BigDecimal::zero(),
                'returned_sales' => BigDecimal::zero(), 'net_sales' => BigDecimal::zero(),
                'cogs' => BigDecimal::zero(), 'returned_cogs' => BigDecimal::zero(),
                'eligible_qty' => BigDecimal::zero(), 'costed_qty' => BigDecimal::zero(),
                'fulfilment_count' => 0,
            ];
            if ($totals[$key]['currency'] !== $line->currency) {
                abort(422, 'A business profitability report cannot combine different currencies.');
            }
            $orderedQty = BigDecimal::of((string) $line->ordered_quantity);
            if ($orderedQty->isLessThanOrEqualTo(BigDecimal::zero())) {
                continue;
            }
            $lineValue = BigDecimal::of((string) $line->line_total);
            $subtotal = BigDecimal::of((string) $line->subtotal);
            $discountTotal = BigDecimal::of((string) $line->discount_total);
            $discountShare = $subtotal->isGreaterThan(BigDecimal::zero())
                ? $discountTotal->multipliedBy($lineValue)->dividedBy($subtotal, 2, RoundingMode::HALF_UP)
                : BigDecimal::zero();
            $netLineValue = $lineValue->minus($discountShare);
            $fulfilledRatio = BigDecimal::of((string) $line->quantity_fulfilled)
                ->dividedBy($orderedQty, 8, RoundingMode::HALF_UP);
            $salesValue = $netLineValue->multipliedBy($fulfilledRatio)->toScale(2, RoundingMode::HALF_UP);
            $totals[$key]['gross_sales'] = $totals[$key]['gross_sales']->plus($lineValue->multipliedBy($fulfilledRatio)->toScale(2, RoundingMode::HALF_UP));
            $totals[$key]['discounts'] = $totals[$key]['discounts']->plus($discountShare->multipliedBy($fulfilledRatio)->toScale(2, RoundingMode::HALF_UP));
            $totals[$key]['net_sales'] = $totals[$key]['net_sales']->plus($salesValue);
            $totals[$key]['eligible_qty'] = $totals[$key]['eligible_qty']->plus(BigDecimal::of((string) $line->quantity_base));
            $totals[$key]['fulfilment_count']++;
            $totals[$key]['sources'][] = [
                'fulfilment_id' => (string) $line->fulfilment_id,
                'transaction_id' => (string) $line->sales_transaction_id,
                'transaction_line_id' => (string) $line->source_transaction_line_id,
                'fulfilled_date' => (string) $line->fulfilled_date,
            ];
            if ($line->cost_status === 'VERIFIED' && $line->cogs_total !== null) {
                $totals[$key]['cogs'] = $totals[$key]['cogs']->plus(BigDecimal::of((string) $line->cogs_total));
                $totals[$key]['costed_qty'] = $totals[$key]['costed_qty']->plus(BigDecimal::of((string) $line->quantity_base));
            }
            $return = $returnsByLine[(string) $line->fulfilment_line_id] ?? null;
            $lineNetSales = $salesValue;
            $lineNetCogs = BigDecimal::zero();
            $lineCostComplete = $line->cost_status === 'VERIFIED' && $line->cogs_total !== null;
            if ($lineCostComplete) {
                $lineNetCogs = BigDecimal::of((string) $line->cogs_total);
            }
            if ($return !== null) {
                $totals[$key]['returned_sales'] = $totals[$key]['returned_sales']->plus($return['sales']);
                $totals[$key]['net_sales'] = $totals[$key]['net_sales']->minus($return['sales']);
                $lineNetSales = $lineNetSales->minus($return['sales']);
                if ($return['qty']->isEqualTo($return['cost_qty'])) {
                    $totals[$key]['returned_cogs'] = $totals[$key]['returned_cogs']->plus($return['cogs']);
                    $lineNetCogs = $lineNetCogs->minus($return['cogs']);
                } else {
                    $lineCostComplete = false;
                    $totals[$key]['costed_qty'] = $totals[$key]['costed_qty']->minus($return['qty']->minus($return['cost_qty']));
                }
            }
            $month = substr((string) $line->fulfilled_date, 0, 7);
            $trendTotals[$month] ??= [
                'net_sales' => BigDecimal::zero(), 'cogs' => BigDecimal::zero(),
                'eligible_qty' => BigDecimal::zero(), 'costed_qty' => BigDecimal::zero(),
                'cost_complete' => true,
            ];
            $trendTotals[$month]['net_sales'] = $trendTotals[$month]['net_sales']->plus($lineNetSales);
            $trendTotals[$month]['eligible_qty'] = $trendTotals[$month]['eligible_qty']->plus(BigDecimal::of((string) $line->quantity_base));
            if ($lineCostComplete) {
                $trendTotals[$month]['cogs'] = $trendTotals[$month]['cogs']->plus($lineNetCogs);
                if ($return !== null && ! $return['qty']->isEqualTo($return['cost_qty'])) {
                    $missingReturnCostQty = $return['qty']->minus($return['cost_qty']);
                    $trendTotals[$month]['costed_qty'] = $trendTotals[$month]['costed_qty']->plus(
                        BigDecimal::of((string) $line->quantity_base)->minus($missingReturnCostQty)
                    );
                    $trendTotals[$month]['cost_complete'] = false;
                } else {
                    $trendTotals[$month]['costed_qty'] = $trendTotals[$month]['costed_qty']->plus(BigDecimal::of((string) $line->quantity_base));
                }
            } else {
                $trendTotals[$month]['cost_complete'] = false;
            }
        }

        $rows = [];
        $businessNetSales = BigDecimal::zero();
        $businessGrossProfit = BigDecimal::zero();
        $businessEligibleQty = BigDecimal::zero();
        $businessCostedQty = BigDecimal::zero();
        $allProductsAvailable = true;
        foreach ($totals as $row) {
            $netSales = $row['net_sales'];
            $netCogs = $row['cogs']->minus($row['returned_cogs']);
            $coverage = $row['eligible_qty']->isGreaterThan(BigDecimal::zero())
                ? $row['costed_qty']->dividedBy($row['eligible_qty'], 6, RoundingMode::HALF_UP)
                : BigDecimal::zero();
            $available = $coverage->isGreaterThanOrEqualTo($threshold);
            if (! $available) {
                $allProductsAvailable = false;
            }
            $grossProfit = $available ? $netSales->minus($netCogs)->toScale(2, RoundingMode::HALF_UP) : null;
            $margin = $available && $netSales->isGreaterThan(BigDecimal::zero())
                ? $grossProfit->dividedBy($netSales, 6, RoundingMode::HALF_UP)->multipliedBy(BigDecimal::of('100'))->toScale(2, RoundingMode::HALF_UP)
                : null;
            $businessNetSales = $businessNetSales->plus($netSales);
            $businessEligibleQty = $businessEligibleQty->plus($row['eligible_qty']);
            $businessCostedQty = $businessCostedQty->plus($row['costed_qty']);
            if ($grossProfit !== null) {
                $businessGrossProfit = $businessGrossProfit->plus($grossProfit);
            }
            $rows[] = [
                'product_id' => $row['product_id'], 'product_name' => $row['product_name'], 'sku' => $row['sku'],
                'category_id' => $row['category_id'], 'category_name' => $row['category_name'], 'sources' => $row['sources'],
                'currency' => $row['currency'], 'gross_sales' => $row['gross_sales']->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'discounts' => $row['discounts']->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'returned_sales' => $row['returned_sales']->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'net_sales' => $netSales->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'cogs' => $available ? $netCogs->toScale(2, RoundingMode::HALF_UP)->__toString() : null,
                'gross_profit' => $grossProfit?->__toString(), 'gross_margin_percent' => $margin?->__toString(),
                'cost_coverage_percent' => $coverage->multipliedBy(BigDecimal::of('100'))->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'data_status' => $available ? 'AVAILABLE' : ($row['eligible_qty']->isZero() ? 'NOT_ENOUGH_DATA' : 'PARTIAL'),
                'fulfilment_count' => $row['fulfilment_count'],
            ];
        }
        usort($rows, function (array $a, array $b): int {
            if ($a['gross_profit'] === null) return $b['gross_profit'] === null ? 0 : 1;
            if ($b['gross_profit'] === null) return -1;
            return BigDecimal::of($b['gross_profit'])->compareTo(BigDecimal::of($a['gross_profit']));
        });
        $categories = [];
        foreach ($rows as $row) {
            $categoryKey = $row['category_id'] ?? '__uncategorized';
            $categories[$categoryKey] ??= [
                'category_id' => $row['category_id'], 'category_name' => $row['category_name'],
                'net_sales' => BigDecimal::zero(), 'cogs' => BigDecimal::zero(),
                'gross_profit' => BigDecimal::zero(), 'profit_complete' => true, 'product_count' => 0,
            ];
            $categories[$categoryKey]['net_sales'] = $categories[$categoryKey]['net_sales']->plus(BigDecimal::of($row['net_sales']));
            $categories[$categoryKey]['product_count']++;
            if ($row['gross_profit'] === null || $row['cogs'] === null) {
                $categories[$categoryKey]['profit_complete'] = false;
            } else {
                $categories[$categoryKey]['gross_profit'] = $categories[$categoryKey]['gross_profit']->plus(BigDecimal::of($row['gross_profit']));
                $categories[$categoryKey]['cogs'] = $categories[$categoryKey]['cogs']->plus(BigDecimal::of($row['cogs']));
            }
        }
        $categoryRows = array_map(static function (array $category): array {
            $profit = $category['profit_complete'] ? $category['gross_profit']->toScale(2, RoundingMode::HALF_UP)->__toString() : null;
            return [
                'category_id' => $category['category_id'], 'category_name' => $category['category_name'],
                'net_sales' => $category['net_sales']->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'cogs' => $category['profit_complete'] ? $category['cogs']->toScale(2, RoundingMode::HALF_UP)->__toString() : null,
                'gross_profit' => $profit, 'product_count' => $category['product_count'],
            ];
        }, array_values($categories));
        usort($categoryRows, static function (array $a, array $b): int {
            if ($a['gross_profit'] === null) return $b['gross_profit'] === null ? 0 : 1;
            if ($b['gross_profit'] === null) return -1;
            return BigDecimal::of($b['gross_profit'])->compareTo(BigDecimal::of($a['gross_profit']));
        });
        $overallCoverage = $businessEligibleQty->isGreaterThan(BigDecimal::zero())
            ? $businessCostedQty->dividedBy($businessEligibleQty, 6, RoundingMode::HALF_UP)
            : BigDecimal::zero();
        $trends = [];
        ksort($trendTotals);
        foreach ($trendTotals as $month => $trend) {
            $coverage = $trend['eligible_qty']->isGreaterThan(BigDecimal::zero())
                ? $trend['costed_qty']->dividedBy($trend['eligible_qty'], 6, RoundingMode::HALF_UP)
                : BigDecimal::zero();
            $available = $trend['cost_complete'] && $coverage->isGreaterThanOrEqualTo($threshold);
            $profit = $available ? $trend['net_sales']->minus($trend['cogs'])->toScale(2, RoundingMode::HALF_UP) : null;
            $trends[] = [
                'period' => $month,
                'net_sales' => $trend['net_sales']->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'cogs' => $available ? $trend['cogs']->toScale(2, RoundingMode::HALF_UP)->__toString() : null,
                'gross_profit' => $profit?->__toString(),
                'cost_coverage_percent' => $coverage->multipliedBy(BigDecimal::of('100'))->toScale(2, RoundingMode::HALF_UP)->__toString(),
            ];
        }
        foreach ($rows as &$row) {
            $row['contribution_share_percent'] = $row['gross_profit'] !== null && $businessGrossProfit->isGreaterThan(BigDecimal::zero())
                ? BigDecimal::of($row['gross_profit'])->dividedBy($businessGrossProfit, 6, RoundingMode::HALF_UP)
                    ->multipliedBy(BigDecimal::of('100'))->toScale(2, RoundingMode::HALF_UP)->__toString()
                : null;
        }
        unset($row);

        return response()->json(['data' => [
            'period' => ['from' => $from, 'to' => $to], 'currency' => $lines->first()->currency ?? null,
            'calculated_at' => now()->toISOString(),
            'eligible_quantity' => $businessEligibleQty->toScale(4, RoundingMode::HALF_UP)->__toString(),
            'costed_quantity' => $businessCostedQty->toScale(4, RoundingMode::HALF_UP)->__toString(),
            'readiness' => $lines->isEmpty() ? 'NOT_ENOUGH_DATA' : ($allProductsAvailable ? 'AVAILABLE' : 'PARTIAL'),
            'cost_coverage_percent' => $overallCoverage->multipliedBy(BigDecimal::of('100'))->toScale(2, RoundingMode::HALF_UP)->__toString(),
            'net_sales' => $businessNetSales->toScale(2, RoundingMode::HALF_UP)->__toString(),
            'gross_profit' => $allProductsAvailable && ! $lines->isEmpty() ? $businessGrossProfit->toScale(2, RoundingMode::HALF_UP)->__toString() : null,
            'coverage_threshold_percent' => $threshold->multipliedBy(BigDecimal::of('100'))->toScale(2, RoundingMode::HALF_UP)->__toString(),
            'products' => $rows, 'categories' => $categoryRows, 'trends' => $trends,
        ]]);
    }
}
