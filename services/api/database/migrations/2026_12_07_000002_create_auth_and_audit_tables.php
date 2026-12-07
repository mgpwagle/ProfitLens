<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auth_sessions', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('user_id', 36);
            $table->char('token_hash', 64)->unique();
            $table->string('device_name', 100);
            $table->char('ip_hash', 64)->nullable();
            $table->dateTime('expires_at', 6);
            $table->dateTime('revoked_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('last_used_at', 6)->nullable();
            $table->index(['user_id', 'revoked_at', 'expires_at'], 'ix_auth_sessions_user_active');
            $table->foreign('user_id', 'fk_auth_sessions_user')->references('id')->on('users');
        });

        Schema::create('audit_events', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36)->nullable();
            $table->char('actor_user_id', 36)->nullable();
            $table->string('event_type', 80);
            $table->json('metadata_json');
            $table->dateTime('created_at', 6);
            $table->index(['workspace_id', 'created_at'], 'ix_audit_workspace_created');
            $table->index(['actor_user_id', 'created_at'], 'ix_audit_actor_created');
            $table->foreign('workspace_id', 'fk_audit_workspace')->references('id')->on('workspaces');
            $table->foreign('actor_user_id', 'fk_audit_actor')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('auth_sessions');
    }
};
