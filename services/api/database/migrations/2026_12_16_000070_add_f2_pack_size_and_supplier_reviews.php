<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_product_prices', function (Blueprint $table): void {
            $table->decimal('pack_size', 20, 4)->default(1.0000)->after('quantity');
        });

        Schema::create('supplier_price_reviews', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('product_id', 36);
            $table->char('supplier_id', 36)->nullable();
            $table->string('review_key', 191);
            $table->string('status', 20)->default('OPEN');
            $table->string('action', 24);
            $table->text('notes')->nullable();
            $table->char('assigned_to_user_id', 36)->nullable();
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['workspace_id', 'business_id', 'review_key'], 'uq_supplier_price_review_key');
            $table->index(['workspace_id', 'business_id', 'status'], 'ix_supplier_price_review_status');
            $table->foreign(['workspace_id', 'business_id'], 'fk_supplier_price_review_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'product_id'], 'fk_supplier_price_review_product')
                ->references(['workspace_id', 'id'])->on('products');
            $table->foreign(['workspace_id', 'supplier_id'], 'fk_supplier_price_review_supplier')
                ->references(['workspace_id', 'id'])->on('suppliers');
            $table->foreign('assigned_to_user_id', 'fk_supplier_price_review_assignee')->references('id')->on('users');
            $table->foreign('created_by_user_id', 'fk_supplier_price_review_creator')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_price_reviews');
        Schema::table('supplier_product_prices', function (Blueprint $table): void {
            $table->dropColumn('pack_size');
        });
    }
};
