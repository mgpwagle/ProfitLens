<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->char('reversal_of_movement_id', 36)->nullable();
            $table->unique(['workspace_id', 'reversal_of_movement_id'], 'uq_inventory_movement_reversal');
            $table->foreign(['workspace_id', 'reversal_of_movement_id'], 'fk_inventory_movement_reversal')
                ->references(['workspace_id', 'id'])->on('inventory_movements');
        });

        Schema::table('goods_receipts', function (Blueprint $table): void {
            $table->char('reversed_by_user_id', 36)->nullable();
            $table->dateTime('reversed_at', 6)->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->foreign('reversed_by_user_id', 'fk_goods_receipt_reverser')
                ->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::table('goods_receipts', function (Blueprint $table): void {
            $table->dropForeign('fk_goods_receipt_reverser');
            $table->dropColumn(['reversed_by_user_id', 'reversed_at', 'reversal_reason']);
        });
        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->dropForeign('fk_inventory_movement_reversal');
            $table->dropUnique('uq_inventory_movement_reversal');
            $table->dropColumn('reversal_of_movement_id');
        });
    }
};
