<?php
namespace App\BusinessObjects;
/** Feature-to-table ownership; shared tables retain one canonical Table BO. */
final class ArchitectureMap {
 public static function featureTables(): array { return {
    "F1": [
        "f1_observations",
        "f1_settings",
        "f1_alert_actions"
    ],
    "F2": [
        "supplier_product_prices",
        "supplier_price_reviews",
        "products",
        "suppliers",
        "units",
        "product_unit_conversions"
    ],
    "F3": [
        "customers",
        "f3_customer_segments",
        "f3_customer_segment_memberships",
        "f3_customer_activity_events",
        "f3_retention_cohorts"
    ],
    "F4": [
        "f4_financial_accounts",
        "f4_cash_transactions",
        "f4_bank_statement_imports",
        "f4_bank_statement_lines",
        "f4_reconciliation_matches",
        "business_payments",
        "business_payment_allocations"
    ],
    "F5": [
        "f5_staff_profiles",
        "f5_staff_shifts",
        "f5_staff_performance_events",
        "f5_staff_targets"
    ],
    "F6": [
        "products",
        "business_transactions",
        "business_transaction_lines",
        "inventory_movements",
        "sales_fulfilments",
        "sales_fulfilment_lines"
    ],
    "F7": [
        "f7_expenses",
        "f7_expense_alert_actions"
    ],
    "F8": [
        "f8_complaint_cases",
        "f8_complaint_case_events"
    ],
    "F9": [
        "f9_planning_items",
        "f9_demand_observations",
        "f9_stock_snapshots",
        "f9_inbound_supplies",
        "f9_supplier_constraints",
        "f9_recommendation_snapshots",
        "f9_owner_decisions",
        "f9_planning_settings"
    ],
    "F10": [
        "f10_conversations",
        "f10_messages",
        "f10_feedback",
        "f10_action_proposals",
        "f10_usage_events"
    ]
}; }
}
