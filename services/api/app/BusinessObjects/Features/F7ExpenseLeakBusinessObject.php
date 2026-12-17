<?php

namespace App\BusinessObjects\Features;

use App\BusinessObjects\AbstractFeatureBusinessObject;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class F7ExpenseLeakBusinessObject extends AbstractFeatureBusinessObject
{
    protected function ownedTables(): array { return ['businesses','f7_expenses','f7_expense_alert_actions']; }
    private function scope(string $w,string $b): array { return ['workspace_id'=>$w,'business_id'=>$b]; }
    public function activeBusiness(string $w,string $b): bool { return $this->findTable('businesses',['workspace_id'=>$w],['id'=>$b,'status'=>'ACTIVE']) !== null; }
    public function expenses(string $w,string $b,int $limit=2000): Collection { return $this->queryTable('f7_expenses',$this->scope($w,$b),[],[], $limit); }
    public function expense(string $w,string $b,string $id,?string $status=null): ?object {
        $filters=[['id','=',$id]]; if($status!==null)$filters[]=['status','=',$status];
        return $this->queryTable('f7_expenses',$this->scope($w,$b),$filters,[],1)->first();
    }
    public function createExpense(array $data): void { $this->createTableRow('f7_expenses',$data); }
    public function createExpenses(array $rows): void {
        $this->table('f7_expenses')->transaction(function()use($rows):void { foreach($rows as $row)$this->createTableRow('f7_expenses',$row); });
    }
    public function updateExpense(string $w,string $b,string $id,array $values,?string $status=null): int {
        $identity=['id'=>$id]; if($status!==null)$identity['status']=$status;
        return $this->updateTableRow('f7_expenses',$this->scope($w,$b),$identity,$values);
    }
    public function actions(string $w,string $b): Collection { return $this->queryTable('f7_expense_alert_actions',$this->scope($w,$b),[],[],2000); }
    public function saveAction(string $w,string $b,string $key,array $data): void {
        $existing=$this->queryTable('f7_expense_alert_actions',$this->scope($w,$b),[['alert_key','=',$key]],[],1)->first();
        if($existing)$this->updateTableRow('f7_expense_alert_actions',$this->scope($w,$b),['id'=>$existing->id],$data);
        else $this->createTableRow('f7_expense_alert_actions',$data+['id'=>(string)Str::uuid(),'workspace_id'=>$w,'business_id'=>$b,'alert_key'=>$key,'created_at'=>now()]);
    }
    public function buildAlerts(string $workspaceId, string $businessId, $expenses, string $start, string $end, string $previousStart, string $previousEnd): array
    {
        $alerts = [];
        $posted = $expenses->values();
        $duplicateWindow = $posted->filter(fn ($e) => $e->expense_date >= now()->subDays(60)->toDateString())->values();
        foreach ($duplicateWindow as $index => $expense) {
            for ($j = $index + 1; $j < $duplicateWindow->count(); $j++) {
                $candidate = $duplicateWindow[$j];
                if ($expense->currency !== $candidate->currency || $expense->amount !== $candidate->amount) continue;
                $sameReference = filled($expense->reference) && filled($candidate->reference)
                    && $this->normalize($expense->reference) === $this->normalize($candidate->reference);
                $sameVendor = filled($expense->vendor_normalized) && $expense->vendor_normalized === $candidate->vendor_normalized;
                $dateDistance = abs(now()->parse($expense->expense_date)->diffInDays(now()->parse($candidate->expense_date), false));
                // A reference is only meaningful within the same normalized vendor.
                // Require vendor + amount + currency for every duplicate candidate;
                // a matching reference or a conservative three-day window is then supporting evidence.
                if (! $sameVendor || (! $sameReference && $dateDistance > 3)) continue;
                $ids = [(string) $expense->id, (string) $candidate->id];
                sort($ids);
                $key = 'DUP-'.substr(hash('sha256', implode('|', $ids)), 0, 32);
                $alerts[$key] = [
                    'id' => $key, 'type' => 'DUPLICATE_CANDIDATE', 'severity' => 'MEDIUM',
                    'title' => 'Possible duplicate expense', 'message' => 'Two posted expenses have matching amount and vendor/reference evidence.',
                    'evidence' => ['expense_ids' => $ids, 'vendor' => $expense->vendor_name ?? $candidate->vendor_name,
                        'amount' => $expense->amount, 'currency' => $expense->currency,
                        'dates' => [$expense->expense_date, $candidate->expense_date],
                        'references' => [$expense->reference, $candidate->reference]],
                ];
            }
        }

        $groups = [];
        foreach ($posted as $expense) {
            // Do not pool unrelated/unidentified payees into one synthetic vendor series.
            if (! filled($expense->vendor_normalized)) continue;
            $key = implode('|', [$expense->currency, $expense->category, $expense->vendor_normalized]);
            $groups[$key]['items'][] = $expense;
            $groups[$key]['currency'] = $expense->currency;
            $groups[$key]['category'] = $expense->category;
            $groups[$key]['vendor'] = $expense->vendor_name;
        }
        foreach ($groups as $groupKey => $group) {
            $items = collect($group['items']);
            $current = $items->filter(fn ($e) => $e->expense_date >= $start && $e->expense_date <= $end);
            $previous = $items->filter(fn ($e) => $e->expense_date >= $previousStart && $e->expense_date <= $previousEnd);
            if ($current->count() < 3 || $previous->count() < 3) continue;
            $currentTotal = $this->moneyToCents($this->sumMoney($current->pluck('amount')->all()));
            $previousTotal = $this->moneyToCents($this->sumMoney($previous->pluck('amount')->all()));
            if ($previousTotal <= 0) continue;
            // Suppress a spike when the same completed 30-day window last year
            // shows a comparable seasonal spend level for this vendor/category.
            $seasonalStart = now()->subDays(395)->toDateString();
            $seasonalEnd = now()->subDays(366)->toDateString();
            $seasonal = $items->filter(fn ($e) => $e->expense_date >= $seasonalStart && $e->expense_date <= $seasonalEnd);
            if ($seasonal->count() >= 3) {
                $seasonalTotal = $this->moneyToCents($this->sumMoney($seasonal->pluck('amount')->all()));
                if ($seasonalTotal > 0 && abs($currentTotal - $seasonalTotal) / $seasonalTotal <= 0.20) continue;
            }
            $delta = $currentTotal - $previousTotal;
            $percent = ($delta / $previousTotal) * 100;
            if ($percent < 25 || $delta < 50000) continue;
            $key = 'SPIKE-'.substr(hash('sha256', $groupKey.'|'.$start.'|'.$end), 0, 32);
            $alerts[$key] = [
                'id' => $key, 'type' => 'SPEND_SPIKE', 'severity' => $percent >= 75 ? 'HIGH' : 'MEDIUM',
                'title' => 'Spending increased', 'message' => 'Completed 30-day spend is materially higher than the preceding 30 days.',
                'evidence' => ['vendor' => $group['vendor'], 'category' => $group['category'],
                    'currency' => $group['currency'], 'current_total' => $this->centsToMoney($currentTotal),
                    'previous_total' => $this->centsToMoney($previousTotal),
                    'delta' => $this->centsToMoney($delta), 'change_percent' => number_format($percent, 2, '.', ''),
                    'current_expense_ids' => $current->pluck('id')->values(), 'previous_expense_ids' => $previous->pluck('id')->values()],
            ];
        }

        foreach ($groups as $groupKey => $group) {
            $history = collect($group['items'])->sortBy('expense_date')->values();
            if ($history->count() < 4) continue;
            // Require a recent latest charge, but retain enough lookback for
            // monthly cadence (four observations can span roughly 90 days).
            if ($history->last()->expense_date < now()->subDays(60)->toDateString()) continue;
            $items = $history->slice(-4)->values();
            $dates = $items->pluck('expense_date')->map(fn ($d) => now()->parse($d));
            $gaps = [];
            for ($i = 1; $i < $dates->count(); $i++) $gaps[] = $dates[$i - 1]->diffInDays($dates[$i]);
            $medianGap = $this->median($gaps);
            if ($medianGap < 6 || $medianGap > 35) continue;
            // A recurring series must have a reasonably stable cadence, not just
            // a convenient median across unrelated/irregular dates.
            $cadenceTolerance = max(3, $medianGap * 0.30);
            foreach ($gaps as $gap) {
                if (abs($gap - $medianGap) > $cadenceTolerance) continue 2;
            }
            $last = $items->last();
            $priorAmounts = $items->slice(0, 3)->pluck('amount')->map(fn ($v) => $this->moneyToCents((string) $v))->sort()->values();
            $medianAmount = $this->median($priorAmounts->all());
            if ($medianAmount <= 0) continue;
            $latest = $this->moneyToCents((string) $last->amount);
            $change = (($latest - $medianAmount) / $medianAmount) * 100;
            if (abs($change) < 20 || abs($latest - $medianAmount) < 10000) continue;
            $key = 'REC-'.substr(hash('sha256', $groupKey.'|'.$last->id), 0, 32);
            $alerts[$key] = [
                'id' => $key, 'type' => 'RECURRING_CHANGE', 'severity' => abs($change) >= 50 ? 'HIGH' : 'MEDIUM',
                'title' => 'Recurring expense amount changed', 'message' => 'The latest charge differs from the median of the three preceding comparable charges.',
                'evidence' => ['vendor' => $group['vendor'], 'category' => $group['category'],
                    'currency' => $group['currency'], 'cadence_days' => $medianGap,
                    'baseline_median' => $this->centsToMoney((int) round($medianAmount)), 'latest_amount' => $this->centsToMoney($latest),
                    'change_percent' => number_format($change, 2, '.', ''),
                    'expense_ids' => $items->pluck('id')->values()],
            ];
        }

        return array_values($alerts);
    }

    public function findAlert(string $workspaceId, string $businessId, string $alertKey, F7ExpenseLeakBusinessObject $bo): ?array
    {
        $expenses = $bo->expenses($workspaceId, $businessId)
            ->filter(fn ($expense) => $expense->status === 'POSTED' && $expense->expense_date >= now()->subDays(395)->toDateString())
            ->sortBy('expense_date')->values();
        $alerts = $this->buildAlerts($workspaceId, $businessId, $expenses,
            now()->subDays(30)->toDateString(), now()->subDay()->toDateString(),
            now()->subDays(60)->toDateString(), now()->subDays(31)->toDateString());
        foreach ($alerts as $alert) if ($alert['id'] === $alertKey) return $alert;

        return null;
    }

    public function normalize(string $value): string
    {
        return mb_strtolower(preg_replace('/[^\pL\pN]+/u', ' ', trim($value)) ?? trim($value));
    }

    public function sumMoney(array $values): string
    {
        $sumCents = 0;
        foreach ($values as $value) {
            $sumCents += $this->moneyToCents((string) $value);
        }
        return $this->centsToMoney($sumCents);
    }

    private function moneyToCents(string $value): int
    {
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '-');
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '0');
        $cents = ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
        return $negative ? -$cents : $cents;
    }

    private function centsToMoney(int $cents): string
    {
        return ($cents < 0 ? '-' : '').intdiv(abs($cents), 100).'.'.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    private function median(array $values): float
    {
        if ($values === []) return 0.0;
        sort($values);
        $middle = intdiv(count($values), 2);
        return count($values) % 2 ? (float) $values[$middle] : ((float) $values[$middle - 1] + (float) $values[$middle]) / 2;
    }

}
