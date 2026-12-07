# G2 Outbox / Inbox Contract v1

Status: proposed implementation contract; database isolation and fault-injection tests pending.

## Event envelope
Immutable event contains event_id UUIDv7, event_type, schema_version, occurred_at_utc, recorded_at_utc, workspace_id, aggregate_type, aggregate_id, aggregate_version, sequence_no, correlation_id, causation_id, producer_module, payload, payload_hash, classification, contains_personal_data and retention_class. Secrets and raw source documents are forbidden in event payloads. Payload references are private and tenant-scoped.

## Transactional producer
In one MySQL transaction: lock aggregate in stable order; validate state/version and authorization; apply business write and immutable ledger effects; insert idempotency result; insert audit event; insert outbox row with next aggregate sequence; commit. No provider call inside the transaction.

## Claim, lease and delivery
- Claim rows in short transactions using SELECT FOR UPDATE SKIP LOCKED (MySQL 8); set lease_owner, lease_until, attempt_count and heartbeat_at, then commit.
- Handler runs outside claim transaction and must be idempotent.
- Lease heartbeat extends only while the worker owns a healthy job. Expired lease permits reclaim.
- Delivery is at-least-once. Consumers deduplicate by event_id and enforce aggregate sequence.
- Inbox unique key is (consumer_name, event_id), inserted in the same transaction as consumer effects.
- If sequence N+1 arrives before N, hold/retry; never apply out of order for ordered aggregate event types.

## Retry and poison policy
- Exponential backoff with full jitter.
- Retry transient DB/provider/network/429/5xx errors.
- Permanent schema/business errors go to dead-letter with sanitized failure code.
- Max attempts 12; max ordinary job age 24h. Financial posting commands never silently expire and always have visible terminal state.
- DLQ retains event metadata, failure class, attempts, first/last failure, replay eligibility and operator action audit.
- Replay re-delivers the same event_id; never creates a new financial command or ledger movement.
- Operator retry/quarantine/non-replayable action is reasoned and audited; financial events require dual approval.

## Reconciliation and fault tests
Reconcile committed commands to outbox events and consumer effects. Alert on stale leases, sequence gaps, unconsumed inbox, DLQ age, duplicate attempts and terminal-state mismatch. Test crash before/after commit, publish-before-ack, duplicate/out-of-order events, lease expiry, worker restart, poison payload, provider 429, DB deadlock, DLQ replay and tenant ID tampering. Prove no duplicate posting or cross-tenant effects.
