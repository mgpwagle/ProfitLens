<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox_sequences', function (Blueprint $table): void {
            $table->char('workspace_id', 36);
            $table->string('aggregate_type', 80);
            $table->string('aggregate_id', 128);
            $table->unsignedBigInteger('last_sequence')->default(0);
            $table->primary(['workspace_id', 'aggregate_type', 'aggregate_id'], 'pk_outbox_sequences');
            $table->foreign('workspace_id', 'fk_outbox_sequence_workspace')->references('id')->on('workspaces');
        });

        Schema::create('outbox_events', function (Blueprint $table): void {
            $table->char('event_id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->string('aggregate_type', 80);
            $table->string('aggregate_id', 128);
            $table->unsignedBigInteger('aggregate_version');
            $table->unsignedBigInteger('sequence_no');
            $table->string('event_type', 120);
            $table->unsignedSmallInteger('schema_version')->default(1);
            $table->dateTime('occurred_at_utc', 6);
            $table->dateTime('recorded_at_utc', 6);
            $table->char('correlation_id', 36)->nullable();
            $table->char('causation_id', 36)->nullable();
            $table->string('producer_module', 80);
            $table->longText('payload');
            $table->char('payload_hash', 64);
            $table->string('classification', 32);
            $table->boolean('contains_personal_data')->default(false);
            $table->string('retention_class', 40);
            $table->string('status', 24)->default('PENDING');
            $table->dateTime('available_at', 6);
            $table->string('lease_owner', 128)->nullable();
            $table->dateTime('lease_until', 6)->nullable();
            $table->dateTime('heartbeat_at', 6)->nullable();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->dateTime('first_attempt_at', 6)->nullable();
            $table->dateTime('last_attempt_at', 6)->nullable();
            $table->dateTime('published_at', 6)->nullable();
            $table->string('last_failure_class', 160)->nullable();
            $table->string('last_failure_code', 80)->nullable();
            $table->string('sanitized_last_error', 255)->nullable();
            $table->dateTime('dead_lettered_at', 6)->nullable();
            $table->unsignedInteger('replay_count')->default(0);
            $table->string('replayed_by', 128)->nullable();
            $table->string('replay_reason', 255)->nullable();
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'aggregate_type', 'aggregate_id', 'sequence_no'], 'uq_outbox_aggregate_sequence');
            $table->index(['status', 'available_at'], 'ix_outbox_dispatch');
            $table->index(['status', 'lease_until'], 'ix_outbox_lease');
            $table->index(['workspace_id', 'created_at'], 'ix_outbox_workspace_recent');
            $table->foreign('workspace_id', 'fk_outbox_workspace')->references('id')->on('workspaces');
        });

        Schema::create('inbox_cursors', function (Blueprint $table): void {
            $table->string('consumer_name', 120);
            $table->char('workspace_id', 36);
            $table->string('aggregate_type', 80);
            $table->string('aggregate_id', 128);
            $table->unsignedBigInteger('last_sequence')->default(0);
            $table->dateTime('updated_at', 6);
            $table->primary(['consumer_name', 'workspace_id', 'aggregate_type', 'aggregate_id'], 'pk_inbox_cursors');
            $table->foreign('workspace_id', 'fk_inbox_cursor_workspace')->references('id')->on('workspaces');
        });

        Schema::create('inbox_events', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('consumer_name', 120);
            $table->char('event_id', 36);
            $table->char('workspace_id', 36);
            $table->string('aggregate_type', 80);
            $table->string('aggregate_id', 128);
            $table->unsignedBigInteger('aggregate_version');
            $table->unsignedBigInteger('sequence_no');
            $table->dateTime('received_at', 6);
            $table->string('processing_state', 24);
            $table->dateTime('processed_at', 6)->nullable();
            $table->char('result_hash', 64)->nullable();
            $table->string('last_failure_class', 160)->nullable();
            $table->string('last_failure_code', 80)->nullable();
            $table->dateTime('retry_after', 6)->nullable();
            $table->dateTime('sequence_gap_since', 6)->nullable();
            $table->string('effect_reference', 160)->nullable();
            $table->string('lease_owner', 128)->nullable();
            $table->dateTime('lease_until', 6)->nullable();
            $table->unique(['consumer_name', 'event_id'], 'uq_inbox_consumer_event');
            $table->index(['consumer_name', 'workspace_id', 'processing_state', 'retry_after'], 'ix_inbox_retry');
            $table->index(['workspace_id', 'aggregate_type', 'aggregate_id', 'sequence_no'], 'ix_inbox_sequence');
            $table->foreign('workspace_id', 'fk_inbox_workspace')->references('id')->on('workspaces');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_events');
        Schema::dropIfExists('inbox_cursors');
        Schema::dropIfExists('outbox_events');
        Schema::dropIfExists('outbox_sequences');
    }
};
