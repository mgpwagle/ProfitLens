<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_payments', function (Blueprint $table): void {
            $table->string('reconciliation_status', 20)->default('UNRECONCILED')->after('status');
            $table->string('bank_reference', 100)->nullable()->after('reconciliation_status');
            $table->date('bank_date')->nullable()->after('bank_reference');
            $table->decimal('bank_amount', 20, 2)->nullable()->after('bank_date');
            $table->char('reconciled_by_user_id', 36)->nullable()->after('bank_amount');
            $table->dateTime('reconciled_at', 6)->nullable()->after('reconciled_by_user_id');
            $table->string('reconciliation_note', 500)->nullable()->after('reconciled_at');
            $table->unique(['workspace_id', 'business_id', 'bank_reference'], 'uq_business_payment_bank_reference');
            $table->foreign('reconciled_by_user_id', 'fk_business_payment_reconciler')
                ->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::table('business_payments', function (Blueprint $table): void {
            $table->dropForeign('fk_business_payment_reconciler');
            $table->dropUnique('uq_business_payment_bank_reference');
            $table->dropColumn([
                'reconciliation_status', 'bank_reference', 'bank_date', 'bank_amount',
                'reconciled_by_user_id', 'reconciled_at', 'reconciliation_note',
            ]);
        });
    }
};
