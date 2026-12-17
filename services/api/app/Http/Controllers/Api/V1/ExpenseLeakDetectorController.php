<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\BusinessObjects\Features\F7ExpenseLeakBusinessObject;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ExpenseLeakDetectorController extends Controller
{
    private const CATEGORIES = [
        'RENT_PREMISES', 'UTILITIES', 'PAYROLL_STAFF', 'TRANSPORT_DELIVERY',
        'REPAIRS_MAINTENANCE', 'MARKETING_ADVERTISING', 'SOFTWARE_SUBSCRIPTIONS',
        'PROFESSIONAL_FEES', 'BANK_PAYMENT_CHARGES', 'OFFICE_ADMINISTRATION',
        'PACKAGING_CONSUMABLES', 'INSURANCE_LICENCES', 'TAXES_STATUTORY_FEES', 'OTHER',
    ];

    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $access, F7ExpenseLeakBusinessObject $bo)
    {
        [$workspaceId] = $this->scope($request, $businessId, $access, $bo);
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'category' => ['nullable', 'string', 'in:'.implode(',', self::CATEGORIES)],
            'vendor' => ['nullable', 'string', 'max:200'],
        ]);
        $expenses = $bo->expenses($workspaceId, $businessId)
            ->filter(function ($expense) use ($data): bool {
                if (($expense->status ?? null) !== 'POSTED') return false;
                if (!empty($data['from']) && $expense->expense_date < $data['from']) return false;
                if (!empty($data['to']) && $expense->expense_date > $data['to']) return false;
                if (!empty($data['category']) && $expense->category !== $data['category']) return false;
                if (!empty($data['vendor']) && $expense->vendor_normalized !== mb_strtolower(trim($data['vendor']))) return false;
                return true;
            })->sortByDesc('expense_date')->sortByDesc('created_at')->take(500)->values();
        $expenses->each(fn ($expense) => $this->formatExpense($expense));
        $currencyGroups = $expenses->groupBy('currency');
        $totalsByCurrency = $currencyGroups->map(fn ($items) => $this->sumMoney($items->pluck('amount')->all()))->all();
        $singleCurrency = count($totalsByCurrency) === 1 ? array_key_first($totalsByCurrency) : null;

        return response()->json(['data' => [
            'expenses' => $expenses, 'count' => $expenses->count(),
            'total' => $singleCurrency === null ? null : $totalsByCurrency[$singleCurrency],
            'totals_by_currency' => $totalsByCurrency,
            'categories' => self::CATEGORIES,
            'currency' => $singleCurrency,
            'readiness' => $expenses->isEmpty() ? 'NOT_ENOUGH_DATA' : 'AVAILABLE',
        ]]);
    }

    public function store(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $data = $request->validate([
            'vendor_name' => ['nullable', 'string', 'max:200'],
            'category' => ['required', 'string', 'in:'.implode(',', self::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:500'],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'currency' => ['required', 'string', 'size:3'],
            'reference' => ['nullable', 'string', 'max:120'],
            'status' => ['sometimes', 'in:DRAFT,POSTED'],
        ]);
        $id = (string) Str::uuid();
        $bo->createExpense([
            'id' => $id, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
            'vendor_name' => filled($data['vendor_name'] ?? null) ? trim($data['vendor_name']) : null,
            'vendor_normalized' => filled($data['vendor_name'] ?? null) ? $this->normalize($data['vendor_name']) : null,
            'category' => $data['category'], 'description' => $data['description'] ?? null,
            'expense_date' => $data['expense_date'], 'amount' => $data['amount'],
            'currency' => strtoupper($data['currency']), 'reference' => $data['reference'] ?? null,
            'status' => $data['status'] ?? 'POSTED', 'source_type' => 'MANUAL', 'created_by_user_id' => $userId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(['data' => $this->formatExpense($bo->expense($workspaceId, $businessId, $id))], 201);
    }

    public function importCsv(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit, F7ExpenseLeakBusinessObject $bo)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $file = $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']])['file'];
        $handle = fopen($file->getRealPath(), 'rb');
        abort_if($handle === false, 422, 'The CSV file could not be read.');
        $headers = fgetcsv($handle);
        if (! is_array($headers)) {
            fclose($handle);
            abort(422, 'The CSV file is empty.');
        }
        $headers = array_map(fn ($header) => mb_strtolower(trim((string) $header)), $headers);
        $required = ['vendor_name', 'category', 'expense_date', 'amount', 'currency'];
        if (array_diff($required, $headers) !== []) {
            fclose($handle);
            abort(422, 'CSV headers must include vendor_name, category, expense_date, amount and currency.');
        }

        $rows = [];
        $line = 1;
        while (($values = fgetcsv($handle)) !== false) {
            $line++;
            if (count($rows) >= 500) {
                fclose($handle);
                abort(422, 'A maximum of 500 expenses can be imported per file.');
            }
            if ($values === [null] || count(array_filter($values, fn ($v) => trim((string) $v) !== '')) === 0) continue;
            if (count($values) !== count($headers)) {
                fclose($handle);
                abort(422, "CSV row {$line} has a different number of columns than the header.");
            }
            $row = array_combine($headers, $values);
            if (! is_array($row)) {
                fclose($handle);
                abort(422, "CSV row {$line} could not be parsed.");
            }
            $validated = Validator::make($row, [
                'vendor_name' => ['nullable', 'string', 'max:200'],
                'category' => ['required', 'string', 'in:'.implode(',', self::CATEGORIES)],
                'expense_date' => ['required', 'date_format:Y-m-d'],
                'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
                'currency' => ['required', 'string', 'size:3'],
                'reference' => ['nullable', 'string', 'max:120'],
                'description' => ['nullable', 'string', 'max:500'],
            ])->validate();
            $rows[] = $validated;
        }
        fclose($handle);
        abort_if($rows === [], 422, 'The CSV file contains no expense rows.');

        $ids = DB::transaction(function () use ($rows, $workspaceId, $businessId, $userId): array {
            $ids = [];
            foreach ($rows as $row) {
                $id = (string) Str::uuid();
                DB::table('f7_expenses')->insert([
                    'id' => $id, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                    'vendor_name' => filled($row['vendor_name'] ?? null) ? trim($row['vendor_name']) : null,
                    'vendor_normalized' => filled($row['vendor_name'] ?? null) ? $this->normalize($row['vendor_name']) : null,
                    'category' => $row['category'], 'description' => $row['description'] ?? null,
                    'expense_date' => $row['expense_date'], 'amount' => $row['amount'],
                    'currency' => strtoupper($row['currency']), 'reference' => $row['reference'] ?? null,
                    'status' => 'POSTED', 'source_type' => 'CSV', 'created_by_user_id' => $userId,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $ids[] = $id;
            }
            return $ids;
        });
        $audit->record('f7.expenses.csv_imported', $workspaceId, $userId, [
            'business_id' => $businessId, 'count' => count($ids), 'expense_ids' => $ids,
        ]);
        return response()->json(['data' => ['imported_count' => count($ids), 'expense_ids' => $ids]], 201);
    }

    public function dashboard(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId] = $this->scope($request, $businessId, $access);
        $end = now()->subDay()->toDateString();
        $start = now()->subDays(30)->toDateString();
        $previousStart = now()->subDays(60)->toDateString();
        $previousEnd = now()->subDays(31)->toDateString();
        $expenses = DB::table('f7_expenses')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('status', 'POSTED')
            ->where('expense_date', '>=', now()->subDays(395)->toDateString())->where('expense_date', '<=', $end)
            ->orderBy('expense_date')->get();
        $alerts = $this->buildAlerts($workspaceId, $businessId, $expenses, $start, $end, $previousStart, $previousEnd);
        $actions = DB::table('f7_expense_alert_actions')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->get()->keyBy('alert_key');
        foreach ($alerts as &$alert) {
            $action = $actions->get($alert['id']);
            $alert['workflow_status'] = $action->action ?? 'OPEN';
            $alert['owner_note'] = $action->owner_note ?? null;
            $alert['action_updated_at'] = $action->updated_at ?? null;
        }
        unset($alert);

        $recent = $expenses->where('expense_date', '>=', $start)->values();
        $recentByCurrency = $recent->groupBy('currency');
        $recentTotals = $recentByCurrency->map(fn ($items) => $this->sumMoney($items->pluck('amount')->all()))->all();
        $summaryCurrency = count($recentTotals) === 1 ? array_key_first($recentTotals) : null;
        return response()->json(['data' => [
            'period' => ['from' => $start, 'to' => $end],
            'summary' => [
                'expense_total' => $summaryCurrency === null ? (count($recentTotals) === 0 ? '0.00' : null) : $recentTotals[$summaryCurrency],
                'currency' => $summaryCurrency,
                'totals_by_currency' => $recentTotals,
                'expense_count' => $recent->count(),
                'open_alerts' => collect($alerts)->where('workflow_status', 'OPEN')->count(),
                'duplicate_candidates' => collect($alerts)->where('type', 'DUPLICATE_CANDIDATE')->count(),
                'spend_spikes' => collect($alerts)->where('type', 'SPEND_SPIKE')->count(),
                'recurring_changes' => collect($alerts)->where('type', 'RECURRING_CHANGE')->count(),
            ],
            'alerts' => $alerts, 'readiness' => $expenses->isEmpty() ? 'NOT_ENOUGH_DATA' : 'AVAILABLE',
            'thresholds' => ['spend_spike_percent' => 25, 'spend_spike_minimum' => '500.00', 'duplicate_date_window_days' => 3],
        ]]);
    }

    public function alertAction(Request $request, string $businessId, string $alertKey, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $alert = $this->findAlert($workspaceId, $businessId, $alertKey);
        abort_if($alert === null, 404, 'Expense alert not found.');
        $data = $request->validate([
            'action' => ['required', 'in:ACKNOWLEDGED,DISMISSED,CONFIRMED_DUPLICATE'],
            'owner_note' => ['nullable', 'string', 'max:500'],
        ]);
        abort_if($data['action'] === 'DISMISSED' && ! filled($data['owner_note'] ?? null), 422,
            'A reason is required when dismissing an expense alert.');
        $now = now();
        DB::table('f7_expense_alert_actions')->updateOrInsert(
            ['workspace_id' => $workspaceId, 'business_id' => $businessId, 'alert_key' => $alertKey],
            [
                'id' => (string) Str::uuid(), 'action' => $data['action'],
                'owner_note' => $data['owner_note'] ?? null, 'acted_by_user_id' => $userId,
                'updated_at' => $now, 'created_at' => $now,
            ]
        );
        $audit->record('f7.expense_alert.'.$data['action'], $workspaceId, $userId, [
            'business_id' => $businessId, 'alert_key' => $alertKey, 'alert_type' => $alert['type'],
        ]);

        return response()->json(['data' => ['alert_id' => $alertKey, 'workflow_status' => $data['action'], 'owner_note' => $data['owner_note'] ?? null]]);
    }

    public function post(Request $request, string $businessId, string $expenseId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $expense = DB::table('f7_expenses')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $expenseId)->first();
        abort_if($expense === null, 404);
        if ($expense->status === 'POSTED') return response()->json(['data' => $this->formatExpense($expense)]);
        abort_unless($expense->status === 'DRAFT', 409, 'Only draft expenses can be posted.');
        DB::table('f7_expenses')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->where('id', $expenseId)->where('status', 'DRAFT')
            ->update(['status' => 'POSTED', 'updated_at' => now()]);
        $audit->record('f7.expense.posted', $workspaceId, $userId, [
            'business_id' => $businessId, 'expense_id' => $expenseId,
        ]);
        return response()->json(['data' => $this->formatExpense(DB::table('f7_expenses')->where('id', $expenseId)->first())]);
    }

    public function reverse(Request $request, string $businessId, string $expenseId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $expense = DB::table('f7_expenses')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $expenseId)->first();
        abort_if($expense === null, 404);
        if ($expense->status === 'REVERSED') return response()->json(['data' => $this->formatExpense($expense)]);
        abort_unless($expense->status === 'POSTED', 409, 'Only posted expenses can be reversed.');
        DB::table('f7_expenses')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->where('id', $expenseId)->where('status', 'POSTED')->update([
                'status' => 'REVERSED', 'reversed_at' => now(),
                'reversed_by_user_id' => $userId, 'reversal_reason' => $data['reason'],
                'updated_at' => now(),
            ]);
        $audit->record('f7.expense.reversed', $workspaceId, $userId, [
            'business_id' => $businessId, 'expense_id' => $expenseId, 'reason' => $data['reason'],
            'amount' => $expense->amount, 'currency' => $expense->currency,
        ]);
        return response()->json(['data' => $this->formatExpense(DB::table('f7_expenses')->where('id', $expenseId)->first())]);
    }

    public function correct(Request $request, string $businessId, string $expenseId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $expense = DB::table('f7_expenses')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $expenseId)->where('status', 'POSTED')->first();
        abort_if($expense === null, 404);
        $data = $request->validate([
            'category' => ['required', 'string', 'in:'.implode(',', self::CATEGORIES)],
        ]);
        abort_if($data === [], 422, 'At least one correction is required.');
        $before = ['vendor_name' => $expense->vendor_name, 'category' => $expense->category,
            'description' => $expense->description, 'expense_date' => $expense->expense_date,
            'amount' => $expense->amount, 'currency' => $expense->currency, 'reference' => $expense->reference];
        $updates = $data;
        if (array_key_exists('vendor_name', $data)) {
            $updates['vendor_name'] = filled($data['vendor_name']) ? trim($data['vendor_name']) : null;
            $updates['vendor_normalized'] = filled($data['vendor_name']) ? $this->normalize($data['vendor_name']) : null;
        }
        if (isset($updates['currency'])) $updates['currency'] = strtoupper($updates['currency']);
        $updates['updated_at'] = now();
        DB::table('f7_expenses')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->where('id', $expenseId)->update($updates);
        $audit->record('f7.expense.corrected', $workspaceId, $userId, [
            'business_id' => $businessId, 'expense_id' => $expenseId,
            'changed_fields' => array_keys($data), 'before' => $before, 'after' => ['category' => $data['category']],
        ]);

        return response()->json(['data' => $this->formatExpense(
            DB::table('f7_expenses')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $expenseId)->first()
        )]);
    }


    private function formatExpense(?object $expense): ?object
    {
        if ($expense !== null && isset($expense->amount)) {
            $expense->amount = BigDecimal::of((string) $expense->amount)
                ->toScale(2, RoundingMode::HALF_UP)->__toString();
        }

        return $expense;
    }

    private function buildAlerts(string $workspaceId, string $businessId, $expenses, string $start, string $end, string $previousStart, string $previousEnd): array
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

    private function findAlert(string $workspaceId, string $businessId, string $alertKey): ?array
    {
        $expenses = DB::table('f7_expenses')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->where('status', 'POSTED')->where('expense_date', '>=', now()->subDays(395)->toDateString())
            ->orderBy('expense_date')->get();
        $alerts = $this->buildAlerts($workspaceId, $businessId, $expenses,
            now()->subDays(30)->toDateString(), now()->subDay()->toDateString(),
            now()->subDays(60)->toDateString(), now()->subDays(31)->toDateString());
        foreach ($alerts as $alert) if ($alert['id'] === $alertKey) return $alert;

        return null;
    }

    private function normalize(string $value): string
    {
        return mb_strtolower(preg_replace('/[^\pL\pN]+/u', ' ', trim($value)) ?? trim($value));
    }

    private function sumMoney(array $values): string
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

    private function scope(Request $request, string $businessId, WorkspaceBusinessAccess $access, F7ExpenseLeakBusinessObject $bo): array
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $userId = (string) $request->user()->id;
        abort_unless($access->allows($workspaceId, $userId, (string) $membership->role_key, $businessId), 404);
        abort_unless($bo->activeBusiness($workspaceId, $businessId), 404);
        return [$workspaceId, $userId];
    }
}
