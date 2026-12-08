<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_business_access', function (Blueprint $table): void {
            $table->char('workspace_id', 36);
            $table->char('user_id', 36);
            $table->char('business_id', 36);
            $table->dateTime('created_at', 6);
            $table->primary(['workspace_id', 'user_id', 'business_id'], 'pk_workspace_business_access');
            $table->foreign(['workspace_id', 'user_id'], 'fk_business_access_membership')
                ->references(['workspace_id', 'user_id'])->on('workspace_memberships');
            $table->foreign(['workspace_id', 'business_id'], 'fk_business_access_business')
                ->references(['workspace_id', 'id'])->on('businesses');
        });

        Schema::create('workspace_branch_access', function (Blueprint $table): void {
            $table->char('workspace_id', 36);
            $table->char('user_id', 36);
            $table->char('business_id', 36);
            $table->char('branch_id', 36);
            $table->dateTime('created_at', 6);
            $table->primary(['workspace_id', 'user_id', 'branch_id'], 'pk_workspace_branch_access');
            $table->foreign(['workspace_id', 'user_id'], 'fk_branch_access_membership')
                ->references(['workspace_id', 'user_id'])->on('workspace_memberships');
            $table->foreign(['workspace_id', 'business_id', 'branch_id'], 'fk_branch_access_branch')
                ->references(['workspace_id', 'business_id', 'id'])->on('branches');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_branch_access');
        Schema::dropIfExists('workspace_business_access');
    }
};
