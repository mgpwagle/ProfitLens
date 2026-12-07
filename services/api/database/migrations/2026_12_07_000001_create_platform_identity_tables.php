<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->string('name', 160);
            $table->string('status', 24);
            $table->char('base_currency', 3);
            $table->timestamps(6);
            $table->unique('id', 'uq_workspaces_id');
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->text('email_ciphertext');
            $table->char('email_lookup_hash', 64)->unique('uq_users_email_lookup_hash');
            $table->string('display_name', 120);
            $table->string('password_hash', 255);
            $table->dateTime('email_verified_at', 6)->nullable();
            $table->string('status', 24);
            $table->timestamps(6);
        });

        Schema::create('workspace_memberships', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('user_id', 36);
            $table->string('role_key', 40);
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->dateTime('revoked_at', 6)->nullable();
            $table->unique(['workspace_id', 'user_id'], 'uq_membership_workspace_user');
            $table->unique(['workspace_id', 'id'], 'uq_membership_workspace_id');
            $table->foreign('workspace_id', 'fk_membership_workspace')->references('id')->on('workspaces');
            $table->foreign('user_id', 'fk_membership_user')->references('id')->on('users');
        });

        Schema::create('businesses', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->string('business_code', 40);
            $table->string('legal_name', 200);
            $table->string('timezone_name', 64);
            $table->string('status', 20);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_business_workspace_id');
            $table->unique(['workspace_id', 'business_code'], 'uq_business_code');
            $table->foreign('workspace_id', 'fk_business_workspace')->references('id')->on('workspaces');
        });

        Schema::create('branches', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->string('branch_code', 40);
            $table->string('name', 160);
            $table->string('status', 24);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_branch_workspace_id');
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_branch_workspace_business_id');
            $table->unique(['business_id', 'branch_code'], 'uq_branch_business_code');
            $table->foreign(['workspace_id', 'business_id'], 'fk_branch_business')
                ->references(['workspace_id', 'id'])->on('businesses');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
        Schema::dropIfExists('businesses');
        Schema::dropIfExists('workspace_memberships');
        Schema::dropIfExists('users');
        Schema::dropIfExists('workspaces');
    }
};
