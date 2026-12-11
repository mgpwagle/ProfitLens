<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_returns', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('sales_transaction_id', 36);
            $table->char('idempotency_key', 36);
            $table->date('return_date');
            $table->string('reference', 100)->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('status', 20)->default('POSTED');
            $table->decimal('credit_subtotal', 20, 2);
            $table->decimal('credit_tax_total', 20, 2);
            $table->decimal('credit_total', 20, 2);
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->char('reversed_by_user_id', 36)->nullable();
            $table->dateTime('reversed_at', 6)->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->unique(['workspace_id', 'id'], 'uq_sales_returns_workspace_id');
            $table->unique(['workspace_id', 'idempotency_key'], 'uq_sales_return_idempotency');
            $table->index(['workspace_id', 'business_id', 'return_date'], 'ix_sales_returns_period');
            $table->foreign(['workspace_id', 'business_id'], 'fk_sales_returns_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'sales_transaction_id'], 'fk_sales_returns_sale')
                ->references(['workspace_id', 'id'])->on('business_transactions');
            $table->foreign('created_by_user_id', 'fk_sales_returns_creator')->references('id')->on('users');
            $table->foreign('reversed_by_user_id', 'fk_sales_returns_reverser')->references('id')->on('users');
        });

        Schema::create('sales_return_lines', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('sales_return_id', 36);
            $table->char('source_fulfilment_line_id', 36);
            $table->char('source_transaction_line_id', 36);
            $table->char('product_id', 36);
            $table->decimal('quantity_returned', 20, 4);
            $table->decimal('quantity_base', 20, 4);
            $table->decimal('credit_subtotal', 20, 2);
            $table->decimal('credit_tax_amount', 20, 2);
            $table->decimal('credit_total', 20, 2);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_sales_return_lines_workspace_id');
            $table->unique(['workspace_id', 'sales_return_id', 'source_fulfilment_line_id'], 'uq_sales_return_fulfilment_line');
            $table->foreign(['workspace_id', 'sales_return_id'], 'fk_sales_return_lines_header')
                ->references(['workspace_id', 'id'])->on('sales_returns');
            $table->foreign(['workspace_id', 'source_fulfilment_line_id'], 'fk_sales_return_lines_fulfilment')
                ->references(['workspace_id', 'id'])->on('sales_fulfilment_lines');
            $table->foreign(['workspace_id', 'source_transaction_line_id'], 'fk_sales_return_lines_source')
                ->references(['workspace_id', 'id'])->on('business_transaction_lines');
            $table->foreign(['workspace_id', 'product_id'], 'fk_sales_return_lines_product')
                ->references(['workspace_id', 'id'])->on('products');
        });

        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->char('sales_return_line_id', 36)->nullable();
            $table->unique(['workspace_id', 'sales_return_line_id'], 'uq_inventory_movement_sales_return_line');
            $table->foreign(['workspace_id', 'sales_return_line_id'], 'fk_inventory_movement_sales_return_line')
                ->references(['workspace_id', 'id'])->on('sales_return_lines');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->dropForeign('fk_inventory_movement_sales_return_line');
            $table->dropUnique('uq_inventory_movement_sales_return_line');
            $table->dropColumn('sales_return_line_id');
        });
        Schema::dropIfExists('sales_return_lines');
        Schema::dropIfExists('sales_returns');
    }
};
