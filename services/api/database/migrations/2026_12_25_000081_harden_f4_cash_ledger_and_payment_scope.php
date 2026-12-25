<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_payments', function (Blueprint $table): void {
            $table->unique(['workspace_id', 'business_id', 'id'], 'uq_business_payment_business_scope');
        });

        Schema::table('f4_cash_transactions', function (Blueprint $table): void {
            $table->char('reversal_of_cash_transaction_id', 36)->nullable()->after('business_payment_id');
            $table->char('reversed_by_user_id', 36)->nullable()->after('created_by_user_id');
            $table->dateTime('reversed_at', 6)->nullable()->after('reversed_by_user_id');
            $table->string('reversal_reason', 500)->nullable()->after('reversed_at');
            $table->unique(['workspace_id', 'reversal_of_cash_transaction_id'], 'uq_f4_cash_tx_reversal');
        });

        // SQLite's schema grammar cannot drop a named foreign key. Keep the original
        // workspace FK there; MySQL additionally enforces the full business scope.
        if (DB::getDriverName() === 'mysql') {
            Schema::table('f4_cash_transactions', function (Blueprint $table): void {
                $table->foreign(['workspace_id', 'business_id', 'business_payment_id'], 'fk_f4_cash_tx_payment_business')
                    ->references(['workspace_id', 'business_id', 'id'])->on('business_payments');
                $table->foreign(['workspace_id', 'business_id', 'reversal_of_cash_transaction_id'], 'fk_f4_cash_tx_reversal')
                    ->references(['workspace_id', 'business_id', 'id'])->on('f4_cash_transactions');
                $table->foreign('reversed_by_user_id', 'fk_f4_cash_tx_revoker')->references('id')->on('users');
            });
            Schema::table('f4_cash_transactions', function (Blueprint $table): void {
                $table->dropForeign('fk_f4_cash_tx_payment');
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            Schema::table('f4_cash_transactions', function (Blueprint $table): void {
                $table->dropForeign('fk_f4_cash_tx_payment_business');
                $table->dropForeign('fk_f4_cash_tx_reversal');
                $table->dropForeign('fk_f4_cash_tx_revoker');
                $table->foreign(['workspace_id', 'business_payment_id'], 'fk_f4_cash_tx_payment')
                    ->references(['workspace_id', 'id'])->on('business_payments');
            });
        }

        Schema::table('f4_cash_transactions', function (Blueprint $table): void {
            $table->dropUnique('uq_f4_cash_tx_reversal');
            $table->dropColumn(['reversal_of_cash_transaction_id', 'reversed_by_user_id', 'reversed_at', 'reversal_reason']);
        });
        Schema::table('business_payments', function (Blueprint $table): void {
            $table->dropUnique('uq_business_payment_business_scope');
        });
    }
};