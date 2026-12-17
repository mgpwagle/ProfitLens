<?php
namespace App\BusinessObjects;
use App\BusinessObjects\Features\F1ProfitLeakageBusinessObject;
use App\BusinessObjects\Features\F2SupplierPriceIntelligenceBusinessObject;
use App\BusinessObjects\Features\F3CustomerRetentionBusinessObject;
use App\BusinessObjects\Features\F4CashFlowBusinessObject;
use App\BusinessObjects\Features\F5EmployeeProductivityBusinessObject;
use App\BusinessObjects\Features\F6ProductProfitabilityBusinessObject;
use App\BusinessObjects\Features\F7ExpenseLeakBusinessObject;
use App\BusinessObjects\Features\F8ComplaintAnalysisBusinessObject;
use App\BusinessObjects\Features\F9SmartPurchasingBusinessObject;
use App\BusinessObjects\Features\F10DecisionAssistantBusinessObject;
final class FeatureBusinessObjectRegistry {
 private const MAP=[
  'F1' => F1ProfitLeakageBusinessObject::class,
  'F2' => F2SupplierPriceIntelligenceBusinessObject::class,
  'F3' => F3CustomerRetentionBusinessObject::class,
  'F4' => F4CashFlowBusinessObject::class,
  'F5' => F5EmployeeProductivityBusinessObject::class,
  'F6' => F6ProductProfitabilityBusinessObject::class,
  'F7' => F7ExpenseLeakBusinessObject::class,
  'F8' => F8ComplaintAnalysisBusinessObject::class,
  'F9' => F9SmartPurchasingBusinessObject::class,
  'F10' => F10DecisionAssistantBusinessObject::class,
 ];
 public function get(string $feature): AbstractFeatureBusinessObject {
  $class=self::MAP[strtoupper($feature)]??null;
  if($class===null) throw new \InvalidArgumentException("No Feature BO registered for [{$feature}].");
  return app($class);
 }
 public static function features(): array { return array_keys(self::MAP); }
}
