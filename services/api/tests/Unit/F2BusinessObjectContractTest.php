<?php
namespace Tests\Unit;

use App\BusinessObjects\Features\F2SupplierPriceIntelligenceBusinessObject;
use App\BusinessObjects\Features\SupplierPriceBusinessObject;
use App\Domain\Exceptions\DomainRuleViolation;
use Tests\TestCase;

final class F2BusinessObjectContractTest extends TestCase
{
    public function test_all_f2_business_objects_expose_the_standard_seven_method_contract(): void
    {
        foreach ([SupplierPriceBusinessObject::class, F2SupplierPriceIntelligenceBusinessObject::class] as $class) {
            foreach (['validatePost', 'validatePut', 'validateDelete', 'get', 'post', 'put', 'delete'] as $method) {
                $this->assertTrue(method_exists($class, $method), $class.' is missing '.$method.'().');
            }
        }
    }

    public function test_supplier_price_observations_cannot_be_updated_or_deleted(): void
    {
        $bo = app(SupplierPriceBusinessObject::class);

        try {
            $bo->validatePut('observation-id', []);
            $this->fail('Confirmed observations must be immutable.');
        } catch (DomainRuleViolation $exception) {
            $this->assertSame('F2_OBSERVATION_IMMUTABLE', $exception->errorCode);
        }

        try {
            $bo->validateDelete('observation-id');
            $this->fail('Confirmed observations must be retained as evidence.');
        } catch (DomainRuleViolation $exception) {
            $this->assertSame('F2_OBSERVATION_IMMUTABLE', $exception->errorCode);
        }
    }

    public function test_supplier_price_review_post_validation_rejects_invalid_actions(): void
    {
        $bo = app(F2SupplierPriceIntelligenceBusinessObject::class);
        $this->expectException(DomainRuleViolation::class);
        $bo->validatePost([
            'workspace_id' => '00000000-0000-4000-8000-000000000001',
            'business_id' => '00000000-0000-4000-8000-000000000002',
            'user_id' => '00000000-0000-4000-8000-000000000003',
            'review_key' => 'PRICE_INCREASE:00000000-0000-4000-8000-000000000004:00000000-0000-4000-8000-000000000005:TAX_EXCLUSIVE',
            'product_id' => '00000000-0000-4000-8000-000000000004',
            'supplier_id' => '00000000-0000-4000-8000-000000000005',
            'action' => 'INVALID',
        ]);
    }
    public function test_f2_intelligence_bo_is_domain_only_and_uses_its_dedicated_repository(): void
    {
        $bo = file_get_contents((new \ReflectionClass(F2SupplierPriceIntelligenceBusinessObject::class))->getFileName());
        $repository = file_get_contents((new \ReflectionClass(\App\Repositories\SupplierPriceIntelligenceRepository::class))->getFileName());
        $this->assertIsString($bo);
        $this->assertIsString($repository);
        foreach (['DB::','Schema::','queryTable(','findTable(','TableBusinessObjectRegistry','AuditLogger'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $bo);
        }
        $this->assertMatchesRegularExpression('/where\(\s*[\'\"]workspace_id[\'\"]\s*,\s*\$workspace\s*\)/', $repository);
        $this->assertMatchesRegularExpression('/where\(\s*[\'\"]business_id[\'\"]\s*,\s*\$business\s*\)/', $repository);
        $this->assertStringContainsString('lockForUpdate()', $repository);
        $this->assertStringContainsString('DB::transaction', $repository);
    }

}
