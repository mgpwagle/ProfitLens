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

        $cursorKey = [
            'consumer_name' => $consumerName,
            'workspace_id' => $event['workspace_id'],
            'aggregate_type' => $event['aggregate_type'],
            'aggregate_id' => $event['aggregate_id'],
        ];

        try {
            return DB::transaction(function () use ($consumerName, $event, $effect, $cursorKey): bool {
                DB::table('inbox_cursors')->insertOrIgnore($cursorKey + [
                    'last_sequence' => 0,
                    'updated_at' => now(),
                ]);
                $cursor = DB::table('inbox_cursors')->where($cursorKey)->lockForUpdate()->first();
                $existing = DB::table('inbox_events')->where('consumer_name', $consumerName)
                    ->where('event_id', $event['event_id'])->lockForUpdate()->first();

                if ($existing && $existing->processing_state === 'PROCESSED') {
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

                $effect($event);

                $resultHash = hash('sha256', json_encode(['event_id' => $event['event_id'], 'consumer' => $consumerName], JSON_THROW_ON_ERROR));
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
        } catch (Throwable $exception) {
            // Persist only a sanitized class/code after the failed effect transaction rolls back.
            DB::table('inbox_events')->updateOrInsert(
                ['consumer_name' => $consumerName, 'event_id' => $event['event_id']],
                [
                    'workspace_id' => $event['workspace_id'],
                    'aggregate_type' => $event['aggregate_type'],
                    'aggregate_id' => $event['aggregate_id'],
                    'aggregate_version' => $event['aggregate_version'],
                    'sequence_no' => $event['sequence_no'],
                    'received_at' => now(),
                    'processing_state' => 'RETRY',
                    'last_failure_class' => $exception::class,
                    'last_failure_code' => 'CONSUMER_EFFECT_FAILED',
                    'retry_after' => now()->addSeconds(30),
                ],
            );

            throw $exception;
        }
    }
}
