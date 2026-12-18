<?php

namespace App\Repositories;

use Illuminate\Support\Facades\DB;

class AuditRepository
{
    /**
     * Persist an already-sanitized audit event.
     *
     * Redaction and event policy belong to the audit service, not this repository.
     */
    public function insert(array $event): void
    {
        DB::table('audit_events')->insert($event);
    }
}
