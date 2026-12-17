<?php

namespace App\BusinessObjects;

use App\BusinessObjects\Tables\ProductTableBusinessObject;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Feature BO for product catalogue use cases. */
final class ProductBusinessObject
{
    public function __construct(private readonly ProductTableBusinessObject $products) {}

    public function listForWorkspace(string $workspaceId, int $perPage = 50): LengthAwarePaginator
    {
        return $this->products->listForWorkspace($workspaceId, $perPage);
    }

    public function getForWorkspace(string $productId, string $workspaceId): ?object
    {
        return $this->products->find($productId, $workspaceId);
    }

    public function listForBusiness(string $workspaceId, string $businessId): Collection
    {
        return $this->products->listForBusiness($workspaceId, $businessId);
    }

    public function create(array $attributes): object
    {
        return $this->products->create($attributes);
    }

    public function update(string $productId, string $workspaceId, array $attributes): ?object
    {
        return $this->products->update($productId, $workspaceId, $attributes);
    }
}
