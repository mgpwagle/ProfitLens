<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('f4_cash_flow_forecasts', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('account_id', 36)->nullable();
            $table->string('direction', 8);
            $table->decimal('amount', 20, 2);
            $table->char('currency', 3);
            $table->date('expected_date');
            $table->string('category', 80);
            $table->string('description', 500)->nullable();
            $table->decimal('confidence', 5, 2)->default(100);
            $table->string('status', 20)->default('OPEN');
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f4_forecast_scope_id');
            $table->index(['workspace_id', 'business_id', 'expected_date', 'status'], 'ix_f4_forecast_period');
            $table->foreign(['workspace_id', 'business_id'], 'fk_f4_forecast_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'business_id', 'account_id'], 'fk_f4_forecast_account')
                ->references(['workspace_id', 'business_id', 'id'])->on('f4_financial_accounts');
            $table->foreign('created_by_user_id', 'fk_f4_forecast_creator')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f4_cash_flow_forecasts');
    }
};