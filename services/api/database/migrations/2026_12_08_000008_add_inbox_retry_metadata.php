<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_events', function (Blueprint $table): void {
            $table->unsignedInteger('attempt_count')->default(0)->after('processing_state');
            $table->dateTime('first_attempt_at', 6)->nullable()->after('processed_at');
            $table->dateTime('last_attempt_at', 6)->nullable()->after('first_attempt_at');
            $table->dateTime('dead_lettered_at', 6)->nullable()->after('last_attempt_at');
        });
    }

    public function down(): void
    {
        Schema::table('inbox_events', function (Blueprint $table): void {
            $table->dropColumn(['attempt_count', 'first_attempt_at', 'last_attempt_at', 'dead_lettered_at']);
        });
    }
};
