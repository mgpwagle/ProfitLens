<?php
namespace App\BusinessObjects;
use App\BusinessObjects\Tables\AbstractTableBusinessObject;
use InvalidArgumentException;
/** Feature BO may coordinate only its explicitly declared canonical table BOs. */
abstract class AbstractFeatureBusinessObject {
 public function __construct(private readonly TableBusinessObjectRegistry $tables) {}
 abstract protected function ownedTables(): array;
 protected function table(string $name): AbstractTableBusinessObject {
  if(!in_array($name,$this->ownedTables(),true)) throw new InvalidArgumentException('Feature BO cannot access undeclared table: '.$name);
  return $this->tables->get($name);
 }
 public function tableNames(): array { return $this->ownedTables(); }
}
