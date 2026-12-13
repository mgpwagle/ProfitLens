<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('f9_planning_settings', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->unsignedSmallInteger('review_period_days')->default(7);
            $table->decimal('safety_stock_base', 20, 6)->default(0);
            $table->unsignedSmallInteger('demand_lookback_days')->default(30);
            $table->unsignedSmallInteger('stale_demand_days')->default(7);
            $table->unsignedSmallInteger('stale_stock_days')->default(7);
            $table->char('updated_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['workspace_id', 'business_id'], 'uq_f9_settings_business');
            $table->foreign(['workspace_id', 'business_id'], 'fk_f9_settings_business')->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('updated_by_user_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f9_planning_settings');
    }
};
