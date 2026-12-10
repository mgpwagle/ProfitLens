<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_fulfilments', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('sales_transaction_id', 36);
            $table->char('idempotency_key', 36);
            $table->date('fulfilled_date');
            $table->string('reference', 100)->nullable();
            $table->string('status', 20)->default('POSTED');
            $table->char('fulfilled_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_sales_fulfilments_workspace_id');
            $table->unique(['workspace_id', 'idempotency_key'], 'uq_sales_fulfilment_idempotency');
            $table->index(['workspace_id', 'business_id', 'fulfilled_date'], 'ix_sales_fulfilments_period');
            $table->foreign(['workspace_id', 'business_id'], 'fk_sales_fulfilments_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'sales_transaction_id'], 'fk_sales_fulfilments_transaction')
                ->references(['workspace_id', 'id'])->on('business_transactions');
            $table->foreign('fulfilled_by_user_id', 'fk_sales_fulfilments_user')
                ->references('id')->on('users');
        });

        Schema::create('sales_fulfilment_lines', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('fulfilment_id', 36);
            $table->char('source_transaction_line_id', 36);
            $table->char('product_id', 36);
            $table->decimal('quantity_fulfilled', 20, 4);
            $table->decimal('quantity_base', 20, 4);
            $table->char('unit_conversion_id', 36)->nullable();
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_sales_fulfilment_lines_workspace_id');
            $table->unique(['workspace_id', 'fulfilment_id', 'source_transaction_line_id'], 'uq_sales_fulfilment_source_line');
            $table->foreign(['workspace_id', 'fulfilment_id'], 'fk_sales_fulfilment_lines_header')
                ->references(['workspace_id', 'id'])->on('sales_fulfilments');
            $table->foreign(['workspace_id', 'product_id'], 'fk_sales_fulfilment_lines_product')
                ->references(['workspace_id', 'id'])->on('products');
            $table->foreign(['workspace_id', 'unit_conversion_id'], 'fk_sales_fulfilment_lines_conversion')
                ->references(['workspace_id', 'id'])->on('product_unit_conversions');
        });

        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->char('sales_fulfilment_line_id', 36)->nullable();
            $table->unique(['workspace_id', 'sales_fulfilment_line_id'], 'uq_inventory_movement_fulfilment_line');
            $table->foreign(['workspace_id', 'sales_fulfilment_line_id'], 'fk_inventory_movement_fulfilment_line')
                ->references(['workspace_id', 'id'])->on('sales_fulfilment_lines');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->dropForeign('fk_inventory_movement_fulfilment_line');
            $table->dropUnique('uq_inventory_movement_fulfilment_line');
            $table->dropColumn('sales_fulfilment_line_id');
        });
        Schema::dropIfExists('sales_fulfilment_lines');
        Schema::dropIfExists('sales_fulfilments');
    }
};
