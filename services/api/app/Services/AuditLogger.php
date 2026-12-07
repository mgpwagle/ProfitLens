<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuditLogger
{
    public function record(string $eventType, ?string $workspaceId, ?string $actorUserId, array $metadata = []): void
    {
        DB::table('audit_events')->insert([
            'id' => (string) Str::uuid(),
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actorUserId,
            'event_type' => $eventType,
            'metadata_json' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
