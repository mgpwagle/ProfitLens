<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('f8_complaint_cases', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->string('source_type', 24)->default('MANUAL');
            $table->string('source_reference', 160)->nullable();
            $table->dateTime('occurred_at', 6);
            $table->string('channel', 32)->default('OTHER');
            $table->text('original_text');
            $table->string('customer_reference', 160)->nullable();
            $table->string('product_reference', 160)->nullable();
            $table->string('issue_category', 48)->default('UNCLASSIFIED');
            $table->string('severity', 12)->default('MEDIUM');
            $table->string('status', 24)->default('NEW');
            $table->string('classification_label', 80)->nullable();
            $table->string('sentiment_label', 24)->nullable();
            $table->decimal('classification_confidence', 5, 4)->nullable();
            $table->string('classifier_version', 80)->nullable();
            $table->boolean('review_required')->default(true);
            $table->char('created_by_user_id', 36);
            $table->char('assigned_to_user_id', 36)->nullable();
            $table->dateTime('acknowledged_at', 6)->nullable();
            $table->dateTime('resolved_at', 6)->nullable();
            $table->dateTime('closed_at', 6)->nullable();
            $table->text('resolution_summary')->nullable();
            $table->text('owner_notes')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f8_case_scope_id');
            $table->unique(['workspace_id', 'business_id', 'source_type', 'source_reference'], 'uq_f8_case_source');
            $table->index(['workspace_id', 'business_id', 'occurred_at'], 'ix_f8_case_period');
            $table->index(['workspace_id', 'business_id', 'status'], 'ix_f8_case_status');
            $table->foreign(['workspace_id', 'business_id'], 'fk_f8_case_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('created_by_user_id', 'fk_f8_case_creator')->references('id')->on('users');
            $table->foreign('assigned_to_user_id', 'fk_f8_case_assignee')->references('id')->on('users');
        });

        Schema::create('f8_complaint_case_events', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('case_id', 36);
            $table->char('actor_user_id', 36);
            $table->string('event_type', 32);
            $table->string('previous_status', 24)->nullable();
            $table->string('new_status', 24)->nullable();
            $table->string('reason', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->dateTime('created_at', 6);
            $table->index(['workspace_id', 'business_id', 'case_id', 'created_at'], 'ix_f8_case_events');
            $table->foreign(['workspace_id', 'business_id', 'case_id'], 'fk_f8_event_case')
                ->references(['workspace_id', 'business_id', 'id'])->on('f8_complaint_cases');
            $table->foreign('actor_user_id', 'fk_f8_event_actor')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f8_complaint_case_events');
        Schema::dropIfExists('f8_complaint_cases');
    }
};
