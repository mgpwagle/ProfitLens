<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('f7_expense_alert_actions', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('workspace_id', 36);
            $table->char('business_id', 36);
            $table->string('alert_key', 80);
            $table->string('action', 32);
            $table->string('owner_note', 500)->nullable();
            $table->char('acted_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['workspace_id', 'business_id', 'alert_key'], 'uq_f7_expense_alert_action');
            $table->foreign(['workspace_id', 'business_id'], 'fk_f7_alert_action_business')
                ->references(['workspace_id', 'id'])->on('businesses');
            $table->foreign('acted_by_user_id', 'fk_f7_alert_action_actor')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f7_expense_alert_actions');
    }
};
