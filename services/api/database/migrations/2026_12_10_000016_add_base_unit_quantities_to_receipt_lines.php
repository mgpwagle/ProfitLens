<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receipt_lines', function (Blueprint $table): void {
            $table->decimal('quantity_base', 20, 4)->after('quantity_received');
            $table->char('unit_conversion_id', 36)->nullable()->after('quantity_base');
            $table->foreign(['workspace_id', 'unit_conversion_id'], 'fk_goods_receipt_line_conversion')
                ->references(['workspace_id', 'id'])->on('product_unit_conversions');
        });
    }

    public function down(): void
    {
        Schema::table('goods_receipt_lines', function (Blueprint $table): void {
            $table->dropForeign('fk_goods_receipt_line_conversion');
            $table->dropColumn(['quantity_base', 'unit_conversion_id']);
        });
    }
};
