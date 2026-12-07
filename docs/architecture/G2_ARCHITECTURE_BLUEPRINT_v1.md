# ProfitLens G2 — Architecture Blueprint

Status: Draft for review. G2 IN PROGRESS. No production code is authorized by this document.
Date: 7 December 2026
Stack baseline: Flutter Android, React web, PHP 8.3+ Laravel API, MySQL 8, REST/JSON, Laravel Queue, Docker.

## 1. Purpose
Define the target architecture for a multi-tenant business intelligence SaaS. Laravel is the authoritative system of record. Web and mobile clients are presentation/capture clients. The design is a modular monolith, not microservices.

## 2. Architecture principles
1. Every tenant-owned record is workspace-scoped; branch scope applies where relevant.
2. Only validated and reviewed records can post.
3. Financial and inventory calculations are deterministic backend services.
4. AI/OCR proposes extracted values and explanations; it cannot directly post ledger entries.
5. Posted financial/inventory history is immutable; corrections use linked reversal/replacement records.
6. All retry-sensitive operations are idempotent.
7. Every insight exposes source evidence, formula/version, period, coverage and assumptions.
8. No invoice is treated as proof of payment or goods receipt.
9. Aggregate Z reports reconcile totals only; they do not create item-level stock movements.
10. Modular monolith first; extract services only after measurable need.

## 3. System context
Owner/staff use React web or Flutter Android. Both call the Laravel REST API. Laravel uses MySQL 8 for transactional records, private object storage for original files, durable queues for long-running work, and provider adapters for OCR/AI, email/notifications and (later) billing. Queue workers process extraction, imports, reconciliation, insights and exports. External provider failures must not corrupt posted business records.

## 4. Runtime components
- React: responsive dashboards, settings, review queues, charts and evidence navigation.
- Flutter: camera capture, secure local upload queue, review/approval and dashboards.
- Laravel API: authentication, authorization, tenant context, validation, domain commands, query APIs, audit and job dispatch.
- Laravel workers: OCR orchestration, imports, reconciliation, insight refresh, notifications and exports.
- MySQL: identities, workspaces, catalogues, documents, business records, ledgers, subscriptions and audit metadata.
- Private object storage: original uploads, normalized images and exports; no public buckets; short-lived authorized download URLs.
- Queue: durable jobs, bounded retries/backoff, failed-job visibility and idempotent handlers.
- Observability: structured logs, metrics, traces, queue depth, correlation IDs and audit events. Never log credentials or raw sensitive document contents.

## 5. Modular monolith boundaries
| Module | Owns |
|---|---|
| Identity & Access | users, credentials, sessions, workspace membership, roles |
| Workspace & Business | business profile, branches, locale and settings |
| Subscription & Entitlements | plans, subscriptions, feature access and usage |
| Document Intake | upload metadata, hashes, extraction versions, review state, source files |
| Catalogue | products, aliases, units, conversions, suppliers, customers, staff |
| Purchasing | purchase documents/lines, receipts and supplier returns |
| Sales | sales documents/lines, returns and Z-report reconciliation |
| Inventory Ledger | stock movements, count sessions, valuation snapshots |
| Payments & Cash | payments, receipts, accounts, allocations and bank lines |
| Expenses | expense records and evidence |
| Insights | metric definitions, snapshots, evidence links and recommendations |
| Notifications & Tasks | alerts, reminders and owner actions |
| Audit & Data Rights | audit events, export and deletion requests |

Modules own their writes. Cross-module changes use application commands/events, not direct table writes. Reporting read models may be denormalized but must retain source ownership and provenance.

## 6. Upload-to-post flow
1. Client requests upload session with workspace, optional branch, metadata and idempotency key.
2. API authorizes membership and upload permission.
3. Server verifies actual MIME/type, size, malware status and SHA-256 hash; stores immutable original.
4. Duplicate check is tenant-scoped. Exact content duplicate is blocked or explicitly linked; filename match alone is only a warning.
5. Durable job extracts fields with page/line provenance and confidence.
6. Deterministic validators check arithmetic, dates, tax, units, product/supplier mapping and conflicts.
7. User reviews exceptions and approves a specific extraction version.
8. Posting command atomically creates business records, ledger effects, idempotency result, audit and outbox event.
9. Reconciliation and insight jobs consume committed facts asynchronously.

## 7. Insight flow
Metrics read posted facts only. Coverage checks classify each feature as Available, Partial, Needs setup or Not enough data. Deterministic calculations supply all financial figures. AI may explain patterns and draft recommendations from bounded evidence. Owner sees formula, comparison window, data coverage, assumptions and source drill-down. Recommendations never execute purchases, payments, pricing or staff actions automatically.

## 8. API conventions
Base path /api/v1. JSON. UTC ISO-8601 timestamps; business timezone controls business-day grouping. Money is integer minor units plus ISO currency; quantities are fixed-precision decimal values plus explicit unit IDs. Stable error codes and correlation IDs. Cursor pagination for large collections. Writes require authorization, validation and idempotency where retry-sensitive. Workspace ID supplied by a client is a selector, never proof of authorization. Draft edits use version/ETag checks; posted ledger entries are immutable.

## 9. Transaction and consistency model
MySQL transactions protect posting. Business document, lines, inventory/payment effects as applicable, idempotency result, audit event and outbox event commit atomically. OCR/email/provider calls never run inside long DB transactions. Outbox dispatches committed events. Consumers are at-least-once and idempotent. Dashboard read models may be eventually consistent; UI shows freshness/processing state. Balances are derived from movements or updated atomically and periodically reconciled.

## 10. Deployment topology
Local Docker Compose: web, API, MySQL, worker, object-storage emulator and mail catcher. Development uses synthetic data. Staging mirrors production with test provider credentials and sanitized fixtures. Production target: TLS edge/CDN, stateless React hosting, horizontally scalable Laravel API, independent workers, managed MySQL, private object storage, centralized secrets, monitoring and backups. Environments, keys and buckets are isolated.

## 11. Reliability and scale
100,000 registered users is a planning target, not a verified capacity claim. Before sizing, define active/concurrent users, tenants, peak requests/sec, uploads/day, file sizes, retention and report workload. Design stateless API instances, independently scalable workers, queue backpressure, DB connection pooling, indexed tenant queries, object storage, rate limits and observability. Define SLO, RPO and RTO after hosting/cost decisions. Require load, soak, spike, failover and restore evidence before any scale claim.

## 12. Open decisions
First pilot vertical; workspace/business cardinality; hosting provider/region; queue and object storage provider; workload profile; opening-stock policy; tax and landed-cost treatment; decimal precision; multi-currency; languages; OCR/AI vendor retention and processing region; privacy/legal requirements; billing provider/pricing; SLO/RPO/RTO.

## 13. G2 exit criteria
Architecture diagrams, module contracts, ERD, API contracts, ledger invariants, threat model, tenant isolation design, deployment topology, capacity assumptions and decision log reviewed. Independent architecture/security review findings must be closed or explicitly accepted. This draft is not implementation approval.
