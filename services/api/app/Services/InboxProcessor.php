<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

class InboxProcessor
{
    /**
     * Apply a consumer effect exactly once per consumer/event inside the local database.
     * Returns false for a duplicate or an event held behind a sequence gap.
     */
    public function process(string $consumerName, array $event, callable $effect): bool
    {
        $required = ['event_id', 'workspace_id', 'aggregate_type', 'aggregate_id', 'aggregate_version', 'sequence_no'];
        foreach ($required as $field) {
            if (! array_key_exists($field, $event)) {
                throw new \InvalidArgumentException('Inbox event envelope is incomplete.');
            }
        }

        if ($consumerName === '') {
            throw new \InvalidArgumentException('Inbox consumer name is required.');
        }
        if (isset($event['payload_json'], $event['payload_hash']) && ! hash_equals((string) $event['payload_hash'], hash('sha256', (string) $event['payload_json']))) {
            throw new \InvalidArgumentException('Inbox event payload integrity validation failed.');
        }

        $cursorKey = [
            'consumer_name' => $consumerName,
            'workspace_id' => $event['workspace_id'],
            'aggregate_type' => $event['aggregate_type'],
            'aggregate_id' => $event['aggregate_id'],
        ];

        try {
            return DB::transaction(function () use ($consumerName, $event, $effect, $cursorKey): bool {
                if (! DB::table('workspaces')->where('id', $event['workspace_id'])->where('status', 'ACTIVE')->lockForUpdate()->first() === null) {
                    throw new \\InvalidArgumentException('Inbox events require an active workspace context.');
                }
                DB::table('inbox_cursors')->insertOrIgnore($cursorKey + [
                    'last_sequence' => 0,
                    'updated_at' => now(),
                ]);
                $cursor = DB::table('inbox_cursors')->where($cursorKey)->lockForUpdate()->first();
                $existing = DB::table('inbox_events')->where('consumer_name', $consumerName)
                    ->where('event_id', $event['event_id'])->lockForUpdate()->first();

                if ($existing && in_array($existing->processing_state, ['PROCESSED', 'DEAD_LETTER'], true)) {
                    return false;
                }
                if ($existing && $existing->processing_state === 'RETRY' && $existing->retry_after !== null && now()->lt($existing->retry_after)) {
                    return false;
                }

                $expected = ((int) $cursor->last_sequence) + 1;
                if ((int) $event['sequence_no'] !== $expected) {
                    $values = [
                        'consumer_name' => $consumerName,
                        'event_id' => $event['event_id'],
                        'workspace_id' => $event['workspace_id'],
                        'aggregate_type' => $event['aggregate_type'],
                        'aggregate_id' => $event['aggregate_id'],
                        'aggregate_version' => $event['aggregate_version'],
                        'sequence_no' => $event['sequence_no'],
                        'received_at' => now(),
                        'processing_state' => 'SEQUENCE_GAP',
                        'sequence_gap_since' => $existing?->sequence_gap_since ?? now(),
                    ];
                    if ($existing) {
                        DB::table('inbox_events')->where('id', $existing->id)->update($values);
                    } else {
                        DB::table('inbox_events')->insert($values);
                    }

                    return false;
                }

                $values = [
                    'consumer_name' => $consumerName,
                    'event_id' => $event['event_id'],
                    'workspace_id' => $event['workspace_id'],
                    'aggregate_type' => $event['aggregate_type'],
                    'aggregate_id' => $event['aggregate_id'],
                    'aggregate_version' => $event['aggregate_version'],
                    'sequence_no' => $event['sequence_no'],
                    'received_at' => $existing?->received_at ?? now(),
                    'processing_state' => 'PROCESSING',
                    'attempt_count' => ((int) ($existing?->attempt_count ?? 0)) + 1,
                    'first_attempt_at' => $existing?->first_attempt_at ?? now(),
                    'last_attempt_at' => now(),
                    'dead_lettered_at' => null,
                    'sequence_gap_since' => null,
                    'retry_after' => null,
                    'last_failure_class' => null,
                    'last_failure_code' => null,
                ];
                if ($existing) {
                    DB::table('inbox_events')->where('id', $existing->id)->update($values);
                } else {
                    DB::table('inbox_events')->insert($values);
                }

                $effectResult = $effect($event);

                $resultHash = hash('sha256', json_encode($effectResult, JSON_THROW_ON_ERROR | JSON_PARTIAL_OUTPUT_ON_ERROR));
                DB::table('inbox_events')->where('consumer_name', $consumerName)
                    ->where('event_id', $event['event_id'])->update([
                        'processing_state' => 'PROCESSED',
                        'processed_at' => now(),
                        'result_hash' => $resultHash,
                    ]);
                DB::table('inbox_cursors')->where($cursorKey)->update([
                    'last_sequence' => $event['sequence_no'],
                    'updated_at' => now(),
                ]);

                return true;
            });
        } catch (\\InvalidArgumentException $exception) {
            // Invalid or suspended tenant context is a hard rejection, not a retryable consumer failure.
            throw $exception;
        } catch (Throwable $exception) {
            // Persist only a sanitized class/code after the failed effect transaction rolls back.
            $previous = DB::table('inbox_events')->where('consumer_name', $consumerName)->where('event_id', $event['event_id'])->first();
            $attempt = ((int) ($previous?->attempt_count ?? 0)) + 1;
            $deadLettered = $attempt >= 12;
            DB::table('inbox_events')->updateOrInsert(
                ['consumer_name' => $consumerName, 'event_id' => $event['event_id']],
                [
                    'workspace_id' => $event['workspace_id'],
                    'aggregate_type' => $event['aggregate_type'],
                    'aggregate_id' => $event['aggregate_id'],
                    'aggregate_version' => $event['aggregate_version'],
                    'sequence_no' => $event['sequence_no'],
                    'received_at' => now(),
                    'processing_state' => $deadLettered ? 'DEAD_LETTER' : 'RETRY',
                    'attempt_count' => $attempt,
                    'first_attempt_at' => $previous?->first_attempt_at ?? now(),
                    'last_attempt_at' => now(),
                    'dead_lettered_at' => $deadLettered ? now() : null,
                    'last_failure_class' => $exception::class,
                    'last_failure_code' => 'CONSUMER_EFFECT_FAILED',
                    'retry_after' => $deadLettered ? null : now()->addSeconds(min(86400, 30 * (2 ** min(10, max(0, $attempt - 1))))),
                ],
            );

            throw $exception;
        }
    }
}
