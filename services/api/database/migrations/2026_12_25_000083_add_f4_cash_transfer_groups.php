<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('f4_cash_transactions', function (Blueprint $table): void {
            $table->char('transfer_group_id', 36)->nullable()->after('reversal_of_cash_transaction_id');
            $table->index(['workspace_id', 'business_id', 'transfer_group_id'], 'ix_f4_cash_transfer_group');
        });
    }

    public function down(): void
    {
        Schema::table('f4_cash_transactions', function (Blueprint $table): void {
            $table->dropIndex('ix_f4_cash_transfer_group');
            $table->dropColumn('transfer_group_id');
        });
    }
};