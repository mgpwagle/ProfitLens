<?php

namespace App\BusinessObjects\Tables;

use App\Repositories\ProductRepository;
use Illuminate\Support\Collection;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Table BO for the products table. This is the only BO allowed to call
 * ProductRepository; feature BOs must call this class instead.
 */
final class ProductTableBusinessObject
{
    public function __construct(private readonly ProductRepository $repository) {}

    public function listForWorkspace(string $workspaceId, int $perPage = 50): LengthAwarePaginator
    {
        return $this->repository->paginate($workspaceId, $perPage);
    }

    public function find(string $productId, string $workspaceId): ?object
    {
        return $this->repository->find($productId, $workspaceId);
    }

    public function listForBusiness(string $workspaceId, string $businessId): Collection
    {
        return $this->repository->listForBusiness($workspaceId, $businessId);
    }

    public function create(array $attributes): object
    {
        return $this->repository->create($attributes);
    }

    public function update(string $productId, string $workspaceId, array $attributes): ?object
    {
        return $this->repository->update($productId, $workspaceId, $attributes);
    }
}
