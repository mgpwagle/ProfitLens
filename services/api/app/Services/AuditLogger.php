<?php

namespace App\Services;

use App\Repositories\AuditRepository;
use Illuminate\Support\Str;

class AuditLogger
{
    public function __construct(private readonly AuditRepository $repository)
    {
    }

    private function safeMetadata(array $metadata): array
    {
        $safe = [];
        foreach ($metadata as $key => $value) {
            if (preg_match('/password|token|secret|otp|email|phone|authorization|document|content/i', (string) $key)) {
                continue;
            }

            if (is_array($value)) {
                $safe[$key] = $this->safeMetadata($value);
            } elseif (is_scalar($value) || $value === null) {
                $safe[$key] = $value;
            }
        }

        return $safe;
    }

    public function record(string $eventType, ?string $workspaceId, ?string $actorUserId, array $metadata = []): void
    {
        $this->repository->insert([
            'id' => (string) Str::uuid(),
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actorUserId,
            'event_type' => $eventType,
            'metadata_json' => json_encode($this->safeMetadata($metadata), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            'created_at' => now(),
        ]);
    }
}
