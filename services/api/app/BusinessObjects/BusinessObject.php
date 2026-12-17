<?php
namespace App\BusinessObjects;
use App\Repositories\Contracts\Repository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
/** Use-case boundary: controllers call BOs; BOs delegate persistence to repositories. */
abstract class BusinessObject {
 public function __construct(protected readonly Repository $repository) {}
 public function get(string $id,string $workspaceId): ?object { return $this->repository->find($id,$workspaceId); }
 public function list(string $workspaceId,int $perPage=50): LengthAwarePaginator { return $this->repository->paginate($workspaceId,$perPage); }
}