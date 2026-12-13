<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('f9_recommendation_snapshots', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('planning_item_id', 36);
            $table->string('formula_version', 40);
            $table->string('readiness_status', 24);
            $table->decimal('suggested_quantity', 20, 6)->nullable();
            $table->json('snapshot_payload');
            $table->char('generated_by_user_id', 36);
            $table->dateTime('generated_at', 6);
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f9_snapshot_scope_id');
            $table->index(['workspace_id', 'business_id', 'planning_item_id', 'generated_at'], 'ix_f9_snapshot_history');
            $table->foreign(['workspace_id', 'business_id', 'planning_item_id'], 'fk_f9_snapshot_item')->references(['workspace_id', 'business_id', 'id'])->on('f9_planning_items');
            $table->foreign('generated_by_user_id')->references('id')->on('users');
        });

        Schema::create('f9_owner_decisions', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('planning_item_id', 36);
            $table->char('recommendation_snapshot_id', 36);
            $table->string('decision_type', 32);
            $table->decimal('decision_quantity', 20, 6)->nullable();
            $table->string('reason', 500)->nullable();
            $table->char('actor_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->index(['workspace_id', 'business_id', 'planning_item_id', 'created_at'], 'ix_f9_decision_history');
            $table->foreign(['workspace_id', 'business_id', 'planning_item_id'], 'fk_f9_decision_item')->references(['workspace_id', 'business_id', 'id'])->on('f9_planning_items');
            $table->foreign(['workspace_id', 'business_id', 'recommendation_snapshot_id'], 'fk_f9_decision_snapshot')->references(['workspace_id', 'business_id', 'id'])->on('f9_recommendation_snapshots');
            $table->foreign('actor_user_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f9_owner_decisions');
        Schema::dropIfExists('f9_recommendation_snapshots');
    }
};
