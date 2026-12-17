<?php

namespace Database\\Seeders;

use Illuminate\\Database\\Seeder;
use Illuminate\\Support\\Facades\\DB;

class FeatureCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $features = [
            ['profit_leakage_detector', 'Profit Leakage Detector', 'Detect margin erosion, pricing anomalies, discounts, returns, wastage and stock adjustments.'],
            ['supplier_price_intelligence', 'Supplier Intelligence', 'Compare supplier prices, price history and purchasing conditions.'],
            ['customer_retention_analysis', 'Customer Retention', 'Analyze customer cohorts, repeat purchases, retention, segments and customer activity.'],
            ['cash_flow_analysis', 'Cash Flow Intelligence', 'Track cash and bank accounts, receipts, payments, cashbook entries and statement reconciliation.'],
            ['employee_productivity_analysis', 'Employee Productivity', 'Track staff profiles, shifts, attendance, measurable activity and targets.'],
            ['product_profitability_analysis', 'Product Profitability', 'Analyze product revenue, costs, gross margin and profitability.'],
            ['expense_leak_detector', 'Expense Leak Detector', 'Identify duplicate, unusual, recurring and increasing expenses.'],
            ['customer_complaint_analysis', 'Customer Complaint Analysis', 'Classify, prioritize and track customer complaints and resolutions.'],
            ['smart_purchasing_assistant', 'Smart Purchasing Assistant', 'Recommend purchasing quantities from demand, stock, inbound supply and supplier constraints.'],
            ['ai_business_decision_assistant', 'AI Business Decision Assistant', 'Answer grounded business questions and manage owner-approved decision proposals.'],
        ];

        foreach ($features as [$key, $name, $description]) {
            DB::table('feature_catalogue')->updateOrInsert(
                ['feature_key' => $key],
                [
                    'display_name' => $name,
                    'description' => $description,
                    'available' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }
}
