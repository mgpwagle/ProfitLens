<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('customers', function (Blueprint $table): void {
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_customers_workspace_business_id');
        });
        Schema::table('business_transactions', function (Blueprint $table): void {
            $table->char('customer_id', 36)->nullable()->after('business_id');
            $table->index(['workspace_id', 'business_id', 'customer_id', 'transaction_date'], 'ix_transactions_customer_retention');
            $table->foreign(['workspace_id', 'business_id', 'customer_id'], 'fk_transactions_customer')->references(['workspace_id', 'business_id', 'id'])->on('customers');
        });
    }
    public function down(): void {
        Schema::table('business_transactions', function (Blueprint $table): void {
            $table->dropForeign('fk_transactions_customer');
            $table->dropIndex('ix_transactions_customer_retention');
            $table->dropColumn('customer_id');
        });
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropUnique('uq_customers_workspace_business_id');
        });
    }
};
