<?php
namespace App\BusinessObjects;
use App\Repositories\ProductRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
final class ProductBusinessObject extends BusinessObject {
 public function __construct(private readonly ProductRepository $productRepository) { parent::__construct($productRepository); }
 public function listForWorkspace(string $workspaceId,int $perPage=50): LengthAwarePaginator { return $this->list($workspaceId,$perPage); }
 public function getForWorkspace(string $productId,string $workspaceId): ?object { return $this->get($productId,$workspaceId); }
 public function listForBusiness(string $workspaceId,string $businessId): Collection { return $this->productRepository->listForBusiness($workspaceId,$businessId); }
}
