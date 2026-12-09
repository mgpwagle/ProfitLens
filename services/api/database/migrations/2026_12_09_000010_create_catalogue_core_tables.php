<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->string('unit_code', 32);
            $table->string('display_name', 80);
            $table->string('dimension_key', 32);
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_units_workspace_id');
            $table->unique(['workspace_id', 'unit_code'], 'uq_units_workspace_code');
            $table->foreign('workspace_id', 'fk_units_workspace')->references('id')->on('workspaces');
            $table->foreign('created_by_user_id', 'fk_units_creator')->references('id')->on('users');
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->string('sku', 80)->nullable();
            $table->string('name', 200);
            $table->string('normalized_name', 200);
            $table->char('base_unit_id', 36);
            $table->string('status', 20)->default('ACTIVE');
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6)->nullable();
            $table->unique(['workspace_id', 'id'], 'uq_products_workspace_id');
            $table->unique(['workspace_id', 'business_id', 'sku'], 'uq_products_business_sku');
            $table->index(['workspace_id', 'business_id', 'normalized_name'], 'ix_products_business_name');
            $table->foreign(['workspace_id', 'business_id'], 'fk_products_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'base_unit_id'], 'fk_products_base_unit')
                ->references(['workspace_id', 'id'])->on('units');
            $table->foreign('created_by_user_id', 'fk_products_creator')->references('id')->on('users');
        });

        Schema::create('product_aliases', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('product_id', 36);
            $table->string('alias', 200);
            $table->string('normalized_alias', 200);
            $table->string('source_type', 24)->default('MANUAL');
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_product_aliases_workspace_id');
            $table->unique(['workspace_id', 'business_id', 'normalized_alias'], 'uq_product_alias_business_name');
            $table->foreign(['workspace_id', 'business_id'], 'fk_product_alias_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'product_id'], 'fk_product_alias_product')
                ->references(['workspace_id', 'id'])->on('products');
            $table->foreign('created_by_user_id', 'fk_product_alias_creator')->references('id')->on('users');
        });
        Schema::create('product_unit_conversions', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('product_id', 36);
            $table->char('from_unit_id', 36);
            $table->char('to_unit_id', 36);
            $table->decimal('conversion_factor', 20, 8);
            $table->string('status', 20)->default('CONFIRMED');
            $table->char('confirmed_by_user_id', 36);
            $table->dateTime('confirmed_at', 6);
            $table->char('revoked_by_user_id', 36)->nullable();
            $table->dateTime('revoked_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_product_conversions_workspace_id');
            $table->index(
                ['workspace_id', 'business_id', 'product_id', 'from_unit_id', 'to_unit_id', 'status'],
                'ix_product_conversion_pair_status'
            );
            $table->foreign(['workspace_id', 'business_id'], 'fk_product_conversion_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'product_id'], 'fk_product_conversion_product')
                ->references(['workspace_id', 'id'])->on('products');
            $table->foreign(['workspace_id', 'from_unit_id'], 'fk_product_conversion_from_unit')
                ->references(['workspace_id', 'id'])->on('units');
            $table->foreign(['workspace_id', 'to_unit_id'], 'fk_product_conversion_to_unit')
                ->references(['workspace_id', 'id'])->on('units');
            $table->foreign('confirmed_by_user_id', 'fk_product_conversion_confirmer')->references('id')->on('users');
            $table->foreign('revoked_by_user_id', 'fk_product_conversion_revoker')->references('id')->on('users');
        });

        Schema::create('suppliers', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->string('supplier_code', 80);
            $table->string('display_name', 200);
            $table->string('status', 20)->default('ACTIVE');
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_suppliers_workspace_id');
            $table->unique(['workspace_id', 'business_id', 'supplier_code'], 'uq_suppliers_business_code');
            $table->foreign(['workspace_id', 'business_id'], 'fk_suppliers_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('created_by_user_id', 'fk_suppliers_creator')->references('id')->on('users');
        });

        Schema::create('supplier_product_prices', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->char('supplier_id', 36);
            $table->char('product_id', 36);
            $table->char('unit_id', 36);
            $table->decimal('quoted_price', 20, 4);
            $table->decimal('quantity', 20, 4)->default(1.0000);
            $table->decimal('discount_per_unit', 20, 4)->default(0.0000);
            $table->char('request_fingerprint', 64);
            $table->char('currency', 3);
            $table->boolean('tax_inclusive');
            $table->char('source_file_id', 36)->nullable();
            $table->unsignedInteger('source_row_number')->nullable();
            $table->dateTime('observed_at', 6);
            $table->string('source_type', 20)->default('MANUAL');
            $table->string('status', 20)->default('CONFIRMED');
            $table->char('confirmed_by_user_id', 36);
            $table->dateTime('confirmed_at', 6);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_supplier_prices_workspace_id');
            $table->unique(['workspace_id', 'business_id', 'request_fingerprint'], 'uq_supplier_price_request_fingerprint');
            $table->index(['workspace_id', 'business_id', 'product_id', 'observed_at'], 'ix_supplier_prices_product_history');
            $table->foreign(['workspace_id', 'business_id'], 'fk_supplier_prices_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign(['workspace_id', 'supplier_id'], 'fk_supplier_prices_supplier')
                ->references(['workspace_id', 'id'])->on('suppliers');
            $table->foreign(['workspace_id', 'product_id'], 'fk_supplier_prices_product')
                ->references(['workspace_id', 'id'])->on('products');
            $table->foreign(['workspace_id', 'unit_id'], 'fk_supplier_prices_unit')
                ->references(['workspace_id', 'id'])->on('units');
            $table->foreign(['workspace_id', 'source_file_id'], 'fk_supplier_prices_source_file')
                ->references(['workspace_id', 'id'])->on('workspace_files');
            $table->foreign('confirmed_by_user_id', 'fk_supplier_prices_confirmer')->references('id')->on('users');
        });

        Schema::create('customers', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->string('customer_code', 80);
            $table->string('display_name', 200);
            $table->string('status', 20)->default('ACTIVE');
            $table->char('created_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'id'], 'uq_customers_workspace_id');
            $table->unique(['workspace_id', 'business_id', 'customer_code'], 'uq_customers_business_code');
            $table->foreign(['workspace_id', 'business_id'], 'fk_customers_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('created_by_user_id', 'fk_customers_creator')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
        Schema::dropIfExists('supplier_product_prices');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('product_unit_conversions');
        Schema::dropIfExists('product_aliases');
        Schema::dropIfExists('products');
        Schema::dropIfExists('units');
    }
};
