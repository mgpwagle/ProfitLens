<?php
namespace App\Repositories;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
/** Fixed-table persistence base; never assumes a universal id/workspace_id schema. */
abstract class TableRepository {
 abstract protected function table(): string;
 protected function scoped(array $scope): Builder {
  if($scope===[]) throw new InvalidArgumentException('An explicit table scope is required.');
  foreach(array_keys($scope) as $column) if(!is_string($column)||!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/',$column)) throw new InvalidArgumentException('Invalid scope column.');
  return DB::table($this->table())->where($scope);
 }
 public function list(array $scope,int $limit=500): Collection { return $this->scoped($scope)->limit(max(1,min($limit,2000)))->get(); }
 public function find(array $scope,array $identity): ?object { if($identity===[]) throw new InvalidArgumentException('A table-specific identity is required.'); return $this->scoped($scope)->where($identity)->first(); }
 public function insert(array $attributes): bool { if($attributes===[]) throw new InvalidArgumentException('Insert attributes are required.'); return DB::table($this->table())->insert($attributes); }
 public function update(array $scope,array $identity,array $attributes): int {
  if($identity===[]||$attributes===[]) throw new InvalidArgumentException('Identity and update attributes are required.');
  foreach(array_keys($scope) as $key) unset($attributes[$key]); foreach(array_keys($identity) as $key) unset($attributes[$key]);
  return $attributes===[]?0:$this->scoped($scope)->where($identity)->update($attributes);
 }
 public function delete(array $scope,array $identity): int { if($identity===[]) throw new InvalidArgumentException('A table-specific identity is required.'); return $this->scoped($scope)->where($identity)->delete(); }
}
