<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feature_catalogue', function (Blueprint $table): void {
            $table->string('feature_key', 80)->primary();
            $table->string('display_name', 120);
            $table->string('description', 500);
            $table->boolean('available')->default(true);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });

        // F3 — customer retention, cohorts, segments and activity history.
        Schema::create('f3_customer_segments', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->string('segment_key', 80);
            $table->string('name', 140);
            $table->text('description')->nullable();
            $table->json('criteria')->nullable();
            $table->boolean('is_system')->default(false);
            $table->boolean('active')->default(true);
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f3_segment_scope_id');
            $table->unique(['workspace_id', 'business_id', 'segment_key'], 'uq_f3_segment_key');
            $table->index(['workspace_id', 'business_id', 'active'], 'ix_f3_segment_active');
            $table->foreign(['workspace_id', 'business_id'], 'fk_f3_segment_business')->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('created_by_user_id', 'fk_f3_segment_creator')->references('id')->on('users');
        });

        Schema::create('f3_customer_segment_memberships', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('segment_id', 36);
            $table->char('customer_id', 36);
            $table->dateTime('entered_at', 6);
            $table->dateTime('exited_at', 6)->nullable();
            $table->string('assignment_source', 24)->default('RULE');
            $table->unique(['workspace_id', 'business_id', 'segment_id', 'customer_id'], 'uq_f3_segment_customer');
            $table->index(['workspace_id', 'business_id', 'customer_id', 'exited_at'], 'ix_f3_customer_segments');
            $table->foreign(['workspace_id', 'business_id', 'segment_id'], 'fk_f3_membership_segment')->references(['workspace_id', 'business_id', 'id'])->on('f3_customer_segments');
            $table->foreign(['workspace_id', 'customer_id'], 'fk_f3_membership_customer')->references(['workspace_id', 'id'])->on('customers');
        });

        Schema::create('f3_customer_activity_events', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('customer_id', 36)->nullable();
            $table->string('event_type', 32);
            $table->string('channel', 32)->nullable();
            $table->string('source_type', 24)->default('MANUAL');
            $table->string('source_reference', 160)->nullable();
            $table->dateTime('occurred_at', 6);
            $table->decimal('amount', 20, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->json('metadata')->nullable();
            $table->char('recorded_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'business_id', 'source_type', 'source_reference'], 'uq_f3_activity_source');
            $table->index(['workspace_id', 'business_id', 'customer_id', 'occurred_at'], 'ix_f3_customer_activity');
            $table->foreign(['workspace_id', 'business_id'], 'fk_f3_activity_business')->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'customer_id'], 'fk_f3_activity_customer')->references(['workspace_id', 'id'])->on('customers');
            $table->foreign('recorded_by_user_id', 'fk_f3_activity_recorder')->references('id')->on('users');
        });

        Schema::create('f3_retention_cohorts', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->date('cohort_start');
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedInteger('cohort_size');
            $table->unsignedInteger('retained_customers');
            $table->unsignedInteger('repeat_customers')->default(0);
            $table->decimal('revenue', 20, 2)->default(0);
            $table->char('currency', 3);
            $table->dateTime('calculated_at', 6);
            $table->unique(['workspace_id', 'business_id', 'cohort_start', 'period_start', 'period_end', 'currency'], 'uq_f3_retention_period');
            $table->index(['workspace_id', 'business_id', 'period_start'], 'ix_f3_retention_period');
            $table->foreign(['workspace_id', 'business_id'], 'fk_f3_retention_business')->references(['workspace_id', 'id'])->on('businesses');
        });

        // F5 — employee identity, shifts, measured activity and targets.
        Schema::create('f5_staff_profiles', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('user_id', 36)->nullable();
            $table->char('branch_id', 36)->nullable();
            $table->string('employee_code', 64);
            $table->string('display_name', 160);
            $table->string('job_title', 100)->nullable();
            $table->string('employment_type', 24)->default('FULL_TIME');
            $table->string('status', 20)->default('ACTIVE');
            $table->date('joined_on')->nullable();
            $table->date('left_on')->nullable();
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f5_staff_scope_id');
            $table->unique(['workspace_id', 'business_id', 'employee_code'], 'uq_f5_employee_code');
            $table->index(['workspace_id', 'business_id', 'branch_id', 'status'], 'ix_f5_staff_branch');
            $table->foreign(['workspace_id', 'business_id'], 'fk_f5_staff_business')->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'business_id', 'branch_id'], 'fk_f5_staff_branch')->references(['workspace_id', 'business_id', 'id'])->on('branches');
            $table->foreign('user_id', 'fk_f5_staff_user')->references('id')->on('users');
            $table->foreign('created_by_user_id', 'fk_f5_staff_creator')->references('id')->on('users');
        });

        Schema::create('f5_staff_shifts', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('staff_id', 36);
            $table->char('branch_id', 36)->nullable();
            $table->dateTime('scheduled_start', 6);
            $table->dateTime('scheduled_end', 6);
            $table->dateTime('actual_start', 6)->nullable();
            $table->dateTime('actual_end', 6)->nullable();
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->string('status', 20)->default('SCHEDULED');
            $table->string('source_type', 24)->default('MANUAL');
            $table->text('notes')->nullable();
            $table->char('recorded_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->index(['workspace_id', 'business_id', 'staff_id', 'scheduled_start'], 'ix_f5_shift_staff_period');
            $table->index(['workspace_id', 'business_id', 'branch_id', 'scheduled_start'], 'ix_f5_shift_branch_period');
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f5_shift_scope_id');
            $table->foreign(['workspace_id', 'business_id', 'staff_id'], 'fk_f5_shift_staff')->references(['workspace_id', 'business_id', 'id'])->on('f5_staff_profiles');
            $table->foreign(['workspace_id', 'business_id', 'branch_id'], 'fk_f5_shift_branch')->references(['workspace_id', 'business_id', 'id'])->on('branches');
            $table->foreign('recorded_by_user_id', 'fk_f5_shift_recorder')->references('id')->on('users');
        });

        Schema::create('f5_staff_performance_events', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('staff_id', 36);
            $table->char('shift_id', 36)->nullable();
            $table->string('metric_key', 48);
            $table->decimal('quantity', 20, 4)->default(1);
            $table->decimal('amount', 20, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('source_type', 24)->default('MANUAL');
            $table->string('source_reference', 160)->nullable();
            $table->dateTime('occurred_at', 6);
            $table->json('metadata')->nullable();
            $table->char('recorded_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'business_id', 'source_type', 'source_reference'], 'uq_f5_performance_source');
            $table->index(['workspace_id', 'business_id', 'staff_id', 'metric_key', 'occurred_at'], 'ix_f5_performance_period');
            $table->foreign(['workspace_id', 'business_id', 'staff_id'], 'fk_f5_event_staff')->references(['workspace_id', 'business_id', 'id'])->on('f5_staff_profiles');
            $table->foreign(['workspace_id', 'business_id', 'shift_id'], 'fk_f5_event_shift')->references(['workspace_id', 'business_id', 'id'])->on('f5_staff_shifts');
            $table->foreign('recorded_by_user_id', 'fk_f5_event_recorder')->references('id')->on('users');
        });

        Schema::create('f5_staff_targets', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('staff_id', 36)->nullable();
            $table->string('metric_key', 48);
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('target_quantity', 20, 4)->nullable();
            $table->decimal('target_amount', 20, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'business_id', 'staff_id', 'metric_key', 'period_start', 'period_end'], 'uq_f5_staff_target_period');
            $table->foreign(['workspace_id', 'business_id'], 'fk_f5_target_business')->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'business_id', 'staff_id'], 'fk_f5_target_staff')->references(['workspace_id', 'business_id', 'id'])->on('f5_staff_profiles');
            $table->foreign('created_by_user_id', 'fk_f5_target_creator')->references('id')->on('users');
        });

        // F4 — cash/bank accounts, immutable cashbook entries and statement reconciliation.
        Schema::create('f4_financial_accounts', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->string('account_code', 64);
            $table->string('account_name', 160);
            $table->string('account_type', 20); // CASH, BANK, WALLET, OTHER
            $table->char('currency', 3);
            $table->string('institution_name', 160)->nullable();
            $table->string('account_number_masked', 40)->nullable();
            $table->string('status', 20)->default('ACTIVE');
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f4_account_scope_id');
            $table->unique(['workspace_id', 'business_id', 'account_code'], 'uq_f4_account_code');
            $table->index(['workspace_id', 'business_id', 'account_type', 'status'], 'ix_f4_accounts_type');
            $table->foreign(['workspace_id', 'business_id'], 'fk_f4_account_business')->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('created_by_user_id', 'fk_f4_account_creator')->references('id')->on('users');
        });

        Schema::create('f4_cash_transactions', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('account_id', 36);
            $table->char('business_payment_id', 36)->nullable();
            $table->string('entry_type', 24); // RECEIPT, PAYMENT, TRANSFER_IN, TRANSFER_OUT, ADJUSTMENT
            $table->string('direction', 8); // IN or OUT
            $table->decimal('amount', 20, 2);
            $table->char('currency', 3);
            $table->date('transaction_date');
            $table->string('reference', 120)->nullable();
            $table->string('counterparty_name', 200)->nullable();
            $table->string('description', 500)->nullable();
            $table->string('status', 20)->default('POSTED');
            $table->char('idempotency_key', 36);
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_f4_cash_tx_scope_id');
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f4_cash_tx_business_scope');
            $table->unique(['workspace_id', 'idempotency_key'], 'uq_f4_cash_tx_idempotency');
            $table->index(['workspace_id', 'business_id', 'account_id', 'transaction_date'], 'ix_f4_cash_tx_period');
            $table->foreign(['workspace_id', 'business_id', 'account_id'], 'fk_f4_cash_tx_account')->references(['workspace_id', 'business_id', 'id'])->on('f4_financial_accounts');
            $table->foreign(['workspace_id', 'business_payment_id'], 'fk_f4_cash_tx_payment')->references(['workspace_id', 'id'])->on('business_payments');
            $table->foreign('created_by_user_id', 'fk_f4_cash_tx_creator')->references('id')->on('users');
        });

        Schema::create('f4_bank_statement_imports', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('account_id', 36);
            $table->string('source_file_name', 255)->nullable();
            $table->char('content_hash', 64);
            $table->date('statement_start');
            $table->date('statement_end');
            $table->decimal('opening_balance', 20, 2)->nullable();
            $table->decimal('closing_balance', 20, 2)->nullable();
            $table->char('currency', 3);
            $table->string('status', 20)->default('IMPORTED');
            $table->char('imported_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'business_id', 'content_hash'], 'uq_f4_statement_content');
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f4_statement_scope_id');
            $table->index(['workspace_id', 'business_id', 'account_id', 'statement_start'], 'ix_f4_statement_period');
            $table->foreign(['workspace_id', 'business_id', 'account_id'], 'fk_f4_statement_account')->references(['workspace_id', 'business_id', 'id'])->on('f4_financial_accounts');
            $table->foreign('imported_by_user_id', 'fk_f4_statement_importer')->references('id')->on('users');
        });

        Schema::create('f4_bank_statement_lines', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('statement_import_id', 36);
            $table->unsignedInteger('line_number');
            $table->date('posted_on');
            $table->string('bank_reference', 120)->nullable();
            $table->string('description', 500)->nullable();
            $table->decimal('debit_amount', 20, 2)->default(0);
            $table->decimal('credit_amount', 20, 2)->default(0);
            $table->decimal('running_balance', 20, 2)->nullable();
            $table->char('currency', 3);
            $table->string('match_status', 20)->default('UNMATCHED');
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'statement_import_id', 'line_number'], 'uq_f4_statement_line');
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f4_statement_line_scope_id');
            $table->index(['workspace_id', 'business_id', 'posted_on', 'match_status'], 'ix_f4_statement_unmatched');
            $table->foreign(['workspace_id', 'business_id', 'statement_import_id'], 'fk_f4_statement_line_import')->references(['workspace_id', 'business_id', 'id'])->on('f4_bank_statement_imports');
        });

        Schema::create('f4_reconciliation_matches', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('statement_line_id', 36);
            $table->char('cash_transaction_id', 36);
            $table->decimal('matched_amount', 20, 2);
            $table->string('status', 20)->default('MATCHED');
            $table->char('matched_by_user_id', 36);
            $table->dateTime('matched_at', 6);
            $table->dateTime('reversed_at', 6)->nullable();
            $table->char('reversed_by_user_id', 36)->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->unique(['workspace_id', 'statement_line_id', 'cash_transaction_id'], 'uq_f4_reconciliation_pair');
            $table->index(['workspace_id', 'business_id', 'status', 'matched_at'], 'ix_f4_reconciliation_status');
            $table->foreign(['workspace_id', 'business_id', 'statement_line_id'], 'fk_f4_match_statement_line')->references(['workspace_id', 'business_id', 'id'])->on('f4_bank_statement_lines');
            $table->foreign(['workspace_id', 'business_id', 'cash_transaction_id'], 'fk_f4_match_cash_tx')->references(['workspace_id', 'business_id', 'id'])->on('f4_cash_transactions');
            $table->foreign('matched_by_user_id', 'fk_f4_match_actor')->references('id')->on('users');
            $table->foreign('reversed_by_user_id', 'fk_f4_match_revoker')->references('id')->on('users');
        });

        Schema::table('business_payments', function (Blueprint $table): void {
            $table->char('financial_account_id', 36)->nullable()->after('business_id');
            $table->foreign(['workspace_id', 'business_id', 'financial_account_id'], 'fk_business_payment_financial_account')
                ->references(['workspace_id', 'business_id', 'id'])->on('f4_financial_accounts');
        });
    }

    public function down(): void
    {
        Schema::table('business_payments', function (Blueprint $table): void {
            $table->dropForeign('fk_business_payment_financial_account');
            $table->dropColumn('financial_account_id');
        });
        Schema::dropIfExists('f4_reconciliation_matches');
        Schema::dropIfExists('f4_bank_statement_lines');
        Schema::dropIfExists('f4_bank_statement_imports');
        Schema::dropIfExists('f4_cash_transactions');
        Schema::dropIfExists('f4_financial_accounts');
        Schema::dropIfExists('f5_staff_targets');
        Schema::dropIfExists('f5_staff_performance_events');
        Schema::dropIfExists('f5_staff_shifts');
        Schema::dropIfExists('f5_staff_profiles');
        Schema::dropIfExists('f3_retention_cohorts');
        Schema::dropIfExists('f3_customer_activity_events');
        Schema::dropIfExists('f3_customer_segment_memberships');
        Schema::dropIfExists('f3_customer_segments');
        Schema::dropIfExists('feature_catalogue');
    }
};
