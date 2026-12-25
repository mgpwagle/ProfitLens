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
   if($feature==='F1') {
    $this->assertInstanceOf(\App\BusinessObjects\Features\F1ProfitLeakageBusinessObject::class,$bo);
    $this->assertTrue(class_exists(\App\Repositories\F1ProfitLeakageRepository::class));
    $this->assertFalse(method_exists($bo,'listTable'));
    $this->assertFalse(method_exists($bo,'findTable'));
   } elseif($feature==='F2') {
    $this->assertInstanceOf(\App\BusinessObjects\Features\F2SupplierPriceIntelligenceBusinessObject::class,$bo);
    $this->assertTrue(class_exists(\App\Repositories\SupplierPriceIntelligenceRepository::class));
    $this->assertFalse(method_exists($bo,'listTable'));
    $this->assertFalse(method_exists($bo,'findTable'));
   } elseif($feature==='F3') {
    $this->assertInstanceOf(\App\BusinessObjects\Features\F3CustomerRetentionBusinessObject::class,$bo);
    $this->assertTrue(class_exists(\App\Repositories\F3CustomerRetentionRepository::class));
    $this->assertFalse(method_exists($bo,'listTable'));
    $this->assertFalse(method_exists($bo,'findTable'));
    $source=file_get_contents((new \\ReflectionClass(\\App\\BusinessObjects\\Features\\F3CustomerRetentionBusinessObject::class))->getFileName());
    $this->assertStringNotContainsString('DB::',$source);
    $this->assertStringNotContainsString('Illuminate'.chr(92).'Http'.chr(92).'Request',$source);
   } else {
    $this->assertTrue(method_exists($bo,'listTable')); $this->assertTrue(method_exists($bo,'findTable'));
   }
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
 public function test_f1_feature_bo_uses_dedicated_repository_and_contains_no_persistence_code(): void {
  $bo=file_get_contents((new \ReflectionClass(\App\BusinessObjects\Features\F1ProfitLeakageBusinessObject::class))->getFileName());
  $repository=file_get_contents((new \ReflectionClass(\App\Repositories\F1ProfitLeakageRepository::class))->getFileName());
  $this->assertIsString($bo); $this->assertIsString($repository);
  $forbidden=['DB::','Schema::','queryTable(','findTable(','TableBusinessObjectRegistry','Illuminate'.chr(92).'Http'.chr(92).'Request'];
  foreach($forbidden as $needle) $this->assertStringNotContainsString($needle,$bo);
  $this->assertStringContainsString("DB::table('f1_observations')",$repository);
  $this->assertStringContainsString('where(\'workspace_id\',$workspace)',$repository);
  $this->assertStringContainsString('lockForUpdate()',$repository);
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
  $iterator=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
  $backslash=chr(92);
  $forbidden=[
   'HTTP Request' => ['needle'=>'Illuminate'.$backslash.'Http'.$backslash.'Request'],
   'HTTP controller dependency' => ['needle'=>'App'.$backslash.'Http'.$backslash.'Controllers'.$backslash.'Controller'],
   'Eloquent model dependency' => ['needle'=>'Illuminate'.$backslash.'Database'.$backslash.'Eloquent'.$backslash.'Model'],
   'query builder dependency' => ['regex'=>'/::query\\s*\\(/'],
   'HTTP response generation' => ['regex'=>'/\\bresponse\\s*\\(/'],
   'HTTP abort handling' => ['regex'=>'/\\babort\\s*\\(/'],
   'database facade' => ['regex'=>'/\\bDB\\s*::/'],
   'schema facade' => ['regex'=>'/\\bSchema\\s*::/'],
  ];
  $violations=[];
  foreach($iterator as $file) {
   if(!$file->isFile() || $file->getExtension()!=='php') continue;
   $path=$file->getPathname();
   if(str_contains($path, DIRECTORY_SEPARATOR.'Tables'.DIRECTORY_SEPARATOR)) continue;
   $source=file_get_contents($path);
   $this->assertIsString($source);
   foreach($forbidden as $label=>$rule) {
    $found=isset($rule['needle']) ? str_contains($source,$rule['needle']) : preg_match($rule['regex'],$source)===1;
    if($found) $violations[]=str_replace($root.DIRECTORY_SEPARATOR,'',$path).' contains forbidden '.$label.' dependency';
   }
  }
  $this->assertSame([], $violations, "Business object architecture violations:\\n".implode("\\n",$violations));
 }

}
