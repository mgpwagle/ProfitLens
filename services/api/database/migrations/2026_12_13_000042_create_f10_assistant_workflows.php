<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_feature_entitlements', function (Blueprint $table): void {
            $table->string('plan_tier', 16)->nullable()->after('source');
            $table->unsignedInteger('monthly_quota')->nullable()->after('plan_tier');
        });

        Schema::create('f10_conversations', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('user_id', 36);
            $table->string('title', 160)->nullable();
            $table->string('status', 16)->default('OPEN');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['workspace_id', 'business_id', 'user_id', 'updated_at'], 'ix_f10_conversation_owner');
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f10_conversation_scope_id');
            $table->foreign(['workspace_id', 'business_id'], 'fk_f10_conversation_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('user_id', 'fk_f10_conversation_user')->references('id')->on('users');
        });

        Schema::create('f10_messages', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('conversation_id', 36);
            $table->char('user_id', 36)->nullable();
            $table->string('role', 16);
            $table->text('content');
            $table->string('answer_status', 24)->nullable();
            $table->decimal('confidence', 5, 4)->nullable();
            $table->json('answer_payload')->nullable();
            $table->dateTime('created_at', 6);
            $table->index(['workspace_id', 'business_id', 'conversation_id', 'created_at'], 'ix_f10_messages_conversation');
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_f10_message_scope_id');
            $table->foreign(['workspace_id', 'business_id', 'conversation_id'], 'fk_f10_message_conversation')
                ->references(['workspace_id', 'business_id', 'id'])->on('f10_conversations');
            $table->foreign('user_id', 'fk_f10_message_user')->references('id')->on('users');
        });

        Schema::create('f10_feedback', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('message_id', 36);
            $table->char('user_id', 36);
            $table->string('rating', 16);
            $table->string('reason_code', 48)->nullable();
            $table->string('comment', 1000)->nullable();
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'business_id', 'message_id', 'user_id'], 'uq_f10_feedback_user_message');
            $table->foreign(['workspace_id', 'business_id', 'message_id'], 'fk_f10_feedback_message')
                ->references(['workspace_id', 'business_id', 'id'])->on('f10_messages');
            $table->foreign('user_id', 'fk_f10_feedback_user')->references('id')->on('users');
        });

        Schema::create('f10_action_proposals', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('conversation_id', 36);
            $table->char('message_id', 36);
            $table->char('user_id', 36);
            $table->string('action_key', 64);
            $table->string('description', 500);
            $table->string('status', 16)->default('PENDING');
            $table->string('owner_note', 500)->nullable();
            $table->dateTime('decided_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->index(['workspace_id', 'business_id', 'conversation_id'], 'ix_f10_proposals_conversation');
            $table->foreign(['workspace_id', 'business_id', 'conversation_id'], 'fk_f10_proposal_conversation')
                ->references(['workspace_id', 'business_id', 'id'])->on('f10_conversations');
            $table->foreign(['workspace_id', 'business_id', 'message_id'], 'fk_f10_proposal_message')
                ->references(['workspace_id', 'business_id', 'id'])->on('f10_messages');
            $table->foreign('user_id', 'fk_f10_proposal_user')->references('id')->on('users');
        });

        Schema::create('f10_usage_events', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('user_id', 36);
            $table->string('feature_key', 80)->default('ai_business_decision_assistant');
            $table->string('event_type', 24);
            $table->unsignedInteger('units')->default(1);
            $table->dateTime('created_at', 6);
            $table->index(['workspace_id', 'feature_key', 'created_at'], 'ix_f10_usage_month');
            $table->foreign('workspace_id')->references('id')->on('workspaces');
            $table->foreign('business_id')->references('id')->on('businesses');
            $table->foreign('user_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f10_usage_events');
        Schema::dropIfExists('f10_action_proposals');
        Schema::dropIfExists('f10_feedback');
        Schema::dropIfExists('f10_messages');
        Schema::dropIfExists('f10_conversations');
        Schema::table('workspace_feature_entitlements', function (Blueprint $table): void {
            $table->dropColumn(['plan_tier', 'monthly_quota']);
        });
    }
};
