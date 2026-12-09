<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class QueueHealthCommand extends Command
{
    protected $signature = 'profitlens:queue-health {--max-pending=100} {--max-age=300}';

    protected $description = 'Report configured queue depth, oldest pending age and failed-job count without exposing payloads.';

    public function handle(): int
    {
        $connectionName = (string) config('queue.default');
        $connection = config("queue.connections.{$connectionName}", []);
        $driver = $connection['driver'] ?? $connectionName;

        if ($driver !== 'database') {
            $unsupported = [
                'queue_connection' => $connectionName,
                'queue_driver' => $driver,
                'monitor_supported' => false,
                'reason' => 'Queue health depth monitoring currently supports database queue connections only.',
                'checked_at' => now()->toISOString(),
            ];
            Log::critical('ops.queue_health.unsupported_configuration', $unsupported);
            $this->line(json_encode($unsupported, JSON_THROW_ON_ERROR));

            return self::FAILURE;
        }

        $queueConnection = $connection['connection'] ?: config('database.default');
        $jobsTable = $connection['table'] ?? 'jobs';
        $queueName = $connection['queue'] ?? 'default';
        $jobs = DB::connection($queueConnection)->table($jobsTable)->where('queue', $queueName);
        $pending = (clone $jobs)->count();
        $oldestCreatedAt = (clone $jobs)->min('created_at');
        $oldestAgeSeconds = $oldestCreatedAt === null
            ? 0
            : max(0, now()->timestamp - (int) $oldestCreatedAt);

        $failedConfig = config('queue.failed', []);
        $failedDriver = $failedConfig['driver'] ?? null;
        if (in_array($failedDriver, ['null', null, false], true)) {
            $failed = 0;
        } elseif (in_array($failedDriver, ['database', 'database-uuids'], true)) {
            $failedConnection = $failedConfig['database'] ?? config('database.default');
            $failedTable = $failedConfig['table'] ?? 'failed_jobs';
            $failed = DB::connection($failedConnection)->table($failedTable)->count();
        } else {
            $unsupported = [
                'queue_connection' => $connectionName,
                'queue_driver' => $driver,
                'queue' => $queueName,
                'jobs_table' => $jobsTable,
                'failed_jobs_driver' => $failedDriver,
                'monitor_supported' => false,
                'reason' => 'Configured failed-job driver is not supported by this health command.',
                'checked_at' => now()->toISOString(),
            ];
            Log::critical('ops.queue_health.unsupported_configuration', $unsupported);
            $this->line(json_encode($unsupported, JSON_THROW_ON_ERROR));

            return self::FAILURE;
        }

        $outboxPending = DB::table('outbox_events')->where('status', 'PENDING')->count();
        $outboxLeased = DB::table('outbox_events')->where('status', 'LEASED')->count();
        $outboxExpiredLeases = DB::table('outbox_events')->where('status', 'LEASED')->where('lease_until', '<', now())->count();
        $outboxDeadLetter = DB::table('outbox_events')->where('status', 'DEAD_LETTER')->count();
        $inboxSequenceGaps = DB::table('inbox_events')->where('processing_state', 'SEQUENCE_GAP')->count();
        $inboxRetry = DB::table('inbox_events')->where('processing_state', 'RETRY')->count();
        $inboxDeadLetter = DB::table('inbox_events')->where('processing_state', 'DEAD_LETTER')->count();

        $summary = [
            'queue_connection' => $connectionName,
            'queue_driver' => $driver,
            'queue' => $queueName,
            'jobs_table' => $jobsTable,
            'pending_jobs' => $pending,
            'oldest_pending_age_seconds' => $oldestAgeSeconds,
            'failed_jobs_table' => $failedDriver === null || $failedDriver === 'null'
                ? null
                : ($failedConfig['table'] ?? 'failed_jobs'),
            'failed_jobs' => $failed,
            'outbox_pending' => $outboxPending,
            'outbox_leased' => $outboxLeased,
            'outbox_expired_leases' => $outboxExpiredLeases,
            'outbox_dead_letter' => $outboxDeadLetter,
            'inbox_sequence_gaps' => $inboxSequenceGaps,
            'inbox_retry' => $inboxRetry,
            'inbox_dead_letter' => $inboxDeadLetter,
            'monitor_supported' => true,
            'checked_at' => now()->toISOString(),
        ];
        $healthy = ! (
            $pending > (int) $this->option('max-pending')
            || $oldestAgeSeconds > (int) $this->option('max-age')
            || $failed > 0
            || $outboxExpiredLeases > 0
            || $outboxDeadLetter > 0
            || $inboxSequenceGaps > 0
            || $inboxRetry > 0
            || $inboxDeadLetter > 0
        );
        Log::log($healthy ? 'info' : 'critical', 'ops.queue_health.checked', $summary);
        $this->line(json_encode($summary, JSON_THROW_ON_ERROR));

        return $healthy ? self::SUCCESS : self::FAILURE;
    }
}
