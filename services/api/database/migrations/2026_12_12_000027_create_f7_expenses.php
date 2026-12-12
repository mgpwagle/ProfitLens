<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('f7_expenses', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->string('vendor_name', 200)->nullable();
            $table->string('vendor_normalized', 200)->nullable();
            $table->string('category', 80)->default('OTHER');
            $table->string('description', 500)->nullable();
            $table->date('expense_date');
            $table->decimal('amount', 18, 2);
            $table->char('currency', 3);
            $table->string('reference', 120)->nullable();
            $table->string('status', 16)->default('POSTED');
            $table->string('source_type', 24)->default('MANUAL');
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f7_expenses_scope_id');
            $table->index(['workspace_id', 'business_id', 'expense_date', 'status'], 'ix_f7_expenses_period');
            $table->index(['workspace_id', 'business_id', 'vendor_normalized', 'amount'], 'ix_f7_expenses_duplicate');
            $table->foreign(['workspace_id', 'business_id'], 'fk_f7_expenses_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('created_by_user_id', 'fk_f7_expenses_creator')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f7_expenses');
    }
};
