# G2 Workload, SLO and Capacity Model v1

Status: planning hypothesis only. No benchmark or capacity claim. 100,000 registered users does not mean 100,000 concurrent users.

## Initial workload envelope (owner must approve or replace)
| Dimension | Planning hypothesis | Evidence |
|---|---:|---|
| Registered accounts | 100,000 | Product target only |
| Monthly active users | 15,000 | Pilot telemetry/forecast |
| Peak concurrent users | 1,500 | Load profile |
| API throughput | 150 requests/sec for 15 min; 300 burst | Load test |
| Uploads | 20,000 documents/day | Synthetic document mix |
| Maximum source file | 50 MiB | API/object-store enforcement |
| Average source file | 2 MiB | Pilot distribution |
| OCR jobs | 10,000/day; burst 20/min | Provider quota/queue test |
| Concurrent reports | 300 | Worker/DB benchmark |
| Retained source data | 2 TiB initial planning cap | Cost model |
| Availability | 99.5% monthly MVP proposal | Monitoring/incident records |
| Ordinary read latency | p95 < 500 ms | Load test |
| Ordinary write latency | p95 < 1 s excluding async commands | Load test |
| Queue delay | p95 < 2 min normal; degraded state above 10 min | Queue telemetry |
| RPO | <= 15 min proposal | PITR drill |
| RTO | <= 4 hours proposal | Restore exercise |

Numbers are placeholders for engineering sizing, not commitments or advertised capacity. Owner must approve active/concurrent profile, growth, budget, data region and service levels.

## Scaling boundaries
- Laravel API is stateless; web sessions use shared session storage, never local process memory.
- MySQL primary is transactional system of record. Read replicas only after measured pressure and explicit stale-read semantics.
- Queue workers separated by document/OCR, ledger commands, insights/reports and notifications. Ledger commands have reserved capacity and aggregate ordering.
- Private object storage stores immutable source objects and multipart parts. Private docs are never put on a public CDN.
- Cache keys include workspace and authorization scope.
- Autoscale by queue age, CPU, memory and DB saturation; cap worker concurrency to protect MySQL and provider quotas.
- Per-workspace quotas and provider budgets prevent noisy-neighbour exhaustion.

## SLO definitions and release gates
Availability = successful eligible requests / eligible requests, excluding planned maintenance and client errors. API latency measured by route class. Queue latency = accepted_at to first_started_at; completion latency separately. Durability measured by command reconciliation and restore verification, not uptime.

Tests: staged 10/50/100/150% peak; 8-hour 70% soak; 3x spike; tenant skew; upload/OCR burst; DB deadlock and pool exhaustion; queue crash/duplicate/DLQ replay; DB failover/object-store interruption; PITR plus object manifest restore; cost report at target and 2x. None has been run.


## Reconciled upload/OCR capacity assumptions — v2
The 20,000 uploads/day and 10,000 OCR jobs/day are separate workload classes, not contradictory one-to-one assumptions. Planning hypothesis: up to 20,000 intake records/day, with at most 10,000 eligible files routed to OCR (remaining records may be structured CSV/XLS imports, duplicate/rejected/unsupported files or user-staged records). This 50% routing ratio is a sizing placeholder only and must be replaced with pilot telemetry. Average rates: 20,000 intakes/day ≈ 13.9/minute; 10,000 OCR jobs/day ≈ 6.9/minute. Burst target remains 20 OCR jobs/minute, subject to provider quotas and cost caps. Never accept a file into OCR solely because it was uploaded.

Before load testing, record:
- per-file size distribution and page count p50/p95/p99 by document type;
- extraction provider/model, pages/minute, retry rate, abstention and cost/document;
- DB connection budget = API pool + queue pools + admin reserve, with total below MySQL max_connections and operational headroom;
- per-tenant skew (top 1%, top 10 tenants), queue age, storage growth and report concurrency;
- monthly cost ceiling approved by owner, split into DB, compute, queue, storage/egress, OCR/AI, email/monitoring and backup.
No cloud provider, region, concurrency, SLO, RPO/RTO or monthly spend is approved by this model. Do not advertise 100k-user capacity until measured.
