<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('f1_observations', function (Blueprint $table): void {
            $table->foreign(['workspace_id', 'business_id'], 'f1_obs_business_fk')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('created_by_user_id', 'f1_obs_creator_fk')->references('id')->on('users');
        });

        Schema::table('f1_settings', function (Blueprint $table): void {
            $table->foreign(['workspace_id', 'business_id'], 'f1_settings_business_fk')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('updated_by_user_id', 'f1_settings_updater_fk')->references('id')->on('users');
        });

        Schema::table('f1_alert_actions', function (Blueprint $table): void {
            $table->foreign(['workspace_id', 'business_id'], 'f1_actions_business_fk')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('assigned_to_user_id', 'f1_actions_assignee_fk')->references('id')->on('users');
            $table->foreign('acted_by_user_id', 'f1_actions_actor_fk')->references('id')->on('users');
        });

        Schema::create('f1_alert_action_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('workspace_id');
            $table->uuid('business_id');
            $table->string('alert_key', 80);
            $table->string('action', 24);
            $table->uuid('assigned_to_user_id')->nullable();
            $table->text('reason')->nullable();
            $table->text('note')->nullable();
            $table->uuid('acted_by_user_id');
            $table->dateTime('created_at', 6);
            $table->index(['workspace_id', 'business_id', 'alert_key', 'created_at'], 'f1_action_events_history_idx');
            $table->foreign(['workspace_id', 'business_id'], 'f1_action_events_business_fk')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('assigned_to_user_id', 'f1_action_events_assignee_fk')->references('id')->on('users');
            $table->foreign('acted_by_user_id', 'f1_action_events_actor_fk')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f1_alert_action_events');
        Schema::table('f1_alert_actions', function (Blueprint $table): void {
            $table->dropForeign('f1_actions_business_fk');
            $table->dropForeign('f1_actions_assignee_fk');
            $table->dropForeign('f1_actions_actor_fk');
        });
        Schema::table('f1_settings', function (Blueprint $table): void {
            $table->dropForeign('f1_settings_business_fk');
            $table->dropForeign('f1_settings_updater_fk');
        });
        Schema::table('f1_observations', function (Blueprint $table): void {
            $table->dropForeign('f1_obs_business_fk');
            $table->dropForeign('f1_obs_creator_fk');
        });
    }
};
