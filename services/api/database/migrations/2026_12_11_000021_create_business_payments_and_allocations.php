<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_payments', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->string('payment_type', 32);
            $table->string('counterparty_name', 200);
            $table->char('counterparty_fingerprint', 64);
            $table->decimal('amount', 20, 2);
            $table->decimal('allocated_amount', 20, 2)->default(0);
            $table->decimal('unallocated_amount', 20, 2);
            $table->char('currency', 3);
            $table->string('payment_method', 32)->nullable();
            $table->string('reference', 100)->nullable();
            $table->date('payment_date');
            $table->string('status', 20)->default('POSTED');
            $table->char('idempotency_key', 36);
            $table->char('created_by_user_id', 36);
            $table->char('reversed_by_user_id', 36)->nullable();
            $table->dateTime('reversed_at', 6)->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_business_payments_workspace_id');
            $table->unique(['workspace_id', 'idempotency_key'], 'uq_business_payment_idempotency');
            $table->index(['workspace_id', 'business_id', 'payment_type', 'payment_date'], 'ix_business_payments_period');
            $table->index(['workspace_id', 'business_id', 'counterparty_fingerprint', 'status'], 'ix_business_payments_party');
            $table->foreign(['workspace_id', 'business_id'], 'fk_business_payments_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('created_by_user_id', 'fk_business_payments_creator')->references('id')->on('users');
            $table->foreign('reversed_by_user_id', 'fk_business_payments_revoker')->references('id')->on('users');
        });

        Schema::create('business_payment_allocations', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('payment_id', 36)->nullable();
            $table->char('sales_return_id', 36)->nullable();
            $table->char('invoice_transaction_id', 36);
            $table->string('allocation_type', 24);
            $table->decimal('amount', 20, 2);
            $table->string('status', 20)->default('POSTED');
            $table->char('idempotency_key', 36);
            $table->char('created_by_user_id', 36);
            $table->char('reversed_by_user_id', 36)->nullable();
            $table->dateTime('reversed_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_payment_allocations_workspace_id');
            $table->unique(['workspace_id', 'idempotency_key'], 'uq_payment_allocation_idempotency');
            $table->index(['workspace_id', 'business_id', 'invoice_transaction_id', 'status'], 'ix_payment_allocation_invoice');
            $table->foreign(['workspace_id', 'business_id'], 'fk_payment_allocations_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'payment_id'], 'fk_payment_allocations_payment')
                ->references(['workspace_id', 'id'])->on('business_payments');
            $table->foreign(['workspace_id', 'sales_return_id'], 'fk_payment_allocations_credit_note')
                ->references(['workspace_id', 'id'])->on('sales_returns');
            $table->foreign('invoice_transaction_id', 'fk_payment_allocations_invoice')
                ->references('id')->on('business_transactions');
            $table->foreign('created_by_user_id', 'fk_payment_allocations_creator')->references('id')->on('users');
            $table->foreign('reversed_by_user_id', 'fk_payment_allocations_revoker')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_payment_allocations');
        Schema::dropIfExists('business_payments');
    }
};
