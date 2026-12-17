<?php
namespace App\BusinessObjects\Tables;
use App\Repositories\TableRepository;
use Illuminate\Support\Collection;
abstract class AbstractTableBusinessObject {
 public function __construct(protected readonly TableRepository $repository) {}
 public function transaction(callable $callback): mixed { return $this->repository->transaction($callback); }
 public function list(array $scope,int $limit=500): Collection { return $this->repository->list($scope,$limit); }
 public function find(array $scope,array $identity): ?object { return $this->repository->find($scope,$identity); }
 public function create(array $attributes): bool { return $this->repository->insert($attributes); }
 public function update(array $scope,array $identity,array $attributes): int { return $this->repository->update($scope,$identity,$attributes); }
 public function delete(array $scope,array $identity): int { return $this->repository->delete($scope,$identity); }
 public function query(array $scope,array $filters=[],array $orders=[],int $limit=500): Collection { return $this->repository->query($scope,$filters,$orders,$limit); }
 public function upsert(array $identity,array $values): int { return $this->repository->upsert($identity,$values); }
}