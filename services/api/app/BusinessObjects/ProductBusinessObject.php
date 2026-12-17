<?php
namespace App\BusinessObjects;

use App\BusinessObjects\Tables\ProductsTableBusinessObject;
use Illuminate\Support\Collection;

/** Product catalogue feature BO; all product persistence goes through its table BO. */
final class ProductBusinessObject
{
    public function __construct(private readonly ProductsTableBusinessObject $products) {}

    public function listForWorkspace(string $workspaceId, int $perPage = 50): Collection
    {
        return $this->products->list(['workspace_id' => $workspaceId], $perPage);
    }

    public function getForWorkspace(string $productId, string $workspaceId): ?object
    {
        return $this->products->find(['workspace_id' => $workspaceId], ['id' => $productId]);
    }

    public function listForBusiness(string $workspaceId, string $businessId): Collection
    {
        return $this->products->list(['workspace_id' => $workspaceId, 'business_id' => $businessId]);
    }

    public function create(array $attributes): bool
    {
        return $this->products->create($attributes);
    }

    public function update(string $productId, string $workspaceId, array $attributes): int
    {
        return $this->products->update(['workspace_id' => $workspaceId], ['id' => $productId], $attributes);
    }
}
