<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_fulfilments', function (Blueprint $table): void {
            $table->char('reversed_by_user_id', 36)->nullable();
            $table->dateTime('reversed_at', 6)->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->foreign('reversed_by_user_id', 'fk_sales_fulfilment_reverser')
                ->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::table('sales_fulfilments', function (Blueprint $table): void {
            $table->dropForeign('fk_sales_fulfilment_reverser');
            $table->dropColumn(['reversed_by_user_id', 'reversed_at', 'reversal_reason']);
        });
    }
};
