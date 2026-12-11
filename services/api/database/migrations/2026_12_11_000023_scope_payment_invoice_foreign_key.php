<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        Schema::table('business_payment_allocations', function (Blueprint $table): void {
            $table->dropForeign('fk_payment_allocations_invoice');
            $table->index(['workspace_id', 'invoice_transaction_id'], 'ix_payment_allocations_invoice_scope');
            $table->foreign(['workspace_id', 'invoice_transaction_id'], 'fk_payment_allocations_invoice_scope')
                ->references(['workspace_id', 'id'])->on('business_transactions');
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        Schema::table('business_payment_allocations', function (Blueprint $table): void {
            $table->dropForeign('fk_payment_allocations_invoice_scope');
            $table->dropIndex('ix_payment_allocations_invoice_scope');
            $table->foreign('invoice_transaction_id', 'fk_payment_allocations_invoice')
                ->references('id')->on('business_transactions');
        });
    }
};
