<?php
namespace App\BusinessObjects;
/** Feature-to-table ownership map; shared tables use a single canonical Table BO. */
final class ArchitectureMap
{
    public static function featureTables(): array
    {
        return [
'F1' => ['f1_observations', 'f1_settings', 'f1_alert_actions', 'f1_alert_action_events'],
            'F2' => ['supplier_product_prices', 'supplier_price_reviews', 'products', 'suppliers', 'units', 'product_unit_conversions', 'businesses', 'workspace_business_access', 'workspace_memberships'],
            'F3' => ['customers', 'business_transactions', 'sales_returns', 'businesses', 'workspace_business_access', 'workspace_memberships', 'f3_customer_segments', 'f3_customer_segment_memberships', 'f3_customer_activity_events', 'f3_retention_cohorts', 'f3_customer_identity_reviews', 'f3_customer_identity_merge_items'],
            'F4' => ['f4_financial_accounts', 'f4_cash_transactions', 'f4_bank_statement_imports', 'f4_bank_statement_lines', 'f4_reconciliation_matches', 'f4_cash_flow_forecasts', 'business_transactions', 'business_payments', 'business_payment_allocations'],
            'F5' => ['f5_staff_profiles', 'f5_staff_shifts', 'f5_staff_performance_events', 'f5_staff_targets'],
            'F6' => ['businesses', 'products', 'product_categories', 'business_transactions', 'business_transaction_lines', 'inventory_movements', 'sales_fulfilments', 'sales_fulfilment_lines', 'sales_returns', 'sales_return_lines'],
            'F7' => ['businesses', 'f7_expenses', 'f7_expense_alert_actions'],
            'F8' => ['f8_complaint_cases', 'f8_complaint_case_events', 'businesses', 'workspace_business_access'],
            'F9' => ['businesses', 'f9_planning_items', 'f9_demand_observations', 'f9_stock_snapshots', 'f9_inbound_supplies', 'f9_supplier_constraints', 'f9_recommendation_snapshots', 'f9_owner_decisions', 'f9_planning_settings'],
            'F10' => ['f10_conversations', 'f10_messages', 'f10_feedback', 'f10_action_proposals', 'f10_usage_events'],
        ];
    }
}
