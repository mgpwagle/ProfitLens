<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('f1_observations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('business_id');
            $table->string('event_type', 24);
            $table->string('product_name', 200)->nullable();
            $table->string('supplier_name', 200)->nullable();
            $table->decimal('quantity', 18, 4)->nullable();
            $table->decimal('unit_cost', 18, 4)->nullable();
            $table->decimal('unit_price', 18, 4)->nullable();
            $table->decimal('amount', 18, 2)->nullable();
            $table->char('currency', 3)->default('INR');
            $table->date('occurred_on');
            $table->string('reference', 120)->nullable();
            $table->string('source_type', 16)->default('MANUAL');
            $table->text('notes')->nullable();
            $table->uuid('created_by_user_id');
            $table->timestamps();
            $table->index(['workspace_id', 'business_id', 'occurred_on'], 'f1_obs_business_date_idx');
            $table->index(['workspace_id', 'business_id', 'event_type', 'product_name'], 'f1_obs_product_type_idx');
        });

        Schema::create('f1_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('business_id');
            $table->json('custom_thresholds')->nullable();
            $table->unsignedSmallInteger('minimum_samples')->default(3);
            $table->uuid('updated_by_user_id')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'business_id'], 'f1_settings_business_uq');
        });

        Schema::create('f1_alert_actions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('business_id');
            $table->string('alert_key', 80);
            $table->string('action', 24);
            $table->uuid('assigned_to_user_id')->nullable();
            $table->text('reason')->nullable();
            $table->text('note')->nullable();
            $table->uuid('acted_by_user_id');
            $table->timestamps();
            $table->unique(['workspace_id', 'business_id', 'alert_key'], 'f1_alert_action_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f1_alert_actions');
        Schema::dropIfExists('f1_settings');
        Schema::dropIfExists('f1_observations');
    }
};
