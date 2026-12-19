<?php
namespace Tests\Unit;
use App\BusinessObjects\ArchitectureMap;
use App\BusinessObjects\Features\IdentityBusinessObject;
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
   $source=file_get_contents($path);
   $this->assertIsString($source);
   $this->assertStringNotContainsString('DB::',$source,basename($path).' must delegate persistence.');
   $this->assertStringNotContainsString('Schema::',$source,basename($path).' must delegate schema access.');
   $this->assertStringNotContainsString('Rule::unique',$source,basename($path).' must delegate uniqueness rules.');
   $this->assertStringNotContainsString('->query(',$source,basename($path).' must delegate query construction.');
  }
 }


 public function test_domain_business_objects_do_not_depend_on_http_or_persistence_infrastructure(): void {
  $root=app_path('BusinessObjects');
  $iterator=new \\RecursiveIteratorIterator(new \\RecursiveDirectoryIterator($root, \\FilesystemIterator::SKIP_DOTS));
  $forbidden=[
   'HTTP Request' => '/(?:use|new)\\s+Illuminate\\\\Http\\\\Request|\\\\Illuminate\\\\Http\\\\Request/',
   'HTTP controller inheritance' => '/extends\\s+(?:\\\\?App\\\\Http\\\\Controllers\\\\Controller|Controller)\\b/',
   'HTTP response generation' => '/\\bresponse\\s*\\(/',
   'HTTP abort handling' => '/\\babort\\s*\\(/',
   'database facade' => '/\\bDB\\s*::/',
   'schema facade' => '/\\bSchema\\s*::/',
   'Eloquent model dependency' => '/Illuminate\\\\Database\\\\Eloquent\\\\Model/',
   'query builder dependency' => '/(?:Illuminate\\\\Database\\\\(?:Query\\\\Builder|Eloquent\\\\Builder)|::query\\s*\\()/',
  ];
  foreach($iterator as $file) {
   if(!$file->isFile() || $file->getExtension()!=='php') continue;
   $path=$file->getPathname();
   // Table BOs are persistence adapters by design; they are not domain BOs.
   if(str_contains($path, DIRECTORY_SEPARATOR.'Tables'.DIRECTORY_SEPARATOR)) continue;
   $source=file_get_contents($path);
   $this->assertIsString($source);
   foreach($forbidden as $label=>$pattern) {
    $this->assertDoesNotMatchRegularExpression($pattern,$source,basename($path).' contains forbidden '.$label.' dependency.');
   }
  }
 }

}
