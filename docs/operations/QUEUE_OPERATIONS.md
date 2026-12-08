# Queue worker and failure operations

## Runtime policy

- Queue connection: database; jobs are dispatched after the surrounding database transaction commits.
- Worker timeout: 90 seconds. Database reservation/retry window: 120 seconds (must remain greater than worker timeout).
- Worker attempts: 3; retry delay: 10 seconds. Individual jobs may define bounded `$tries`, `$backoff` arrays and `$timeout`.
- Exhausted jobs are persisted in Laravel's `failed_jobs` table using UUID identifiers.
- The Compose worker restarts automatically and is bounded to 256 MiB worker memory and one-hour worker lifetime.

## Operator commands (run inside the API container)

- Publish due transactional outbox events: `php artisan profitlens:outbox-publish --limit=50 --lease-seconds=60`. The command claims due/expired leases in a short DB transaction, verifies the payload hash, dispatches `App\\Events\\OutboxMessagePublished`, acknowledges only its own lease, retries with bounded exponential backoff and moves events to `DEAD_LETTER` after 12 attempts. Delivery is at-least-once; consumers must use `InboxProcessor` so consumer effects and the PROCESSED marker commit in one transaction. The publisher is an event-dispatch boundary, not proof that any external provider was delivered.

- Producer usage: call `OutboxService::append(...)` inside the same `DB::transaction()` as the authoritative business write. The service allocates a per-aggregate sequence under a row lock, stores a versioned envelope and payload hash, and rejects sensitive/raw-document payload keys. Never call an external provider inside the producer transaction.

- Consumer usage: `InboxProcessor::process($consumerName, $event, $effect)` deduplicates `(consumer,event_id)`, holds sequence gaps, and atomically commits the consumer effect, inbox PROCESSED state and aggregate cursor. A handler must keep all local business effects on the same database connection/transaction.

- Health/monitor summary: `php artisan profitlens:queue-health --max-pending=100 --max-age=300`. It reads the active queue connection, database connection, jobs table and queue name from `config/queue.php`, and reads the failed-job driver/connection/table from the same configuration. It prints configured identifiers and aggregate counts only; exits non-zero if thresholds are exceeded or any failed job remains. Database queue monitoring is supported; unsupported queue or failed-job drivers fail closed with a diagnostic. Connect this exit code to the host monitoring/alerting system.

- Inspect failed jobs: `php artisan queue:failed`.
- Queue health also reports aggregate outbox pending/leased/expired-lease/dead-letter counts and inbox retry/sequence-gap counts. It exits non-zero for expired leases, dead letters or sequence gaps; connect the command to external monitoring for alert delivery.
- Outbox event delivery: `php artisan profitlens:outbox-publish --limit=50 --lease-seconds=60`. The command uses MySQL 8 `FOR UPDATE SKIP LOCKED`, verifies payload hashes, dispatches `OutboxMessagePublished`, acknowledges its lease, retries with bounded exponential backoff and dead-letters after 12 attempts. A non-zero exit indicates a newly dead-lettered event. Consumers must use `InboxProcessor` for idempotency and aggregate ordering. This is local application event dispatch, not proof of external provider delivery.
- Retry one reviewed job: `php artisan queue:retry <uuid>`.
- Retry all only after reviewing the failure cause: `php artisan queue:retry all`.
- Remove one resolved failure record: `php artisan queue:forget <uuid>`.
- Restart workers after deployment: `php artisan queue:restart`.

Never paste full failed-job payloads or exception traces into public tickets; they may contain serialized business context. Review only with authorized operator access and redact identifiers and document data.

## Job authoring rules

1. Every job must be safe to retry. Use a stable idempotency key and a unique constraint or transactional state transition before external side effects.
2. Include the workspace identifier explicitly and scope every query by it; never trust a tenant identifier supplied only inside an unvalidated payload.
3. Re-check that the workspace is active when the job executes. Authorization at dispatch time is not sufficient.
4. Use database transactions for state transitions; external calls need an outbox/inbox or provider idempotency key.
5. Do not serialize bearer tokens, raw uploaded documents, credentials or unnecessary PII into job payloads.
6. Define bounded retries/backoff and a terminal failure path. A retry must not duplicate ledger postings, payments, notifications or exports.

## Remaining production gates

The database queue, transactional outbox/inbox, ordered consumer cursor, retry/backoff and dead-letter foundations are implemented and covered by SQLite and MySQL feature tests. The outbox publisher is scheduled every minute; queue health reports pending/expired leases, dead letters, inbox retries and sequence gaps.

Still required before production: provider-specific idempotency keys and adapters, authorized dual-person replay workflow, external alert delivery for DLQ/sequence gaps, monitored production worker/scheduler supervision, backup/restore evidence and load/soak validation. The current event publisher dispatches Laravel application events; it does not by itself prove delivery to an external provider. The local Compose worker/scheduler are development infrastructure, not production hosting.
