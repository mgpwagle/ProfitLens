<?php
namespace App\Repositories\Contracts;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
interface Repository {
 public function find(string $id,string $workspaceId): ?object;
 public function paginate(string $workspaceId,int $perPage=50): LengthAwarePaginator;
 public function create(array $attributes): object;
 public function update(string $id,string $workspaceId,array $attributes): ?object;
}