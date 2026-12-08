<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class QueueHealthCommand extends Command
{
    protected $signature = 'profitlens:queue-health {--max-pending=100} {--max-age=300}';

    protected $description = 'Report queue depth, oldest pending age and failed-job count without exposing payloads.';

    public function handle(): int
    {
        $pending = DB::table('jobs')->count();
        $oldestCreatedAt = DB::table('jobs')->min('created_at');
        $oldestAgeSeconds = $oldestCreatedAt === null
            ? 0
            : max(0, now()->timestamp - (int) $oldestCreatedAt);
        $failed = DB::table('failed_jobs')->count();

        $summary = [
            'queue' => 'database:default',
            'pending_jobs' => $pending,
            'oldest_pending_age_seconds' => $oldestAgeSeconds,
            'failed_jobs' => $failed,
            'checked_at' => now()->toISOString(),
        ];
        $this->line(json_encode($summary, JSON_THROW_ON_ERROR));

        if (
            $pending > (int) $this->option('max-pending')
            || $oldestAgeSeconds > (int) $this->option('max-age')
            || $failed > 0
        ) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
