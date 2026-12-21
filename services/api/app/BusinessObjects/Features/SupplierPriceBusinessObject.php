<?php
namespace App\BusinessObjects\Features;
use App\Domain\Exceptions\DomainRuleViolation;
use App\Repositories\SupplierPriceRepository;
use Illuminate\Support\Carbon;
final class SupplierPriceBusinessObject
{
    public function __construct(private readonly SupplierPriceRepository $repository) {}

    /** Validate a new immutable supplier price observation. */
    public function validatePost(array $data): array
    {
        foreach (['workspace_id', 'business_id', 'user_id', 'product_id', 'supplier_id', 'unit_id', 'quoted_price', 'currency', 'tax_inclusive', 'observed_at'] as $field) {
            if (!array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
                throw new DomainRuleViolation("{$field} is required.", 422, 'F2_REQUIRED_FIELD');
            }
        }
        foreach (['quoted_price', 'quantity', 'pack_size', 'discount_per_unit'] as $field) {
            if (isset($data[$field]) && (!is_numeric($data[$field]) || (float) $data[$field] < 0 || !preg_match('/^\\d{1,12}(?:\\.\\d{1,4})?$/', (string) $data[$field]))) {
                throw new DomainRuleViolation("{$field} must be a non-negative decimal with up to four decimal places.", 422, 'F2_INVALID_AMOUNT');
            }
        }
        if ((float) $data['quoted_price'] <= 0 || (float) ($data['quantity'] ?? 1) <= 0 || (float) ($data['pack_size'] ?? 1) <= 0) {
            throw new DomainRuleViolation('Price, quantity and pack size must be greater than zero.', 422, 'F2_INVALID_AMOUNT');
        }
        if ((float) ($data['discount_per_unit'] ?? 0) >= (float) $data['quoted_price']) {
            throw new DomainRuleViolation('Per-unit discount must be lower than quoted price.', 422, 'F2_INVALID_DISCOUNT');
        }
        if (!preg_match('/^[A-Z]{3}$/', (string) $data['currency'])) {
            throw new DomainRuleViolation('Currency must be a three-letter uppercase code.', 422, 'F2_INVALID_CURRENCY');
        }
        if (!is_bool($data['tax_inclusive']) && !in_array($data['tax_inclusive'], [0, 1, '0', '1'], true)) {
            throw new DomainRuleViolation('tax_inclusive must be boolean.', 422, 'F2_INVALID_TAX_BASIS');
        }
        try {
            $date = Carbon::parse($data['observed_at']);
        } catch (\\Throwable $exception) {
            throw new DomainRuleViolation('observed_at must be a valid date.', 422, 'F2_INVALID_DATE');
        }
        if ($date->gt(now()->addMinutes(5))) {
            throw new DomainRuleViolation('Observation time cannot be more than five minutes in the future.', 422, 'F2_FUTURE_DATE');
        }
        if (isset($data['source_row_number']) && (!isset($data['source_file_id']) || (int) $data['source_row_number'] < 1)) {
            throw new DomainRuleViolation('A positive source row number requires a source file.', 422, 'F2_INVALID_SOURCE_ROW');
        }
        return $data;
    }

    /** Price observations are immutable evidence; updates are deliberately rejected. */
    public function validatePut(string $id, array $data): array
    {
        throw new DomainRuleViolation('Confirmed supplier price observations are immutable; create a corrected observation instead.', 409, 'F2_OBSERVATION_IMMUTABLE');
    }

    /** Price observations are retained as audit evidence and cannot be deleted. */
    public function validateDelete(string $id, array $scope = []): void
    {
        throw new DomainRuleViolation('Confirmed supplier price observations are retained as evidence and cannot be deleted.', 409, 'F2_OBSERVATION_IMMUTABLE');
    }

    /** Fetch product price history using explicit tenant and product scope. */
    public function get(array $params): array
    {
        foreach (['workspace_id', 'business_id', 'product_id'] as $field) {
            if (empty($params[$field])) {
                throw new DomainRuleViolation("{$field} is required for supplier price history.", 422, 'F2_TENANT_SCOPE_REQUIRED');
            }
        }
        return $this->history((string) $params['workspace_id'], (string) $params['business_id'], (string) $params['product_id']);
    }

    /** Create a new confirmed supplier price observation. */
    public function post(array $data): array
    {
        $validated = $this->validatePost($data);
        return $this->store(
            (string) $validated['workspace_id'],
            (string) $validated['business_id'],
            (string) $validated['user_id'],
            (string) $validated['product_id'],
            $validated
        );
    }

    public function put(string $id, array $data): array
    {
        return $this->validatePut($id, $data);
    }

    public function delete(string $id, array $scope = []): void
    {
        $this->validateDelete($id, $scope);
    }

    public function history(string $workspaceId,string $businessId,string $productId):array
    {
        $prices=$this->repository->historyRows($workspaceId,$businessId,$productId);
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
        
        
        return ['product_id'=>$productId,'prices'=>$prices,'summary'=>[
            'observation_count'=>$prices->count(),'normalized_count'=>$normalized->count(),
            'unit_conversion_required_count'=>$prices->count()-$normalized->count(),
            'latest_comparable_supplier_count'=>$latestBySupplierTaxBasis->count(),
            'lowest_by_tax_basis'=>$lowestByTaxBasis->values(),'supplier_trends'=>$trends,
            'outlier_flags'=>$outlierFlags,'outlier_method'=>'ROBUST_MAD_THEN_IQR_WITH_ZERO_MAD_FALLBACK',
            'outlier_groups_evaluated'=>$outlierGroupsEvaluated,
            'outlier_status'=>$outlierGroupsEvaluated>0?'EVALUATED':'INSUFFICIENT_DATA',
            'currency_basis'=>$prices->pluck('currency')->unique()->count()===1?($prices->first()->currency??null):null,
            'currencies_present'=>$prices->pluck('currency')->unique()->values(),
            'fx_conversion_applied'=>false,'tax_inclusive_and_exclusive_compared_separately'=>true,
        ]];
    }
    public function store(string $workspaceId,string $businessId,string $userId,string $productId,array $data):array
    {
        $date=Carbon::parse($data['observed_at']);
        if($date->gt(now()->addMinutes(5)))throw new DomainRuleViolation('Observation time cannot be more than five minutes in the future.',422,'VALIDATION_FAILED');
        $observedAt=$date->utc()->format('Y-m-d H:i:s.u');
        $price=$this->canonical((string)$data['quoted_price']);
        $quantity=$this->canonical((string)($data['quantity']??'1'));
        $pack=$this->canonical((string)($data['pack_size']??'1'));
        $discount=$this->canonical((string)($data['discount_per_unit']??'0'));
        $fingerprint=hash('sha256',json_encode([$workspaceId,$businessId,$data['supplier_id'],$productId,$data['unit_id'],$price,$quantity,$pack,$discount,$data['currency'],(bool)$data['tax_inclusive'],$data['source_file_id']??null,$data['source_row_number']??null,$observedAt],JSON_THROW_ON_ERROR));
        $saved=$this->repository->storeObservation($workspaceId,$businessId,$productId,$userId,$data,$fingerprint,$observedAt,$price,$quantity,$pack,$discount);
        return ['id'=>$saved['id'],'supplier_id'=>$data['supplier_id'],'product_id'=>$productId,'unit_id'=>$data['unit_id'],'quoted_price'=>$price,'quantity'=>$quantity,'pack_size'=>$pack,'discount_per_unit'=>$discount,'currency'=>$data['currency'],'tax_inclusive'=>(bool)$data['tax_inclusive'],'source_file_id'=>$data['source_file_id']??null,'source_row_number'=>$data['source_row_number']??null,'observed_at'=>$data['observed_at'],'status'=>'CONFIRMED','idempotent_replay'=>$saved['duplicate']];
    }
    private function canonical(string $value):string { [$whole,$fraction]=array_pad(explode('.',$value,2),2,'');return $whole.'.'.str_pad($fraction,4,'0'); }
    private function percentile(array $values,float $percentile):float
    {
        $count=count($values);if($count===0)return 0.0;$position=($count-1)*$percentile;$lower=(int)floor($position);$upper=(int)ceil($position);
        if($lower===$upper)return (float)$values[$lower];$weight=$position-$lower;return ((float)$values[$lower]*(1-$weight))+((float)$values[$upper]*$weight);
    }
}
