<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('f9_stock_snapshots', function (Blueprint $table): void {
            $table->unique(['workspace_id', 'business_id', 'source_type', 'source_reference'], 'uq_f9_stock_source');
        });
        Schema::table('f9_inbound_supplies', function (Blueprint $table): void {
            $table->unique(['workspace_id', 'business_id', 'source_type', 'source_reference'], 'uq_f9_inbound_source');
        });
        Schema::table('f9_supplier_constraints', function (Blueprint $table): void {
            $table->unique(['workspace_id', 'business_id', 'source_type', 'source_reference'], 'uq_f9_constraint_source');
        });
    }

    public function down(): void
    {
        Schema::table('f9_supplier_constraints', fn (Blueprint $table) => $table->dropUnique('uq_f9_constraint_source'));
        Schema::table('f9_inbound_supplies', fn (Blueprint $table) => $table->dropUnique('uq_f9_inbound_source'));
        Schema::table('f9_stock_snapshots', fn (Blueprint $table) => $table->dropUnique('uq_f9_stock_source'));
    }
};
