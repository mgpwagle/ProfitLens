<?php

namespace App\BusinessObjects\Features;

use App\BusinessObjects\AbstractFeatureBusinessObject;
use App\BusinessObjects\TableBusinessObjectRegistry;
use App\Repositories\ProductProfitabilityRepository;
use Illuminate\Support\Collection;

final class F6ProductProfitabilityBusinessObject extends AbstractFeatureBusinessObject
{
    public function __construct(TableBusinessObjectRegistry $tables, private readonly ProductProfitabilityRepository $repository)
    {
        parent::__construct($tables);
    }
    protected function ownedTables(): array
    {
        return ['businesses','products','product_categories','business_transactions','business_transaction_lines','inventory_movements','sales_fulfilments','sales_fulfilment_lines','sales_returns','sales_return_lines'];
    }
    public function activeBusiness(string $workspaceId,string $businessId): bool { return $this->repository->activeBusiness($workspaceId,$businessId); }
    public function fulfilmentLines(string $workspaceId,string $businessId,string $from,string $to): Collection { return $this->repository->fulfilmentLines($workspaceId,$businessId,$from,$to); }
    public function returnLines(string $workspaceId,string $businessId,array $fulfilmentLineIds): Collection { return $this->repository->returnLines($workspaceId,$businessId,$fulfilmentLineIds); }
}
