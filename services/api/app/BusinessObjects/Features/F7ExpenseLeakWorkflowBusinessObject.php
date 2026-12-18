<?php

namespace App\BusinessObjects\Features;

use App\Http\Controllers\Controller;

use App\Http\Controllers\Controller;
use App\BusinessObjects\Features\F7ExpenseLeakBusinessObject;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class F7ExpenseLeakWorkflowBusinessObject extends Controller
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
        $totalsByCurrency = $currencyGroups->map(fn ($items) => $bo->sumMoney($items->pluck('amount')->all()))->all();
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

    public function store(Request $request, string $businessId, WorkspaceBusinessAccess $access, F7ExpenseLeakBusinessObject $bo)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access, $bo);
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
            'vendor_normalized' => filled($data['vendor_name'] ?? null) ? $bo->normalize($data['vendor_name']) : null,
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
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access, $bo);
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

        $rowsToCreate = [];
        $ids = [];
        foreach ($rows as $row) {
            $id = (string) Str::uuid();
            $ids[] = $id;
            $rowsToCreate[] = [
                'id' => $id, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                'vendor_name' => filled($row['vendor_name'] ?? null) ? trim($row['vendor_name']) : null,
                'vendor_normalized' => filled($row['vendor_name'] ?? null) ? $bo->normalize($row['vendor_name']) : null,
                'category' => $row['category'], 'description' => $row['description'] ?? null,
                'expense_date' => $row['expense_date'], 'amount' => $row['amount'],
                'currency' => strtoupper($row['currency']), 'reference' => $row['reference'] ?? null,
                'status' => 'POSTED', 'source_type' => 'CSV', 'created_by_user_id' => $userId,
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        $bo->createExpenses($rowsToCreate);
        $audit->record('f7.expenses.csv_imported', $workspaceId, $userId, [
            'business_id' => $businessId, 'count' => count($ids), 'expense_ids' => $ids,
        ]);
        return response()->json(['data' => ['imported_count' => count($ids), 'expense_ids' => $ids]], 201);
    }

    public function dashboard(Request $request, string $businessId, WorkspaceBusinessAccess $access, F7ExpenseLeakBusinessObject $bo)
    {
        [$workspaceId] = $this->scope($request, $businessId, $access, $bo);
        $end = now()->subDay()->toDateString();
        $start = now()->subDays(30)->toDateString();
        $previousStart = now()->subDays(60)->toDateString();
        $previousEnd = now()->subDays(31)->toDateString();
        $expenses = $bo->expenses($workspaceId, $businessId)
            ->filter(fn ($expense) => $expense->status === 'POSTED'
                && $expense->expense_date >= now()->subDays(395)->toDateString()
                && $expense->expense_date <= $end)
            ->sortBy('expense_date')->values();
        $alerts = $bo->buildAlerts($workspaceId, $businessId, $expenses, $start, $end, $previousStart, $previousEnd);
        $actions = $bo->actions($workspaceId, $businessId)->keyBy('alert_key');
        foreach ($alerts as &$alert) {
            $action = $actions->get($alert['id']);
            $alert['workflow_status'] = $action->action ?? 'OPEN';
            $alert['owner_note'] = $action->owner_note ?? null;
            $alert['action_updated_at'] = $action->updated_at ?? null;
        }
        unset($alert);

        $recent = $expenses->where('expense_date', '>=', $start)->values();
        $recentByCurrency = $recent->groupBy('currency');
        $recentTotals = $recentByCurrency->map(fn ($items) => $bo->sumMoney($items->pluck('amount')->all()))->all();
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

    public function alertAction(Request $request, string $businessId, string $alertKey, WorkspaceBusinessAccess $access, AuditLogger $audit, F7ExpenseLeakBusinessObject $bo)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access, $bo);
        $alert = $bo->findAlert($workspaceId, $businessId, $alertKey);
        abort_if($alert === null, 404, 'Expense alert not found.');
        $data = $request->validate([
            'action' => ['required', 'in:ACKNOWLEDGED,DISMISSED,CONFIRMED_DUPLICATE'],
            'owner_note' => ['nullable', 'string', 'max:500'],
        ]);
        abort_if($data['action'] === 'DISMISSED' && ! filled($data['owner_note'] ?? null), 422,
            'A reason is required when dismissing an expense alert.');
        $now = now();
        $bo->saveAction($workspaceId, $businessId, $alertKey, [
            'action' => $data['action'], 'owner_note' => $data['owner_note'] ?? null,
            'acted_by_user_id' => $userId, 'updated_at' => $now,
        ]);
        $audit->record('f7.expense_alert.'.$data['action'], $workspaceId, $userId, [
            'business_id' => $businessId, 'alert_key' => $alertKey, 'alert_type' => $alert['type'],
        ]);

        return response()->json(['data' => ['alert_id' => $alertKey, 'workflow_status' => $data['action'], 'owner_note' => $data['owner_note'] ?? null]]);
    }

    public function post(Request $request, string $businessId, string $expenseId, WorkspaceBusinessAccess $access, AuditLogger $audit, F7ExpenseLeakBusinessObject $bo)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access, $bo);
        $expense = $bo->expense($workspaceId, $businessId, $expenseId);
        abort_if($expense === null, 404);
        if ($expense->status === 'POSTED') return response()->json(['data' => $this->formatExpense($expense)]);
        abort_unless($expense->status === 'DRAFT', 409, 'Only draft expenses can be posted.');
        $bo->updateExpense($workspaceId, $businessId, $expenseId, ['status' => 'POSTED', 'updated_at' => now()], 'DRAFT');
        $audit->record('f7.expense.posted', $workspaceId, $userId, [
            'business_id' => $businessId, 'expense_id' => $expenseId,
        ]);
        return response()->json(['data' => $this->formatExpense($bo->expense($workspaceId, $businessId, $expenseId))]);
    }

    public function reverse(Request $request, string $businessId, string $expenseId, WorkspaceBusinessAccess $access, AuditLogger $audit, F7ExpenseLeakBusinessObject $bo)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access, $bo);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $expense = $bo->expense($workspaceId, $businessId, $expenseId);
        abort_if($expense === null, 404);
        if ($expense->status === 'REVERSED') return response()->json(['data' => $this->formatExpense($expense)]);
        abort_unless($expense->status === 'POSTED', 409, 'Only posted expenses can be reversed.');
        $bo->updateExpense($workspaceId, $businessId, $expenseId, [
                'status' => 'REVERSED', 'reversed_at' => now(),
                'reversed_by_user_id' => $userId, 'reversal_reason' => $data['reason'],
                'updated_at' => now(),
            ], 'POSTED');
        $audit->record('f7.expense.reversed', $workspaceId, $userId, [
            'business_id' => $businessId, 'expense_id' => $expenseId, 'reason' => $data['reason'],
            'amount' => $expense->amount, 'currency' => $expense->currency,
        ]);
        return response()->json(['data' => $this->formatExpense($bo->expense($workspaceId, $businessId, $expenseId))]);
    }

    public function correct(Request $request, string $businessId, string $expenseId, WorkspaceBusinessAccess $access, AuditLogger $audit, F7ExpenseLeakBusinessObject $bo)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access, $bo);
        $expense = $bo->expense($workspaceId, $businessId, $expenseId, 'POSTED');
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
            $updates['vendor_normalized'] = filled($data['vendor_name']) ? $bo->normalize($data['vendor_name']) : null;
        }
        if (isset($updates['currency'])) $updates['currency'] = strtoupper($updates['currency']);
        $updates['updated_at'] = now();
        $bo->updateExpense($workspaceId, $businessId, $expenseId, $updates);
        $audit->record('f7.expense.corrected', $workspaceId, $userId, [
            'business_id' => $businessId, 'expense_id' => $expenseId,
            'changed_fields' => array_keys($data), 'before' => $before, 'after' => ['category' => $data['category']],
        ]);

        return response()->json(['data' => $this->formatExpense(
            $bo->expense($workspaceId, $businessId, $expenseId)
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
