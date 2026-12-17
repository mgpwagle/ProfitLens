<?php
namespace Tests\Unit;
use App\BusinessObjects\ArchitectureMap;
use App\BusinessObjects\FeatureBusinessObjectRegistry;
use App\BusinessObjects\TableBusinessObjectRegistry;
use Tests\TestCase;
class BusinessObjectArchitectureTest extends TestCase {
 public function test_each_registered_table_has_one_loadable_table_bo_and_repository(): void {
  foreach(TableBusinessObjectRegistry::tables() as $table) {
   $name=str_replace(' ','',ucwords(str_replace('_',' ',$table)));
   $this->assertTrue(class_exists('App\\BusinessObjects\\Tables\\'.$name.'TableBusinessObject'),"Missing Table BO: {$table}");
   $this->assertTrue(class_exists('App\\Repositories\\'.$name.'Repository'),"Missing repository: {$table}");
  }
 }
 public function test_each_feature_has_a_feature_bo_and_declared_tables_are_registered(): void {
  $registry=app(FeatureBusinessObjectRegistry::class);
  foreach(FeatureBusinessObjectRegistry::features() as $feature) {
   $bo=$registry->get($feature); $this->assertNotEmpty($bo->tableNames());
   $this->assertTrue(method_exists($bo,'listTable')); $this->assertTrue(method_exists($bo,'findTable'));
   foreach($bo->tableNames() as $table) $this->assertContains($table,TableBusinessObjectRegistry::tables());
  }
 }
 public function test_feature_ownership_map_matches_registered_feature_bos(): void {
  $registry=app(FeatureBusinessObjectRegistry::class);
  foreach(ArchitectureMap::featureTables() as $feature=>$tables) $this->assertSame($tables,$registry->get($feature)->tableNames());
 }
}
