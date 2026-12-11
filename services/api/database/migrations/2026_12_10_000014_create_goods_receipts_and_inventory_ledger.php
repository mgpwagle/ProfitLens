<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipts', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('purchase_transaction_id', 36);
            $table->char('idempotency_key', 36);
            $table->date('received_date');
            $table->string('reference', 100)->nullable();
            $table->string('status', 20)->default('POSTED');
            $table->char('received_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_goods_receipts_workspace_id');
            $table->unique(['workspace_id', 'idempotency_key'], 'uq_goods_receipt_idempotency');
            $table->index(['workspace_id', 'business_id', 'received_date'], 'ix_goods_receipts_period');
            $table->foreign(['workspace_id', 'business_id'], 'fk_goods_receipts_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'purchase_transaction_id'], 'fk_goods_receipts_purchase')
                ->references(['workspace_id', 'id'])->on('business_transactions');
            $table->foreign('received_by_user_id', 'fk_goods_receipts_user')->references('id')->on('users');
        });

        Schema::create('goods_receipt_lines', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('receipt_id', 36);
            $table->char('source_transaction_line_id', 36);
            $table->char('product_id', 36);
            $table->decimal('quantity_received', 20, 4);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_goods_receipt_lines_workspace_id');
            $table->unique(['workspace_id', 'receipt_id', 'source_transaction_line_id'], 'uq_goods_receipt_source_line');
            $table->foreign(['workspace_id', 'receipt_id'], 'fk_goods_receipt_lines_receipt')
                ->references(['workspace_id', 'id'])->on('goods_receipts');
            $table->foreign(['workspace_id', 'product_id'], 'fk_goods_receipt_lines_product')
                ->references(['workspace_id', 'id'])->on('products');
        });

        Schema::create('inventory_movements', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('product_id', 36);
            $table->char('goods_receipt_line_id', 36)->nullable();
            $table->string('movement_type', 40);
            $table->decimal('quantity_delta', 20, 4);
            $table->date('movement_date');
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_inventory_movements_workspace_id');
            $table->unique(['workspace_id', 'goods_receipt_line_id'], 'uq_inventory_movement_receipt_line');
            $table->index(['workspace_id', 'business_id', 'product_id', 'movement_date'], 'ix_inventory_movement_stock');
            $table->foreign(['workspace_id', 'business_id'], 'fk_inventory_movements_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'product_id'], 'fk_inventory_movements_product')
                ->references(['workspace_id', 'id'])->on('products');
            $table->foreign(['workspace_id', 'goods_receipt_line_id'], 'fk_inventory_movements_receipt_line')
                ->references(['workspace_id', 'id'])->on('goods_receipt_lines');
            $table->foreign('created_by_user_id', 'fk_inventory_movements_user')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('goods_receipt_lines');
        Schema::dropIfExists('goods_receipts');
    }
};
