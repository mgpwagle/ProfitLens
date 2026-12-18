<?php

namespace App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class BusinessPartyRepository
{
    private const TABLES = ['supplier' => 'suppliers', 'customer' => 'customers'];
    private const COLUMNS = ['supplier' => 'supplier_code', 'customer' => 'customer_code'];

    public function transaction(callable $callback): mixed
    {
        return DB::transaction($callback);
    }

    public function activeBusinessExists(string $workspaceId, string $businessId): bool
    {
        return DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists();
    }

    public function list(string $kind, string $workspaceId, string $businessId): Collection
    {
        $table = self::TABLES[$kind];
        $column = self::COLUMNS[$kind];

        return DB::table($table)->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('status', 'ACTIVE')
            ->orderBy('display_name')->limit(500)->get()
            ->map(fn ($row) => (object) [
                'id' => $row->id,
                'display_name' => $row->display_name,
                'status' => $row->status,
                'code' => $row->{$column},
            ]);
    }

    public function codeExists(string $kind, string $workspaceId, string $businessId, string $code): bool
    {
        return DB::table(self::TABLES[$kind])->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where(self::COLUMNS[$kind], $code)->exists();
    }

    public function create(string $kind, array $attributes): void
    {
        DB::table(self::TABLES[$kind])->insert($attributes);
    }
}
