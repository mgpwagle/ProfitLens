<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('f4_cash_transactions', function (Blueprint $table): void {
            $table->string('category', 80)->nullable()->after('entry_type');
            $table->index(['workspace_id', 'business_id', 'category', 'transaction_date'], 'ix_f4_cash_tx_category_period');
        });
    }

    public function down(): void
    {
        Schema::table('f4_cash_transactions', function (Blueprint $table): void {
            $table->dropIndex('ix_f4_cash_tx_category_period');
            $table->dropColumn('category');
        });
    }
};