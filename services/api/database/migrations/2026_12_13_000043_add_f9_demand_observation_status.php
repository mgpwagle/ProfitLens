<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('f9_demand_observations', function (Blueprint $table): void {
            $table->string('observation_status', 16)->default('ACTIVE');
        });
    }

    public function down(): void
    {
        Schema::table('f9_demand_observations', function (Blueprint $table): void {
            $table->dropColumn('observation_status');
        });
    }
};
