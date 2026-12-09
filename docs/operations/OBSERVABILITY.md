# ProfitLens Observability and Queue Operations

## Purpose and scope

This runbook describes the API request correlation and database-queue health signals currently implemented for the development foundation. It is not a production monitoring service or an alert-delivery guarantee.

## Request correlation

- Every HTTP request receives a correlation ID.
- A caller-provided `X-Request-ID` is accepted only when it contains 1–64 ASCII letters, digits, dots, underscores, colons or hyphens. Invalid values are replaced with a generated UUID.
- The response returns the accepted/generated ID in `X-Request-ID`, including handled exception responses. The header is exposed through CORS for browser clients.
- Application log context carries `correlation_id` for the request and is cleared after the request to avoid leaking context between long-lived worker requests.
- Completion events include method, path, response status, workspace ID when resolved and elapsed milliseconds.
- The request middleware failure event includes method, path, exception class and elapsed milliseconds. In production, Laravel's default exception reporter is replaced with a class-only structured event; exception messages and stack traces are suppressed to avoid leaking customer content. Local/test environments retain framework diagnostics. Request/response bodies, query strings, bearer tokens, cookies, passwords and email addresses are never added by the request middleware.
- The default stderr formatter is Monolog JSON. Override `LOG_STDERR_FORMATTER` only with a reviewed formatter class.

Use the returned request ID when correlating an API response with container logs:

```bash
docker compose --env-file infra/docker/.env -f infra/docker/docker-compose.yml logs --since=15m api
```

Do not paste unredacted logs into public tickets or chat. Treat workspace IDs and request IDs as operational metadata.

## Queue and event health

The `profitlens:queue-health` command reports only aggregate operational counters:
- Pending database queue jobs and oldest pending age.
- Failed queue jobs.
- Outbox pending, leased, expired-lease and dead-letter counts.
- Inbox sequence gaps, retries and dead letters.

It never prints job payloads, exception messages or event payloads. It exits non-zero when configured thresholds are exceeded, when failed jobs exist, or when event processing has gaps/retries/dead letters. Unsupported queue/failed-job drivers fail closed and emit a critical structured log.

The Laravel scheduler runs the check every five minutes with defaults of 100 pending jobs and 300 seconds oldest age. A failed scheduled check emits a critical log event. The local Docker scheduler must be running for this check to execute.

Run a manual check:

```bash
docker compose --env-file infra/docker/.env -f infra/docker/docker-compose.yml exec api php artisan profitlens:queue-health --max-pending=100 --max-age=300
```

A non-zero exit code requires an operator to inspect the queue worker, failed jobs, outbox publisher and inbox consumer state. Do not delete or replay failed business events without checking idempotency and aggregate sequence.

## Health endpoints

- `GET /api/v1/health/live`: process liveness; deliberately does not depend on MySQL.
- `GET /api/v1/health/ready`: current readiness check for MySQL connectivity.

Queue health is a separate scheduled/CLI check. A green database readiness endpoint does not prove that the queue worker, scheduler, private object storage or external providers are healthy.

## Production alerting still required

Before production, configure an approved log/metrics destination and alert routes for at least:
- API 5xx rate and latency (including p95/p99).
- Readiness failures and MySQL connection saturation.
- Worker/scheduler heartbeat absence.
- Queue depth and oldest-job age thresholds.
- Failed jobs, outbox expired leases/dead letters, inbox sequence gaps/retries/dead letters.
- Upload scan failures, storage capacity and backup freshness/restore failures.

The repository currently emits structured logs and local queue-health signals; it does not provision an external log aggregation service, metrics backend, paging destination, on-call rotation or alert acknowledgement workflow. Those require the owner's infrastructure/provider and incident-ownership decisions.

## Operational acceptance evidence

Record the environment, command, timestamp, exit code, sanitized output, alert delivery evidence and operator for each drill. Do not mark OPS-02 complete until production-like alert delivery and recovery/incident exercises have been independently verified.
