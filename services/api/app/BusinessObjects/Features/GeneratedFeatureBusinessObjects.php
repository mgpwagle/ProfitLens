<?php
namespace App\BusinessObjects\Features;
use App\BusinessObjects\AbstractFeatureBusinessObject;
/** One dedicated feature BO per product feature. */
final class F1ProfitLeakageBusinessObject extends AbstractFeatureBusinessObject { protected function ownedTables(): array { return ["f1_observations","f1_settings","f1_alert_actions","f1_alert_action_events"]; } }
final class F2SupplierPriceIntelligenceBusinessObject extends AbstractFeatureBusinessObject { protected function ownedTables(): array { return ["supplier_product_prices","supplier_price_reviews","products","suppliers","units","product_unit_conversions"]; } }
final class F3CustomerRetentionBusinessObject extends AbstractFeatureBusinessObject { protected function ownedTables(): array { return ["customers","f3_customer_segments","f3_customer_segment_memberships","f3_customer_activity_events","f3_retention_cohorts"]; } }
final class F4CashFlowBusinessObject extends AbstractFeatureBusinessObject { protected function ownedTables(): array { return ["f4_financial_accounts","f4_cash_transactions","f4_bank_statement_imports","f4_bank_statement_lines","f4_reconciliation_matches","business_payments","business_payment_allocations"]; } }
final class F5EmployeeProductivityBusinessObject extends AbstractFeatureBusinessObject { protected function ownedTables(): array { return ["f5_staff_profiles","f5_staff_shifts","f5_staff_performance_events","f5_staff_targets"]; } }
final class F6ProductProfitabilityBusinessObject extends AbstractFeatureBusinessObject { protected function ownedTables(): array { return ["products","business_transactions","business_transaction_lines","inventory_movements","sales_fulfilments","sales_fulfilment_lines"]; } }
final class F7ExpenseLeakBusinessObject extends AbstractFeatureBusinessObject { protected function ownedTables(): array { return ["f7_expenses","f7_expense_alert_actions"]; } }
final class F8ComplaintAnalysisBusinessObject extends AbstractFeatureBusinessObject { protected function ownedTables(): array { return ["f8_complaint_cases","f8_complaint_case_events"]; } }
final class F9SmartPurchasingBusinessObject extends AbstractFeatureBusinessObject { protected function ownedTables(): array { return ["f9_planning_items","f9_demand_observations","f9_stock_snapshots","f9_inbound_supplies","f9_supplier_constraints","f9_recommendation_snapshots","f9_owner_decisions","f9_planning_settings"]; } }
final class F10DecisionAssistantBusinessObject extends AbstractFeatureBusinessObject { protected function ownedTables(): array { return ["f10_conversations","f10_messages","f10_feedback","f10_action_proposals","f10_usage_events"]; } }
