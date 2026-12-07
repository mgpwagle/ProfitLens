<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_feature_entitlements', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->string('feature_key', 80);
            $table->boolean('enabled')->default(false);
            $table->dateTime('valid_from', 6)->nullable();
            $table->dateTime('valid_until', 6)->nullable();
            $table->string('source', 24)->default('MANUAL');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['workspace_id', 'feature_key'], 'uq_workspace_feature_entitlement');
            $table->foreign('workspace_id', 'fk_feature_entitlement_workspace')
                ->references('id')->on('workspaces');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_feature_entitlements');
    }
};
