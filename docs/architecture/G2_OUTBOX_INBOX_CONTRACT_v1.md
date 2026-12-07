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


## Required persisted envelope and worker state (schema must match before implementation)

The event envelope is persisted as first-class columns, not only nested JSON. Required outbox columns: event_id, workspace_id, aggregate_type/id/version/sequence, event_type, schema_version, occurred_at_utc, recorded_at_utc, correlation_id, causation_id, producer_module, payload, payload_hash, classification, contains_personal_data, retention_class, status, available_at, lease_owner, lease_until, heartbeat_at, attempt_count, first_attempt_at, last_attempt_at, published_at, last_failure_class, last_failure_code, sanitized_last_error, dead_lettered_at, replay_count, replayed_by, replay_reason, created_at. Payload schema is versioned and hash-verified.

Inbox persists consumer_key + event_id unique key, workspace_id, aggregate identity/version/sequence, received_at, processing_state, processed_at, result_hash, last_failure_class/code, retry_after, sequence_gap_since and effect_reference. Consumer business effect and inbox completion commit in one transaction. Duplicate event IDs return the prior result. For ordered aggregates, sequence N+1 is held until N is committed; a gap timeout raises an operator-visible incident and never skips silently.

Lease protocol: claim and lease mutation in a short transaction with SKIP LOCKED; worker heartbeat extends only its own unexpired lease; expired lease may be reclaimed; publish acknowledgement is idempotent. Every state transition records attempt/failure metadata. DLQ replay reuses event_id and is separately authorized/audited. Financial command events are never silently expired.

The current base SQL table definitions are abbreviated and do not yet persist all fields above. Treat this contract as a required schema change, not evidence that the current DDL implements it. Before G2 closure, update the canonical SQL/ERD and prove duplicate, sequence-gap, lease-expiry, poison-message and replay behaviour with MySQL 8 integration tests.


## SQL persistence alignment update

The base schema contract now includes an additive DDL section for the persisted event envelope, producer/correlation metadata, classification, retention, heartbeat, retry/failure, publish and replay audit fields. Inbox rows now support pending/leased/retry/sequence-gap/processed/dead-letter states, leases, retries, failures and consumer effect references. The migration order is: create base outbox/inbox tables, then apply the additive ALTER statements. Do not deploy the ALTER block until the base tables exist and the full schema has been consolidated and tested.

Required runtime transaction remains: consumer effect + inbox PROCESSED marker in one transaction. The processed_at column is nullable until successful processing. Ordered consumers must compare the expected aggregate sequence under a per-aggregate lock; a gap is held, not skipped.
