<?php
namespace App\Repositories;
use App\Repositories\Contracts\Repository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
/** Fixed-table, workspace-scoped persistence adapter. */
abstract class QueryRepository implements Repository {
 abstract protected function table(): string;
 protected function query(string $workspaceId): Builder {
  if ($workspaceId==='') throw new InvalidArgumentException('A workspace scope is required.');
  return DB::table($this->table())->where('workspace_id',$workspaceId);
 }
 public function find(string $id,string $workspaceId): ?object { return $this->query($workspaceId)->where('id',$id)->first(); }
 public function paginate(string $workspaceId,int $perPage=50): LengthAwarePaginator { return $this->query($workspaceId)->orderBy('id')->paginate(max(1,min($perPage,200))); }
 public function create(array $attributes): object {
  if (empty($attributes['workspace_id']) || empty($attributes['id'])) throw new InvalidArgumentException('id and workspace_id are required.');
  DB::table($this->table())->insert($attributes);
  return $this->query((string)$attributes['workspace_id'])->where('id',(string)$attributes['id'])->firstOrFail();
 }
 public function update(string $id,string $workspaceId,array $attributes): ?object {
  unset($attributes['id'],$attributes['workspace_id'],$attributes['created_at']);
  $this->query($workspaceId)->where('id',$id)->update($attributes);
  return $this->find($id,$workspaceId);
 }
}