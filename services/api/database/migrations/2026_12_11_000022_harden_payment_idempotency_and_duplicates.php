<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_payments', function (Blueprint $table): void {
            $table->char('duplicate_fingerprint', 64)->nullable()->after('counterparty_fingerprint');
            $table->unique(
                ['workspace_id', 'business_id', 'payment_type', 'duplicate_fingerprint'],
                'uq_business_payment_duplicate_fingerprint'
            );
        });

        Schema::table('business_payment_allocations', function (Blueprint $table): void {
            $table->char('request_idempotency_key', 36)->nullable()->after('idempotency_key');
            $table->unique(
                ['workspace_id', 'request_idempotency_key'],
                'uq_payment_allocation_request_idempotency'
            );
        });
    }

    public function down(): void
    {
        Schema::table('business_payment_allocations', function (Blueprint $table): void {
            $table->dropUnique('uq_payment_allocation_request_idempotency');
            $table->dropColumn('request_idempotency_key');
        });
        Schema::table('business_payments', function (Blueprint $table): void {
            $table->dropUnique('uq_business_payment_duplicate_fingerprint');
            $table->dropColumn('duplicate_fingerprint');
        });
    }
};
