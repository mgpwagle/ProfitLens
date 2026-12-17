<?php
namespace App\BusinessObjects;
use App\Repositories\ProductRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
final class ProductBusinessObject extends BusinessObject {
 public function __construct(ProductRepository $repository) { parent::__construct($repository); }
 public function listForWorkspace(string $workspaceId,int $perPage=50): LengthAwarePaginator { return $this->list($workspaceId,$perPage); }
 public function getForWorkspace(string $productId,string $workspaceId): ?object { return $this->get($productId,$workspaceId); }
}