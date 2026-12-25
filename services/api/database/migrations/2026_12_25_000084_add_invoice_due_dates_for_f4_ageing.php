<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_transactions', function (Blueprint $table): void {
            $table->date('due_date')->nullable()->after('transaction_date');
            $table->index(['workspace_id', 'business_id', 'transaction_type', 'due_date', 'status'], 'ix_f4_invoice_ageing');
        });
    }

    public function down(): void
    {
        Schema::table('business_transactions', function (Blueprint $table): void {
            $table->dropIndex('ix_f4_invoice_ageing');
            $table->dropColumn('due_date');
        });
    }
};