# G2 Capacity, Deployment and Operations Model

Status: Planning model only. No hosting vendor selected; no load test performed.
Date: 7 December 2026

## 1. Capacity target and assumptions

100,000 registered accounts is a product planning target, not a capacity claim. User-approved workload data is not yet available. Use these provisional envelopes for architecture sizing and test design; replace them with pilot telemetry before production procurement.

| Envelope | Registered | Monthly active | Peak concurrent | API peak RPS | Uploads/day | Mean file size |
|---|---:|---:|---:|---:|---:|---:|
| Pilot | 1,000 | 300 | 50 | 10 | 100 | 3 MB |
| Base planning | 100,000 | 20,000 | 1,000 | 150 | 2,000 | 5 MB |
| Stress | 100,000 | 40,000 | 3,000 | 400 | 6,000 | 8 MB |

These are scenario inputs, not forecasts. Base raw upload volume is about 10 GB/day before derivatives, replication and retention. OCR pages/document, retry rate, report complexity, read/write mix, geographic distribution and retention are unknown and must be measured. Avoid multiplying every registered account by peak behavior.

## 2. Provisional service objectives

Proposed targets for owner review:
- Monthly API availability: 99.5% initially; exclude announced maintenance only under published policy.
- API latency: p95 < 500 ms and p99 < 1.5 s for ordinary non-reporting reads/writes, excluding upload transfer and asynchronous processing.
- Upload accepted/queued: p95 < 3 s after object upload completes, excluding external client transfer.
- Extraction completion: target p95 < 5 minutes for normal small documents; provider-dependent and not a contractual guarantee.
- Queue age: alert when oldest normal-priority job > 2 minutes; critical queue thresholds tuned from pilot.
- Data durability: no acknowledged posting may be lost; RPO target ≤ 15 minutes for infrastructure disaster planning, with transactional backup/PITR design.
- Recovery: provisional RTO ≤ 4 hours for core API/database; object recovery and provider dependencies separately measured.
- Security incident response, maintenance windows and support hours require owner/commercial approval.

## 3. Logical deployment topology

Public edge/CDN/WAF → stateless Laravel API instances → managed MySQL primary (read replicas only after measurement) and Redis/cache/queue backend; separate worker pools for upload scanning, OCR/extraction, imports, reconciliation, insight generation and exports; private object storage with lifecycle/versioning; centralized secrets, logs, metrics, traces and alerting.

React static assets are CDN-hosted. Flutter clients call the same versioned API. API and worker pools scale independently. No direct database access from clients. No public object bucket.

## 4. Workload isolation and backpressure

- Separate queues by workload class and priority; long OCR/export work cannot starve user-facing notification or posting events.
- Per-tenant concurrency and daily usage limits prevent a single tenant from exhausting provider or worker capacity.
- Bound file size, page count, image dimensions, decompression ratio, extraction tokens, retry count and job runtime.
- Apply queue backpressure: pause/defer low-priority insight refresh when backlog exceeds thresholds; never drop committed posting/outbox events.
- Cache only derived/read data with tenant + branch + entitlement + metric-version dimensions; invalidate on relevant source events.
- Use database connection pooling/proxy only after validating Laravel worker connection lifecycle and transaction behavior.
- Use read replicas only for explicitly stale-tolerant queries; posting, authorization and entitlement decisions read authoritative primary.
- Large reports/exports run asynchronously and return status resources.

## 5. Scaling sequence

1. Pilot: single region, managed MySQL, private object store, one or more API instances, separate worker pool, managed Redis/queue if chosen.
2. Growth: horizontal API and worker scaling, queue classes, cache, query/index tuning, DB connection limits, object lifecycle and cost quotas.
3. High scale: read replicas for eligible analytics, reporting read models, partition/archive only on measured need, regional edge/CDN, possible analytics warehouse.
4. Consider service extraction or tenant database sharding only with measured bottleneck, operational capability and migration plan.

## 6. Cost model inputs (no vendor pricing asserted)

Monthly cost model must include:
- API/worker compute by CPU/RAM-hours and autoscaling headroom;
- MySQL storage, IOPS, backup/PITR and replica cost;
- object storage originals, derivatives, exports, versioning and egress;
- OCR/AI per page/token/request, retries and fallback provider;
- queue/cache, CDN/WAF, email/SMS/notifications;
- monitoring/log retention, security scanning and support;
- data residency, tax and payment processing where relevant.

Use a cost-per-active-workspace and cost-per-1,000-pages metric. Establish plan quotas only after representative vendor tests and gross-margin analysis. Never assume unlimited OCR/AI usage.

## 7. Observability

Every request/job has correlation ID, workspace-safe pseudonymous tenant key, actor ID where appropriate, operation, latency, outcome and retry count. Logs exclude raw documents, credentials, access tokens, full email contents and sensitive personal data. Metrics include API p50/p95/p99, error rate, DB pool saturation, slow queries, queue depth/age, job retries/dead letters, provider latency/error/cost, upload rejection, storage growth, cache hit rate and tenant quota utilization.

Alert on sustained SLO burn, DB connection saturation, replication lag, queue age, failed backup, storage access anomalies, provider outage and unusual tenant usage. Audit events are distinct from operational logs.

## 8. Backup, disaster recovery and runbooks

- Encrypted automated backups, point-in-time recovery, object versioning and separate IAM/failure domains.
- Document DB + object metadata consistency and object restoration procedure.
- Restore drill validates users, tenant records, source object retrieval, ledgers, audit, idempotency and outbox replay.
- Runbooks: provider outage, queue backlog, dead-letter replay, DB saturation, storage outage, compromised credentials, tenant data incident, failed deployment, backup restore and billing webhook outage.
- Deployments use staged migration, health checks, rollback strategy and backward-compatible schema changes. Never run destructive migrations without verified backup and recovery plan.

## 9. Required performance test plan

- Workload generator with tenant skew (large, median and small tenants), branch distribution and realistic read/write mix.
- Load ramp to base envelope; sustain 60 minutes; stress to 2x peak; soak 8–24 hours; burst/spike and queue-drain test.
- Measure p50/p95/p99, error rates, DB locks/slow queries, connection pool, queue age, storage throughput, OCR cost and per-tenant fairness.
- Test concurrent posting, stock contention, idempotency, allocation contention and report queries under load.
- Failure injection: kill API instance, worker, queue broker, DB failover, object storage timeout and provider outage.
- Restore drill from backup and verify ledger invariants, file retrieval and no duplicate outbox effects.
- Exit only when agreed SLOs pass and bottlenecks have owners/remediation. Record actual instance sizes, DB tier, config, dataset and scripts.

## 10. Owner decisions still required

Confirm pilot vertical, real active/concurrent/upload profile, availability and latency targets, RPO/RTO, hosting provider/region, object/queue/cache providers, retention, provider data-processing terms and budget. No 100,000-user readiness statement until SCALE-T004 evidence passes.


## G2 remediation — quantified planning hypothesis
See G2_WORKLOAD_SLO_MODEL_v1.md for proposed 100k registered / 15k MAU / 1.5k peak concurrent sizing envelope, API throughput, upload/OCR/report volume, latency, availability, RPO/RTO and test stages. These are not approved commitments or proven capacity. Owner must approve or replace each assumption and budget; load/soak/spike/tenant-skew/failover/restore tests remain unrun.
