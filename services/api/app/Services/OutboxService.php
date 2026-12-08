<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

class OutboxService
{
    private const FORBIDDEN_KEYS = [
        'password', 'token', 'access_token', 'refresh_token', 'api_key', 'secret', 'authorization', 'document_bytes',
        'raw_document', 'file_contents', 'payment_credentials', 'mfa_secret',
    ];

    public function append(
        string $workspaceId,
        string $aggregateType,
        string $aggregateId,
        int $aggregateVersion,
        string $eventType,
        array $payload,
        string $producerModule,
        string $classification = 'INTERNAL',
        bool $containsPersonalData = false,
        string $retentionClass = 'BUSINESS',
        ?string $correlationId = null,
        ?string $causationId = null,
        int $schemaVersion = 1,
    ): string {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Outbox events must be appended inside the producer database transaction.');
        }
        if ($aggregateVersion < 1 || $schemaVersion < 1 || $aggregateType === '' || $aggregateId === '' || $eventType === '') {
            throw new InvalidArgumentException('The outbox event envelope is incomplete.');
        }

        $this->assertSafePayload($payload);
        $encoded = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $sequenceKey = [
            'workspace_id' => $workspaceId,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
        ];
        DB::table('outbox_sequences')->insertOrIgnore($sequenceKey + ['last_sequence' => 0]);
        $sequence = DB::table('outbox_sequences')->where($sequenceKey)->lockForUpdate()->first();
        $nextSequence = ((int) $sequence->last_sequence) + 1;
        DB::table('outbox_sequences')->where($sequenceKey)->update(['last_sequence' => $nextSequence]);

        $eventId = (string) Str::uuid();
        $now = now();
        DB::table('outbox_events')->insert([
            'event_id' => $eventId,
            'workspace_id' => $workspaceId,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'aggregate_version' => $aggregateVersion,
            'sequence_no' => $nextSequence,
            'event_type' => $eventType,
            'schema_version' => $schemaVersion,
            'occurred_at_utc' => $now,
            'recorded_at_utc' => $now,
            'correlation_id' => $correlationId,
            'causation_id' => $causationId,
            'producer_module' => $producerModule,
            'payload' => $encoded,
            'payload_hash' => hash('sha256', $encoded),
            'classification' => $classification,
            'contains_personal_data' => $containsPersonalData,
            'retention_class' => $retentionClass,
            'status' => 'PENDING',
            'available_at' => $now,
            'created_at' => $now,
        ]);

        return $eventId;
    }

    private function assertSafePayload(array $payload): void
    {
        $walk = function (array $values) use (&$walk): void {
            foreach ($values as $key => $value) {
                if (is_string($key) && in_array(strtolower($key), self::FORBIDDEN_KEYS, true)) {
                    throw new InvalidArgumentException('Sensitive values and raw documents are forbidden in outbox payloads.');
                }
                if (is_array($value)) {
                    $walk($value);
                }
            }
        };
        $walk($payload);
    }
}
