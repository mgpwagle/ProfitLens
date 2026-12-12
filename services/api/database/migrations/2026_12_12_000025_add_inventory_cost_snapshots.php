<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->decimal('unit_cost_base', 20, 6)->nullable();
            $table->decimal('extended_cost', 20, 2)->nullable();
            $table->string('cost_status', 20)->default('UNAVAILABLE');
        });

        Schema::table('sales_fulfilment_lines', function (Blueprint $table): void {
            $table->decimal('unit_cost_base', 20, 6)->nullable();
            $table->decimal('cogs_total', 20, 2)->nullable();
            $table->string('cost_status', 20)->default('UNAVAILABLE');
        });

        Schema::table('sales_return_lines', function (Blueprint $table): void {
            $table->decimal('cogs_reversed', 20, 2)->nullable();
            $table->string('cost_status', 20)->default('UNAVAILABLE');
        });
    }

    public function down(): void
    {
        Schema::table('sales_return_lines', function (Blueprint $table): void {
            $table->dropColumn(['cogs_reversed', 'cost_status']);
        });
        Schema::table('sales_fulfilment_lines', function (Blueprint $table): void {
            $table->dropColumn(['unit_cost_base', 'cogs_total', 'cost_status']);
        });
        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->dropColumn(['unit_cost_base', 'extended_cost', 'cost_status']);
        });
    }
};
