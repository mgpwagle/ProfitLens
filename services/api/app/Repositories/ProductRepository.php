<?php
namespace App\Repositories;
final class ProductRepository extends QueryRepository {
 protected function table(): string { return 'products'; }
}