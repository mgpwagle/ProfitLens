<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FeatureSchemaCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_f3_f4_f5_and_feature_catalogue_tables_are_created_by_migrations(): void
    {
        foreach ([
            'feature_catalogue',
            'f3_customer_segments',
            'f3_customer_segment_memberships',
            'f3_customer_activity_events',
            'f3_retention_cohorts',
            'f3_customer_identity_reviews',
            'f3_customer_identity_merge_items',
            'f4_financial_accounts',
            'f4_cash_transactions',
            'f4_bank_statement_imports',
            'f4_bank_statement_lines',
            'f4_reconciliation_matches',
            'f4_cash_flow_forecasts',
            'f5_staff_profiles',
            'f5_staff_shifts',
            'f5_staff_performance_events',
            'f5_staff_targets',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), 'Missing migrated table: '.$table);
        }

        $this->assertTrue(Schema::hasColumn('business_payments', 'financial_account_id'));
        $this->assertTrue(Schema::hasColumn('f4_financial_accounts', 'opening_balance'));
        $this->assertTrue(Schema::hasColumn('business_transactions', 'due_date'));
        $this->assertTrue(Schema::hasColumn('f4_cash_transactions', 'transfer_group_id'));
        $this->assertTrue(Schema::hasColumn('f4_cash_transactions', 'category'));
        $this->assertTrue(Schema::hasColumn('f4_cash_transactions', 'reversal_of_cash_transaction_id'));
        $this->assertTrue(Schema::hasColumn('customers', 'merged_into_customer_id'));
    }

    public function test_database_seeder_is_idempotent_and_does_not_grant_workspace_entitlements(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(10, DB::table('feature_catalogue')->count());
        $this->assertDatabaseHas('feature_catalogue', [
            'feature_key' => 'customer_retention_analysis',
            'available' => true,
        ]);
        $this->assertDatabaseHas('feature_catalogue', [
            'feature_key' => 'cash_flow_analysis',
            'available' => true,
        ]);
        $this->assertDatabaseHas('feature_catalogue', [
            'feature_key' => 'employee_productivity_analysis',
            'available' => true,
        ]);
        $this->assertSame(0, DB::table('workspace_feature_entitlements')->count());
    }
}
