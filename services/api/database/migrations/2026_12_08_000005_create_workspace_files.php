<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_files', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36)->nullable();
            $table->char('created_by_user_id', 36);
            $table->string('original_name', 255);
            $table->string('storage_disk', 32);
            $table->string('storage_path', 512)->unique();
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('file_size_bytes');
            $table->char('sha256', 64);
            $table->string('status', 24)->default('AVAILABLE');
            $table->dateTime('created_at', 6);
            $table->dateTime('deleted_at', 6)->nullable();
            $table->unique(['workspace_id', 'id'], 'uq_workspace_files_workspace_id');
            $table->index(['workspace_id', 'created_at'], 'ix_workspace_files_recent');
            $table->index(['workspace_id', 'business_id'], 'ix_workspace_files_business');
            $table->foreign('workspace_id', 'fk_workspace_files_workspace')->references('id')->on('workspaces');
            $table->foreign('created_by_user_id', 'fk_workspace_files_user')->references('id')->on('users');
            $table->foreign(['workspace_id', 'business_id'], 'fk_workspace_files_business')
                ->references(['workspace_id', 'id'])->on('businesses');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_files');
    }
};
