<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('f7_expenses', function (Blueprint $table): void {
            $table->dateTime('reversed_at', 6)->nullable();
            $table->char('reversed_by_user_id', 36)->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->foreign('reversed_by_user_id', 'fk_f7_expense_reverser')
                ->references('id')->on('users');
            $table->index(['workspace_id', 'business_id', 'status', 'expense_date'], 'ix_f7_expenses_lifecycle');
        });
    }

    public function down(): void
    {
        Schema::table('f7_expenses', function (Blueprint $table): void {
            $table->dropForeign('fk_f7_expense_reverser');
            $table->dropIndex('ix_f7_expenses_lifecycle');
            $table->dropColumn(['reversed_at', 'reversed_by_user_id', 'reversal_reason']);
        });
    }
};
