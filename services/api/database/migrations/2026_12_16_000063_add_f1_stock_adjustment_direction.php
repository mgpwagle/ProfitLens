<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('f1_observations', function (Blueprint $table): void {
            $table->string('stock_adjustment_direction', 8)->nullable()->after('quantity');
            $table->index(['workspace_id', 'business_id', 'event_type', 'stock_adjustment_direction'], 'f1_obs_stock_direction_idx');
        });
    }

    public function down(): void
    {
        Schema::table('f1_observations', function (Blueprint $table): void {
            $table->dropIndex('f1_obs_stock_direction_idx');
            $table->dropColumn('stock_adjustment_direction');
        });
    }
};
