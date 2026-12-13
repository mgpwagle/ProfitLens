<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_invitations', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('invited_by_user_id', 36);
            $table->char('accepted_by_user_id', 36)->nullable();
            $table->char('invited_email_lookup_hash', 64);
            $table->text('invited_email_ciphertext');
            $table->string('role_key', 40);
            $table->char('token_hash', 64)->unique();
            $table->string('status', 24)->default('PENDING');
            $table->dateTime('expires_at', 6);
            $table->dateTime('accepted_at', 6)->nullable();
            $table->dateTime('revoked_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->index(['workspace_id', 'status', 'expires_at'], 'ix_workspace_invites_status');
            $table->index(['invited_email_lookup_hash', 'status'], 'ix_workspace_invites_email');
            $table->foreign('workspace_id', 'fk_workspace_invite_workspace')->references('id')->on('workspaces');
            $table->foreign('invited_by_user_id', 'fk_workspace_invite_actor')->references('id')->on('users');
            $table->foreign('accepted_by_user_id', 'fk_workspace_invite_acceptor')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_invitations');
    }
};