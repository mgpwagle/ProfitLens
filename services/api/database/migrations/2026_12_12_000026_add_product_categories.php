<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->string('name', 120);
            $table->string('normalized_name', 120);
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_product_categories_scope_id');
            $table->unique(['workspace_id', 'business_id', 'normalized_name'], 'uq_product_categories_name');
            $table->foreign(['workspace_id', 'business_id'], 'fk_product_categories_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('created_by_user_id', 'fk_product_categories_creator')
                ->references('id')->on('users');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->char('category_id', 36)->nullable()->after('base_unit_id');
            $table->index(['workspace_id', 'business_id', 'category_id'], 'ix_products_category');
            $table->foreign(['workspace_id', 'business_id', 'category_id'], 'fk_products_category')
                ->references(['workspace_id', 'business_id', 'id'])->on('product_categories');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropForeign('fk_products_category');
            $table->dropIndex('ix_products_category');
            $table->dropColumn('category_id');
        });
        Schema::dropIfExists('product_categories');
    }
};
