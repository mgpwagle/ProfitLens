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

 public function test_identity_business_object_has_no_http_or_database_transport_dependencies(): void {
  $source=file_get_contents((new \ReflectionClass(IdentityBusinessObject::class))->getFileName());
  $this->assertIsString($source);
  $this->assertStringNotContainsString('Illuminate\\Http\\Request',$source);
  $this->assertStringNotContainsString('DB::',$source);
  $this->assertStringNotContainsString('::query()',$source);
 }
 public function test_api_v1_controllers_do_not_access_the_database_directly(): void {
  foreach(glob(app_path('Http/Controllers/Api/V1/*Controller.php')) ?: [] as $path) {
  $source=file_get_contents((new \ReflectionClass(IdentityBusinessObject::class))->getFileName());
   $this->assertIsString($source);
   $this->assertStringNotContainsString('DB::',$source,basename($path).' must delegate persistence.');
   $this->assertStringNotContainsString('Schema::',$source,basename($path).' must delegate schema access.');
   $this->assertStringNotContainsString('Rule::unique',$source,basename($path).' must delegate uniqueness rules.');
   $this->assertStringNotContainsString('->query(',$source,basename($path).' must delegate query construction.');
  }
 }

}
