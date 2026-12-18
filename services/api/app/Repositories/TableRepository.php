<?php

namespace App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

abstract class TableRepository
{
    abstract protected function table(): string;

    /** @return list<string> */
    private function requiredTenantColumns(): array
    {
        $columns = [];
        $metadata = collect(Schema::getColumns($this->table()))->keyBy('name');
        foreach (['workspace_id', 'business_id'] as $column) {
            if (! $metadata->has($column)) {
                continue;
            }

            // Some workspace-owned resources (for example, shared file uploads)
            // intentionally allow a NULL business_id. Workspace scope still
            // isolates those rows; requiring a business for them breaks valid
            // workspace-level operations.
            if ($column === 'business_id' && (bool) ($metadata[$column]['nullable'] ?? false)) {
                continue;
            }

            $columns[] = $column;
        }

        return $columns;
    }

    private function assertTenantScope(array $scope, string $operation): void
    {
        foreach ($this->requiredTenantColumns() as $column) {
            // Workspace-level access/catalogue reads intentionally span businesses.
            if ($column === 'business_id' && $operation === 'read') {
                continue;
            }

            if (! array_key_exists($column, $scope) || $scope[$column] === null || $scope[$column] === '') {
                throw new InvalidArgumentException(
                    "The {$operation} operation on [{$this->table()}] requires [{$column}] tenant scope."
                );
            }
        }
    }

    private function assertTenantValues(array $values, array $scope, string $operation): void
    {
        $this->assertTenantScope($scope, $operation);

        foreach ($this->requiredTenantColumns() as $column) {
            if (array_key_exists($column, $values) && (string) $values[$column] !== (string) $scope[$column]) {
                throw new InvalidArgumentException(
                    "The {$operation} operation cannot change tenant key [{$column}] on [{$this->table()}]."
                );
            }
        }
    }

    private function mergeTenantIdentity(array $scope, array $identity): array
    {
        foreach ($this->requiredTenantColumns() as $column) {
            if (array_key_exists($column, $scope) && array_key_exists($column, $identity)
                && (string) $scope[$column] !== (string) $identity[$column]) {
                throw new InvalidArgumentException("Conflicting tenant identity [{$column}] for [{$this->table()}].");
            }

            if (! array_key_exists($column, $scope) && array_key_exists($column, $identity)) {
                $scope[$column] = $identity[$column];
            }
        }

        return $scope;
    }

    protected function scoped(array $scope, string $operation = 'read'): Builder
    {
        if ($scope === []) {
            throw new InvalidArgumentException('An explicit table scope is required.');
        }

        foreach (array_keys($scope) as $column) {
            if (! is_string($column) || ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)) {
                throw new InvalidArgumentException('Invalid scope column.');
            }
        }

        $this->assertTenantScope($scope, $operation);

        return DB::table($this->table())->where($scope);
    }

    public function transaction(callable $callback): mixed
    {
        return DB::transaction($callback);
    }

    public function list(array $scope, int $limit = 500): Collection
    {
        return $this->scoped($scope)->limit(max(1, min($limit, 2000)))->get();
    }

    public function find(array $scope, array $identity): ?object
    {
        if ($identity === []) {
            throw new InvalidArgumentException('A table-specific identity is required.');
        }

        return $this->scoped($scope)->where($identity)->first();
    }

    public function insert(array $attributes): bool
    {
        if ($attributes === []) {
            throw new InvalidArgumentException('Insert attributes are required.');
        }

        $this->assertTenantScope($attributes, 'insert');

        return DB::table($this->table())->insert($attributes);
    }

    public function update(array $scope, array $identity, array $attributes): int
    {
        if ($identity === [] || $attributes === []) {
            throw new InvalidArgumentException('Identity and update attributes are required.');
        }

        $tenantScope = $this->mergeTenantIdentity($scope, $identity);
        $this->assertTenantValues($attributes, $tenantScope, 'update');

        foreach ($this->requiredTenantColumns() as $key) {
            unset($attributes[$key]);
        }

        if (array_key_exists('id', $identity)) {
            unset($attributes['id']);
        }

        return $attributes === [] ? 0 : $this->scoped($tenantScope, 'update')->where($identity)->update($attributes);
    }

    public function delete(array $scope, array $identity): int
    {
        if ($identity === []) {
            throw new InvalidArgumentException('A table-specific identity is required.');
        }

        $tenantScope = $this->mergeTenantIdentity($scope, $identity);

        return $this->scoped($tenantScope, 'delete')->where($identity)->delete();
    }

    public function query(array $scope, array $filters = [], array $orders = [], int $limit = 500): Collection
    {
        $query = $this->scoped($scope);

        foreach ($filters as $filter) {
            if (! is_array($filter) || count($filter) !== 3) {
                throw new InvalidArgumentException('Filters must be [column, operator, value].');
            }

            [$column, $operator, $value] = $filter;
            if (! is_string($column)
                || ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)
                || ! in_array(strtolower((string) $operator), ['=', '!=', '<>', '>', '>=', '<', '<=', 'like'], true)) {
                throw new InvalidArgumentException('Invalid filter.');
            }

            $query->where($column, $operator, $value);
        }

        foreach ($orders as $order) {
            if (! is_array($order) || count($order) !== 2) {
                throw new InvalidArgumentException('Orders must be [column, direction].');
            }

            [$column, $direction] = $order;
            if (! is_string($column)
                || ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)
                || ! in_array(strtolower((string) $direction), ['asc', 'desc'], true)) {
                throw new InvalidArgumentException('Invalid order clause.');
            }

            $query->orderBy($column, $direction);
        }

        return $query->limit(max(1, min($limit, 2000)))->get();
    }

    public function upsert(array $identity, array $values): int
    {
        if ($identity === [] || $values === []) {
            throw new InvalidArgumentException('Upsert identity and values are required.');
        }

        $this->assertTenantScope($identity, 'upsert');
        $this->assertTenantValues($values, $identity, 'upsert');

        return DB::table($this->table())->updateOrInsert($identity, $values) ? 1 : 0;
    }
}
