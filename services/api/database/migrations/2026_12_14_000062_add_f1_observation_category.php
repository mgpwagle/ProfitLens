<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('f1_observations', function (Blueprint $table): void {
            $table->string('category_name', 160)->nullable()->after('product_name');
            $table->index(['workspace_id', 'business_id', 'category_name', 'occurred_on'], 'f1_obs_category_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('f1_observations', function (Blueprint $table): void {
            $table->dropIndex('f1_obs_category_date_idx');
            $table->dropColumn('category_name');
        });
    }
};
