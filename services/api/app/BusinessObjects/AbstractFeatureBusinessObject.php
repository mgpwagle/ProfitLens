<?php
namespace App\BusinessObjects;
use App\BusinessObjects\Tables\AbstractTableBusinessObject;
use Illuminate\Support\Collection;
use InvalidArgumentException;
/** Feature BO coordinates its declared table BOs; it never touches repositories or DB. */
abstract class AbstractFeatureBusinessObject {
 public function __construct(private readonly TableBusinessObjectRegistry $tables) {}
 abstract protected function ownedTables(): array;
 protected function table(string $name): AbstractTableBusinessObject {
  if(!in_array($name,$this->ownedTables(),true)) throw new InvalidArgumentException('Feature BO cannot access undeclared table: '.$name);
  return $this->tables->get($name);
 }
 public function tableNames(): array { return $this->ownedTables(); }
 public function listTable(string $name,array $scope,int $limit=500): Collection { return $this->table($name)->list($scope,$limit); }
 public function findTable(string $name,array $scope,array $identity): ?object { return $this->table($name)->find($scope,$identity); }
 public function createTableRow(string $name,array $attributes): bool { return $this->table($name)->create($attributes); }
 public function updateTableRow(string $name,array $scope,array $identity,array $attributes): int { return $this->table($name)->update($scope,$identity,$attributes); }
 public function deleteTableRow(string $name,array $scope,array $identity): int { return $this->table($name)->delete($scope,$identity); }
 public function queryTable(string $name,array $scope,array $filters=[],array $orders=[],int $limit=500): Collection { return $this->table($name)->query($scope,$filters,$orders,$limit); }
 public function upsertTableRow(string $name,array $identity,array $values): int { if(!in_array($name,$this->ownedTables(),true)) throw new InvalidArgumentException('Feature BO cannot access undeclared table: '.$name); return $this->table($name)->upsert($identity,$values); }
}
