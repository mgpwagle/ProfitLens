<?php

namespace App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class F7ExpenseLeakRepository
{
    public function activeBusiness(string $workspaceId, string $businessId): bool
    {
        return DB::table('businesses')
            ->where('workspace_id', $workspaceId)
            ->where('id', $businessId)
            ->where('status', 'ACTIVE')
            ->exists();
    }

    public function expenses(string $workspaceId, string $businessId, int $limit = 2000): Collection
    {
        return DB::table('f7_expenses')
            ->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)
            ->orderBy('expense_date')
            ->limit(max(1, min($limit, 2000)))
            ->get();
    }

    public function expense(string $workspaceId, string $businessId, string $expenseId, ?string $status = null): ?object
    {
        $query = DB::table('f7_expenses')
            ->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)
            ->where('id', $expenseId);
        if ($status !== null) $query->where('status', $status);
        return $query->first();
    }

    public function createExpense(array $attributes): void
    {
        DB::table('f7_expenses')->insert($attributes);
    }

    public function createExpenses(array $rows): void
    {
        if ($rows === []) return;
        DB::transaction(function () use ($rows): void {
            foreach (array_chunk($rows, 100) as $chunk) DB::table('f7_expenses')->insert($chunk);
        });
    }

    public function updateExpense(string $workspaceId, string $businessId, string $expenseId, array $values, ?string $expectedStatus = null): int
    {
        $query = DB::table('f7_expenses')
            ->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)
            ->where('id', $expenseId);
        if ($expectedStatus !== null) $query->where('status', $expectedStatus);
        return $query->update($values);
    }

    public function actions(string $workspaceId, string $businessId): Collection
    {
        return DB::table('f7_expense_alert_actions')
            ->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)
            ->orderByDesc('updated_at')
            ->limit(2000)
            ->get();
    }

    public function saveAction(string $workspaceId, string $businessId, string $alertKey, array $values): void
    {
        DB::transaction(function () use ($workspaceId, $businessId, $alertKey, $values): void {
            $query = DB::table('f7_expense_alert_actions')
                ->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)
                ->where('alert_key', $alertKey);
            $existing = $query->lockForUpdate()->first();
            if ($existing !== null) {
                $query->update($values);
                return;
            }
            DB::table('f7_expense_alert_actions')->insert($values + [
                'id' => (string) Str::uuid(),
                'workspace_id' => $workspaceId,
                'business_id' => $businessId,
                'alert_key' => $alertKey,
                'created_at' => now(),
            ]);
        });
    }
}
