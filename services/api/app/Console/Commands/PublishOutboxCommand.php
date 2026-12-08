<?php

namespace App\Console\Commands;

use App\Events\OutboxMessagePublished;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PublishOutboxCommand extends Command
{
    protected $signature = 'profitlens:outbox-publish {--limit=50} {--lease-seconds=60}';

    protected $description = 'Publish due transactional outbox events with bounded retry and dead-letter handling.';

    public function handle(): int
    {
        $limit = max(1, min(500, (int) $this->option('limit')));
        $leaseSeconds = max(10, min(900, (int) $this->option('lease-seconds')));
        $owner = (string) Str::uuid();
        $published = 0;
        $deadLettered = 0;

        for ($i = 0; $i < $limit; $i++) {
            $event = DB::transaction(function () use ($owner, $leaseSeconds) {
                $row = DB::table('outbox_events')
                    ->where(function ($query): void {
                        $query->where(function ($pending): void {
                            $pending->where('status', 'PENDING')->where('available_at', '<=', now());
                        })->orWhere(function ($expired): void {
                            $expired->where('status', 'LEASED')->where('lease_until', '<', now());
                        });
                    })
                    // Preserve per-aggregate ordering even when multiple scheduler/worker
                    // instances claim rows concurrently. A dead-letter predecessor
                    // intentionally blocks later events until an operator replays it.
                    ->whereNotExists(function ($prior): void {
                        $prior->selectRaw('1')
                            ->from('outbox_events as prior')
                            ->whereColumn('prior.workspace_id', 'outbox_events.workspace_id')
                            ->whereColumn('prior.aggregate_type', 'outbox_events.aggregate_type')
                            ->whereColumn('prior.aggregate_id', 'outbox_events.aggregate_id')
                            ->whereColumn('prior.sequence_no', '<', 'outbox_events.sequence_no')
                            ->where('prior.status', '!=', 'PUBLISHED');
                    })
                    ->orderBy('created_at')
                    ->lock('for update skip locked')
                    ->first();

                if (! $row) {
                    return null;
                }

                $attempt = ((int) $row->attempt_count) + 1;
                DB::table('outbox_events')->where('event_id', $row->event_id)->update([
                    'status' => 'LEASED',
                    'lease_owner' => $owner,
                    'lease_until' => now()->addSeconds($leaseSeconds),
                    'heartbeat_at' => now(),
                    'attempt_count' => $attempt,
                    'first_attempt_at' => $row->first_attempt_at ?? now(),
                    'last_attempt_at' => now(),
                ]);

                return (array) $row;
            });

            if (! $event) {
                break;
            }

            try {
                $payload = json_decode((string) $event['payload'], true, 512, JSON_THROW_ON_ERROR);
                if (! is_array($payload) || ! hash_equals((string) $event['payload_hash'], hash('sha256', (string) $event['payload']))) {
                    throw new \UnexpectedValueException('Outbox payload integrity validation failed.');
                }

                Event::dispatch(new OutboxMessagePublished([
                    'event_id' => $event['event_id'],
                    'workspace_id' => $event['workspace_id'],
                    'aggregate_type' => $event['aggregate_type'],
                    'aggregate_id' => $event['aggregate_id'],
                    'aggregate_version' => (int) $event['aggregate_version'],
                    'sequence_no' => (int) $event['sequence_no'],
                    'event_type' => $event['event_type'],
                    'schema_version' => (int) $event['schema_version'],
                    'correlation_id' => $event['correlation_id'],
                    'causation_id' => $event['causation_id'],
                    'producer_module' => $event['producer_module'],
                    'payload' => $payload,
                    'payload_json' => (string) $event['payload'],
                    'payload_hash' => $event['payload_hash'],
                ]));

                DB::table('outbox_events')->where('event_id', $event['event_id'])
                    ->where('status', 'LEASED')->where('lease_owner', $owner)
                    ->update([
                        'status' => 'PUBLISHED',
                        'published_at' => now(),
                        'lease_owner' => null,
                        'lease_until' => null,
                        'heartbeat_at' => now(),
                    ]);
                $published++;
            } catch (Throwable $exception) {
                $attempt = (int) $event['attempt_count'] + 1;
                $dead = $attempt >= 12;
                if ($dead) {
                    $deadLettered++;
                }
                $delay = min(86400, 30 * (2 ** min(10, max(0, $attempt - 1))));
                DB::table('outbox_events')->where('event_id', $event['event_id'])
                    ->where('status', 'LEASED')->where('lease_owner', $owner)
                    ->update([
                        'status' => $dead ? 'DEAD_LETTER' : 'PENDING',
                        'available_at' => now()->addSeconds($delay),
                        'lease_owner' => null,
                        'lease_until' => null,
                        'last_failure_class' => $exception::class,
                        'last_failure_code' => 'PUBLISH_FAILED',
                        'sanitized_last_error' => 'Outbox publish failed; inspect protected application logs.',
                        'dead_lettered_at' => $dead ? now() : null,
                    ]);
                Log::error('Outbox event delivery failed.', [
                    'event_id' => $event['event_id'],
                    'exception_class' => $exception::class,
                    'attempt' => $attempt,
                    'dead_lettered' => $dead,
                ]);
            }
        }

        $this->line(json_encode(['published' => $published, 'dead_lettered' => $deadLettered, 'checked_at' => now()->toISOString()], JSON_THROW_ON_ERROR));

        return $deadLettered > 0 ? self::FAILURE : self::SUCCESS;
    }
}
