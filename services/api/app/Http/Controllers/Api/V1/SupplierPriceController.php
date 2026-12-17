<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SupplierPriceController extends Controller
{
    public function history(Request $request, string $businessId, string $productId, WorkspaceBusinessAccess $access)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless(
            $access->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId),
            404
        );
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);
        abort_unless(DB::table('products')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $productId)->exists(), 404);

        $prices = DB::table('supplier_product_prices as prices')
            ->join('suppliers', function ($join): void {
                $join->on('suppliers.id', '=', 'prices.supplier_id')
                    ->on('suppliers.workspace_id', '=', 'prices.workspace_id');
            })
            ->join('products', function ($join): void {
                $join->on('products.id', '=', 'prices.product_id')
                    ->on('products.workspace_id', '=', 'prices.workspace_id');
            })
            ->leftJoin('workspace_files as source_files', function ($join): void {
                $join->on('source_files.id', '=', 'prices.source_file_id')
                    ->on('source_files.workspace_id', '=', 'prices.workspace_id');
            })
            ->join('units', function ($join): void {
                $join->on('units.id', '=', 'prices.unit_id')
                    ->on('units.workspace_id', '=', 'prices.workspace_id');
            })
            ->leftJoin('product_unit_conversions as conversions', function ($join): void {
                $join->on('conversions.workspace_id', '=', 'prices.workspace_id')
                    ->on('conversions.business_id', '=', 'prices.business_id')
                    ->on('conversions.product_id', '=', 'prices.product_id')
                    ->on('conversions.from_unit_id', '=', 'prices.unit_id')
                    ->on('conversions.to_unit_id', '=', 'products.base_unit_id')
                    ->where('conversions.status', '=', 'CONFIRMED');
            })
            ->where('prices.workspace_id', $workspaceId)
            ->where('prices.business_id', $businessId)
            ->where('prices.product_id', $productId)
            ->where('prices.status', 'CONFIRMED')
            ->orderByDesc('prices.observed_at')
            ->limit(500)
            ->get([
                'prices.id', 'prices.supplier_id', 'suppliers.supplier_code', 'suppliers.display_name as supplier_name',
                'prices.unit_id', 'units.unit_code', 'products.base_unit_id', 'prices.quoted_price', 'prices.pack_size',
                'prices.currency', 'prices.tax_inclusive', 'prices.quantity', 'prices.discount_per_unit', 'prices.observed_at', 'prices.source_file_id', 'prices.source_row_number', 'source_files.original_name as source_file_name',
                DB::raw('CASE WHEN prices.unit_id = products.base_unit_id THEN CAST((prices.quoted_price - prices.discount_per_unit) / prices.pack_size AS DECIMAL(20,4)) WHEN conversions.id IS NOT NULL THEN CAST((prices.quoted_price - prices.discount_per_unit) / (conversions.conversion_factor * prices.pack_size) AS DECIMAL(20,4)) ELSE NULL END AS normalized_unit_price'),
                DB::raw("CASE WHEN prices.unit_id = products.base_unit_id OR conversions.id IS NOT NULL THEN 'NORMALIZED' ELSE 'UNIT_CONVERSION_REQUIRED' END AS normalization_state"),
            ]);

        $normalized = $prices->filter(static fn ($price): bool => $price->normalized_unit_price !== null);
        $latestBySupplierTaxBasis = $normalized
            ->groupBy(static fn ($price): string => $price->supplier_id.'|'.($price->tax_inclusive ? 'IN' : 'EX').'|'.$price->currency)
            ->map(static fn ($group) => $group->sortByDesc('observed_at')->first())
            ->values();

        $lowestByTaxBasis = $latestBySupplierTaxBasis
            ->groupBy(static fn ($price): string => ($price->tax_inclusive ? 'TAX_INCLUSIVE' : 'TAX_EXCLUSIVE').'|'.$price->currency)
            ->map(static function ($group): array {
                $lowest = $group->sortBy(static fn ($price): float => (float) $price->normalized_unit_price)->first();

                return [
                    'supplier_id' => $lowest->supplier_id,
                    'supplier_name' => $lowest->supplier_name,
                    'normalized_unit_price' => $lowest->normalized_unit_price,
                    'currency' => $lowest->currency,
                    'tax_basis' => $lowest->tax_inclusive ? 'TAX_INCLUSIVE' : 'TAX_EXCLUSIVE',
                    'observed_at' => $lowest->observed_at,
                ];
            });

        $trends = $normalized
            ->groupBy(static fn ($price): string => $price->supplier_id.'|'.($price->tax_inclusive ? 'IN' : 'EX').'|'.$price->currency)
            ->map(static function ($group): ?array {
                $ordered = $group->sortBy('observed_at')->values();
                if ($ordered->count() < 2) {
                    return null;
                }

                $previous = $ordered[$ordered->count() - 2];
                $latest = $ordered[$ordered->count() - 1];
                $previousPrice = (float) $previous->normalized_unit_price;
                $latestPrice = (float) $latest->normalized_unit_price;
                $changePercent = (($latestPrice - $previousPrice) / $previousPrice) * 100;

                return [
                    'supplier_id' => $latest->supplier_id,
                    'supplier_name' => $latest->supplier_name,
                    'tax_basis' => $latest->tax_inclusive ? 'TAX_INCLUSIVE' : 'TAX_EXCLUSIVE',
                    'currency' => $latest->currency,
                    'previous_price' => $previous->normalized_unit_price,
                    'previous_observed_at' => $previous->observed_at,
                    'latest_price' => $latest->normalized_unit_price,
                    'latest_observed_at' => $latest->observed_at,
                    'change_percent' => round($changePercent, 2),
                    'direction' => $changePercent > 0.01 ? 'UP' : ($changePercent < -0.01 ? 'DOWN' : 'UNCHANGED'),
                ];
            })
            ->filter()
            ->values();

        $outlierFlags = [];
        $outlierGroupsEvaluated = 0;
        foreach ($latestBySupplierTaxBasis->groupBy(static fn ($price): string => ($price->tax_inclusive ? 'TAX_INCLUSIVE' : 'TAX_EXCLUSIVE').'|'.$price->currency) as $taxBasis => $group) {
            if ($group->count() < 5) {
                continue;
            }

            $values = $group->map(static fn ($price): float => (float) $price->normalized_unit_price)->sort()->values()->all();
            $middle = (int) floor(count($values) / 2);
            $median = count($values) % 2 === 0
                ? ($values[$middle - 1] + $values[$middle]) / 2
                : $values[$middle];
            $deviations = array_map(static fn (float $value): float => abs($value - $median), $values);
            sort($deviations);
            $madMiddle = (int) floor(count($deviations) / 2);
            $mad = count($deviations) % 2 === 0
                ? ($deviations[$madMiddle - 1] + $deviations[$madMiddle]) / 2
                : $deviations[$madMiddle];
            $outlierGroupsEvaluated++;

            // When most suppliers quote the same price, MAD is zero. Use an
            // IQR fence in that case rather than silently disabling detection.
            $method = 'MEDIAN_ABSOLUTE_DEVIATION_3X';
            if ($mad > 0) {
                $lowerBound = $median - (3 * 1.4826 * $mad);
                $upperBound = $median + (3 * 1.4826 * $mad);
            } else {
                $q1 = $this->percentile($values, 0.25);
                $q3 = $this->percentile($values, 0.75);
                $iqr = $q3 - $q1;
                if ($iqr > 0) {
                    $lowerBound = $q1 - (1.5 * $iqr);
                    $upperBound = $q3 + (1.5 * $iqr);
                    $method = 'INTERQUARTILE_RANGE_1_5X';
                } else {
                    // Identical peer prices: flag only a material deviation,
                    // avoiding false positives from rounding noise.
                    $tolerance = max(0.01, abs($median) * 0.10);
                    $lowerBound = $median - $tolerance;
                    $upperBound = $median + $tolerance;
                    $method = 'ZERO_MAD_MATERIAL_DEVIATION_10_PERCENT';
                }
            }

            foreach ($group as $price) {
                $value = (float) $price->normalized_unit_price;
                if ($value < $lowerBound || $value > $upperBound) {
                    $outlierFlags[] = [
                        'supplier_id' => $price->supplier_id,
                        'supplier_name' => $price->supplier_name,
                        'tax_basis' => $price->tax_inclusive ? 'TAX_INCLUSIVE' : 'TAX_EXCLUSIVE',
                        'currency' => $price->currency,
                        'normalized_unit_price' => $price->normalized_unit_price,
                        'median_price' => round($median, 4),
                        'method' => $method,
                    ];
                }
            }
        }

        return response()->json(['data' => [
            'product_id' => $productId,
            'prices' => $prices,
            'summary' => [
                'observation_count' => $prices->count(),
                'normalized_count' => $normalized->count(),
                'unit_conversion_required_count' => $prices->count() - $normalized->count(),
                'latest_comparable_supplier_count' => $latestBySupplierTaxBasis->count(),
                'lowest_by_tax_basis' => $lowestByTaxBasis->values(),
                'supplier_trends' => $trends,
                'outlier_flags' => $outlierFlags,
                'outlier_method' => 'ROBUST_MAD_THEN_IQR_WITH_ZERO_MAD_FALLBACK',
                'outlier_groups_evaluated' => $outlierGroupsEvaluated,
                'outlier_status' => $outlierGroupsEvaluated > 0 ? 'EVALUATED' : 'INSUFFICIENT_DATA',
                'currency_basis' => $prices->pluck('currency')->unique()->count() === 1 ? ($prices->first()->currency ?? null) : null,
                'currencies_present' => $prices->pluck('currency')->unique()->values(),
                'fx_conversion_applied' => false,
                'tax_inclusive_and_exclusive_compared_separately' => true,
            ],
        ]]);
    }

    public function store(
        Request $request,
        string $businessId,
        string $productId,
        WorkspaceBusinessAccess $access,
        AuditLogger $audit
    ) {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless(
            $access->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId),
            404
        );

        $request->merge(['currency' => strtoupper(trim((string) $request->input('currency')))]);
        $data = $request->validate([
            'supplier_id' => ['required', 'string', 'size:36'],
            'unit_id' => ['required', 'string', 'size:36'],
            'quoted_price' => ['required', 'string', 'numeric', 'regex:/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,4})?$/', 'gt:0'],
            'quantity' => ['nullable', 'string', 'numeric', 'regex:/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,4})?$/', 'gt:0'],
            'pack_size' => ['nullable', 'string', 'numeric', 'regex:/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,4})?$/', 'gt:0'],
            'discount_per_unit' => ['nullable', 'string', 'numeric', 'regex:/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,4})?$/', 'gte:0'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'tax_inclusive' => ['required', 'boolean'],
            'source_file_id' => ['nullable', 'string', 'size:36', Rule::exists('workspace_files', 'id')->where('workspace_id', $workspaceId)],
            'source_row_number' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'observed_at' => ['required', 'date'],
        ]);

        $priceId = (string) Str::uuid();
        $observedAtValue = Carbon::parse($data['observed_at']);
        abort_if($observedAtValue->gt(now()->addMinutes(5)), 422, 'Observation time cannot be more than five minutes in the future.');
        $observedAt = $observedAtValue->utc()->format('Y-m-d H:i:s.u');
        [$integerPart, $fractionPart] = array_pad(explode('.', $data['quoted_price'], 2), 2, '');
        $canonicalPrice = $integerPart.'.'.str_pad($fractionPart, 4, '0');
        $canonicalQuantity = $this->canonicalDecimal((string) ($data['quantity'] ?? '1'));
        $canonicalPackSize = $this->canonicalDecimal((string) ($data['pack_size'] ?? '1'));
        $canonicalDiscount = $this->canonicalDecimal((string) ($data['discount_per_unit'] ?? '0'));
        $fingerprint = hash('sha256', json_encode([
            $workspaceId, $businessId, $data['supplier_id'], $productId, $data['unit_id'],
            $canonicalPrice, $canonicalQuantity, $canonicalPackSize, $canonicalDiscount, $data['currency'], (bool) $data['tax_inclusive'], $data['source_file_id'] ?? null, $data['source_row_number'] ?? null, $observedAt,
        ], JSON_THROW_ON_ERROR));
        $duplicate = false;
        DB::transaction(function () use ($workspaceId, $businessId, $productId, &$priceId, &$duplicate, $observedAt, $canonicalPrice, $canonicalQuantity, $canonicalPackSize, $canonicalDiscount, $fingerprint, $data, $request, $audit, $access, $membership): void {
            $workspace = DB::table('workspaces')->where('id', $workspaceId)
                ->where('status', 'ACTIVE')->lockForUpdate()->first();
            abort_unless($workspace !== null, 403, 'Workspace access denied.');
            $business = DB::table('businesses')->where('workspace_id', $workspaceId)
                ->where('id', $businessId)->where('status', 'ACTIVE')->lockForUpdate()->first();
            abort_unless($business !== null, 404);
            abort_unless($data['currency'] === $workspace->base_currency, 422, 'Price observations must use the workspace base currency until FX conversion is configured.');

            $supplier = DB::table('suppliers')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $data['supplier_id'])
                ->where('status', 'ACTIVE')->lockForUpdate()->first();
            abort_unless($supplier !== null, 404);
            $product = DB::table('products')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $productId)
                ->where('status', 'ACTIVE')->lockForUpdate()->first();
            abort_unless($product !== null, 404);
            $unit = DB::table('units')->where('workspace_id', $workspaceId)
                ->where('id', $data['unit_id'])->first();
            abort_unless($unit !== null, 422, 'The quoted unit must belong to this workspace.');
            $baseUnit = DB::table('units')->where('workspace_id', $workspaceId)
                ->where('id', $product->base_unit_id)->first();
            abort_unless($baseUnit !== null && $baseUnit->dimension_key === $unit->dimension_key, 422, 'The quoted unit must match the product measurement dimension.');
            $discountCheck = DB::selectOne(
                'SELECT CAST(? AS DECIMAL(20,4)) >= CAST(? AS DECIMAL(20,4)) AS discount_exceeds_price',
                [$canonicalDiscount, $canonicalPrice]
            );
            abort_unless((int) ($discountCheck->discount_exceeds_price ?? 0) === 0, 422, 'Per-unit discount must be lower than the quoted unit price.');

            $sourceFile = null;
            if (($data['source_file_id'] ?? null) !== null) {
                $sourceFile = DB::table('workspace_files')->where('workspace_id', $workspaceId)
                    ->where('id', $data['source_file_id'])->where('status', 'AVAILABLE')
                    ->lockForUpdate()->first();
                abort_unless($sourceFile !== null, 404);
                abort_unless($sourceFile->business_id === null || $sourceFile->business_id === $businessId, 404);
                if ($sourceFile->business_id === null) {
                    abort_unless($access->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, null), 404);
                }
                abort_unless(
                    strtolower((string) $sourceFile->mime_type) === 'text/csv'
                        || str_ends_with(strtolower((string) $sourceFile->original_name), '.csv'),
                    422,
                    'Supplier price evidence must be a CSV source file.'
                );
                abort_unless(($data['source_row_number'] ?? null) !== null, 422, 'A source row number is required when a CSV file is attached.');
            } else {
                abort_if(($data['source_row_number'] ?? null) !== null, 422, 'A source row number requires a source file.');
            }

            $existing = DB::table('supplier_product_prices')
                ->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)
                ->where('request_fingerprint', $fingerprint)
                ->first();
            if ($existing !== null) {
                $priceId = (string) $existing->id;
                $duplicate = true;

                return;
            }

            DB::table('supplier_product_prices')->insert([
                'id' => $priceId,
                'workspace_id' => $workspaceId,
                'business_id' => $businessId,
                'supplier_id' => $data['supplier_id'],
                'product_id' => $productId,
                'unit_id' => $data['unit_id'],
                'quoted_price' => $canonicalPrice,
                'quantity' => $canonicalQuantity,
                'pack_size' => $canonicalPackSize,
                'discount_per_unit' => $canonicalDiscount,
                'request_fingerprint' => $fingerprint,
                'currency' => $data['currency'],
                'tax_inclusive' => (bool) $data['tax_inclusive'],
                'source_file_id' => $data['source_file_id'] ?? null,
                'source_row_number' => $data['source_row_number'] ?? null,
                'observed_at' => $observedAt,
                'source_type' => ($data['source_file_id'] ?? null) !== null ? 'CSV_REVIEWED' : 'MANUAL',
                'status' => 'CONFIRMED',
                'confirmed_by_user_id' => $request->user()->id,
                'confirmed_at' => now(),
                'created_at' => now(),
            ]);
            $audit->record('SUPPLIER_PRICE_OBSERVED', $workspaceId, $request->user()->id, [
                'price_observation_id' => $priceId,
                'business_id' => $businessId,
                'product_id' => $productId,
                'supplier_id' => $data['supplier_id'],
                'source_file_id' => $data['source_file_id'] ?? null,
                'source_row_number' => $data['source_row_number'] ?? null,
            ]);
        });

        return response()->json(['data' => [
            'id' => $priceId,
            'supplier_id' => $data['supplier_id'],
            'product_id' => $productId,
            'unit_id' => $data['unit_id'],
            'quoted_price' => $canonicalPrice,
            'quantity' => $canonicalQuantity,
            'pack_size' => $canonicalPackSize,
            'discount_per_unit' => $canonicalDiscount,
            'currency' => $data['currency'],
            'tax_inclusive' => (bool) $data['tax_inclusive'],
            'source_file_id' => $data['source_file_id'] ?? null,
            'source_row_number' => $data['source_row_number'] ?? null,
            'observed_at' => $data['observed_at'],
            'status' => 'CONFIRMED',
        ]], $duplicate ? 200 : 201);
    }
    private function percentile(array $sortedValues, float $percentile): float
    {
        $count = count($sortedValues);
        if ($count === 0) {
            return 0.0;
        }
        $position = ($count - 1) * $percentile;
        $lower = (int) floor($position);
        $upper = (int) ceil($position);
        if ($lower === $upper) {
            return (float) $sortedValues[$lower];
        }

        $weight = $position - $lower;

        return ((float) $sortedValues[$lower] * (1 - $weight)) + ((float) $sortedValues[$upper] * $weight);
    }

    private function canonicalDecimal(string $value): string
    {
        [$integerPart, $fractionPart] = array_pad(explode('.', $value, 2), 2, '');

        return $integerPart.'.'.str_pad($fractionPart, 4, '0');
    }

}
