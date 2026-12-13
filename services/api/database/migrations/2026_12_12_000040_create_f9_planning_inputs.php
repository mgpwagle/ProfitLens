<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('f9_planning_items', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->string('name', 180);
            $table->string('sku', 100)->nullable();
            $table->string('base_unit', 32);
            $table->decimal('conversion_to_base', 20, 6)->default(1);
            $table->string('external_product_reference', 160)->nullable();
            $table->boolean('active')->default(true);
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f9_item_scope_id');
            $table->unique(['workspace_id', 'business_id', 'sku'], 'uq_f9_item_sku');
            $table->index(['workspace_id', 'business_id', 'active'], 'ix_f9_item_active');
            $table->foreign(['workspace_id', 'business_id'], 'fk_f9_item_business')->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('created_by_user_id')->references('id')->on('users');
        });

        Schema::create('f9_demand_observations', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('planning_item_id', 36);
            $table->decimal('quantity_base', 20, 6);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('source_type', 24)->default('MANUAL');
            $table->string('source_reference', 160)->nullable();
            $table->dateTime('observed_at', 6);
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f9_demand_scope_id');
            $table->unique(['workspace_id', 'business_id', 'source_type', 'source_reference'], 'uq_f9_demand_source');
            $table->index(['workspace_id', 'business_id', 'planning_item_id', 'period_start'], 'ix_f9_demand_period');
            $table->foreign(['workspace_id', 'business_id', 'planning_item_id'], 'fk_f9_demand_item')->references(['workspace_id', 'business_id', 'id'])->on('f9_planning_items');
            $table->foreign('created_by_user_id')->references('id')->on('users');
        });

        Schema::create('f9_stock_snapshots', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('planning_item_id', 36);
            $table->string('location_reference', 120)->default('DEFAULT');
            $table->decimal('on_hand_base', 20, 6);
            $table->decimal('reserved_base', 20, 6)->default(0);
            $table->decimal('blocked_base', 20, 6)->default(0);
            $table->dateTime('counted_at', 6);
            $table->string('source_type', 24)->default('MANUAL');
            $table->string('source_reference', 160)->nullable();
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->index(['workspace_id', 'business_id', 'planning_item_id', 'location_reference', 'counted_at'], 'ix_f9_stock_latest');
            $table->foreign(['workspace_id', 'business_id', 'planning_item_id'], 'fk_f9_stock_item')->references(['workspace_id', 'business_id', 'id'])->on('f9_planning_items');
            $table->foreign('created_by_user_id')->references('id')->on('users');
        });

        Schema::create('f9_inbound_supplies', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('planning_item_id', 36);
            $table->string('supplier_name', 180)->nullable();
            $table->string('supplier_reference', 160)->nullable();
            $table->decimal('quantity_base', 20, 6);
            $table->string('supply_status', 20);
            $table->date('expected_at')->nullable();
            $table->string('source_type', 24)->default('MANUAL');
            $table->string('source_reference', 160)->nullable();
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->index(['workspace_id', 'business_id', 'planning_item_id', 'supply_status', 'expected_at'], 'ix_f9_inbound_status');
            $table->foreign(['workspace_id', 'business_id', 'planning_item_id'], 'fk_f9_inbound_item')->references(['workspace_id', 'business_id', 'id'])->on('f9_planning_items');
            $table->foreign('created_by_user_id')->references('id')->on('users');
        });

        Schema::create('f9_supplier_constraints', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('planning_item_id', 36);
            $table->string('supplier_name', 180);
            $table->unsignedInteger('lead_time_days')->nullable();
            $table->decimal('minimum_order_base', 20, 6)->nullable();
            $table->decimal('order_multiple_base', 20, 6)->nullable();
            $table->boolean('confirmed')->default(false);
            $table->date('valid_until')->nullable();
            $table->string('source_type', 24)->default('MANUAL');
            $table->string('source_reference', 160)->nullable();
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->index(['workspace_id', 'business_id', 'planning_item_id', 'confirmed'], 'ix_f9_supplier_confirmed');
            $table->foreign(['workspace_id', 'business_id', 'planning_item_id'], 'fk_f9_supplier_item')->references(['workspace_id', 'business_id', 'id'])->on('f9_planning_items');
            $table->foreign('created_by_user_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f9_supplier_constraints');
        Schema::dropIfExists('f9_inbound_supplies');
        Schema::dropIfExists('f9_stock_snapshots');
        Schema::dropIfExists('f9_demand_observations');
        Schema::dropIfExists('f9_planning_items');
    }
};
