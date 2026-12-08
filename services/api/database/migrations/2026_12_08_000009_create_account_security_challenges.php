<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_security_challenges', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('user_id', 36);
            $table->string('purpose', 32);
            $table->char('token_hash', 64)->unique();
            $table->dateTime('expires_at', 6);
            $table->dateTime('consumed_at', 6)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->dateTime('created_at', 6);
            $table->index(['user_id', 'purpose', 'consumed_at'], 'ix_account_challenges_user_purpose');
            $table->index(['purpose', 'expires_at'], 'ix_account_challenges_expiry');
            $table->foreign('user_id', 'fk_account_challenge_user')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_security_challenges');
    }
};
