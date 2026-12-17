<?php
namespace App\Repositories;

use Illuminate\Support\Collection;

final class ProductRepository extends QueryRepository
{
    protected function table(): string { return 'products'; }

    public function listForBusiness(string $workspaceId, string $businessId): Collection
    {
        if ($businessId === '') {
            throw new \InvalidArgumentException('A business scope is required.');
        }

        return $this->query($workspaceId)
            ->where('business_id', $businessId)
            ->orderBy('name')
            ->get();
    }
}