<?php
namespace App\BusinessObjects\Features;
use App\BusinessObjects\AbstractFeatureBusinessObject;
/** One dedicated feature BO per product feature. */
final class F4CashFlowBusinessObject extends AbstractFeatureBusinessObject { protected function ownedTables(): array { return ["f4_financial_accounts","f4_cash_transactions","f4_bank_statement_imports","f4_bank_statement_lines","f4_reconciliation_matches","business_payments","business_payment_allocations"]; } }
final class F5EmployeeProductivityBusinessObject extends AbstractFeatureBusinessObject { protected function ownedTables(): array { return ["f5_staff_profiles","f5_staff_shifts","f5_staff_performance_events","f5_staff_targets"]; } }
