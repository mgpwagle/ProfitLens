# ProfitLens

AI-assisted business intelligence for independent small businesses.

ProfitLens turns the business records owners already have—purchase invoices, sales bills, expense records, stock files and payment records—into explainable business insights and practical next actions.

## Product workflow

Capture/upload → extract → validate → owner review → post approved records → calculate → analyse → recommend → owner decides.

## Repository layout

- `apps/web` — React web dashboard.
- `apps/mobile` — Flutter Android application.
- `services/api` — Laravel REST API.
- `database` — database documentation, schema and seed assets.
- `infra` — Docker and local development infrastructure.
- `docs` — BRD, project plans, architecture and API documentation.
- `tests` — contract, integration and end-to-end test plans.
- `scripts` — developer and maintenance scripts.

## Current status

G2 is owner-approved and G3 platform-foundation work is authorized. PLAT-T001–T014 are DONE for their defined foundation scope. D1–D3 are verified by API CI runs #132/#133; D4 documentation is reconciled. D5 current workspace API RBAC/business/branch allow-lists, D6 transactional outbox/inbox with ordered retries/DLQ/health, and D7 fail-closed ClamAV scanning/quarantine/retention plus locked S3 adapter/KMS guard passed API run #48060351454. G3 overall and production/pilot readiness are NOT approved: future feature/job/cache/export/analytics scopes, provider idempotency/replay/alerts, real cloud bucket/KMS/IAM deployment, privacy/legal decisions, backup/DR and independent human reviews remain release gates.

Start with [SETUP.md](./SETUP.md), then review [BRD v1.1](./docs/BRD_v1.1.md), the [master task backlog](./docs/TASK_BACKLOG_v1.0.md), and the [P1 mock UI](./docs/mockui/README.md).

## Technology baseline

- Web: React + Vite
- Android: Flutter
- API: PHP 8.3+ / Laravel
- Database: MySQL 8
- API style: REST / JSON
- Authentication: custom opaque bearer sessions in the current API foundation; full web/mobile session lifecycle and independent security review remain pending
- Background processing: Laravel Queue
- Local infrastructure: Docker

## Product guardrails

- AI/OCR extracts and assists; deterministic backend rules validate and calculate financial and inventory records.
- An invoice is not proof of payment.
- Aggregate daily Z reports reconcile totals; they do not create item-level stock movements.
- Ambiguous extraction results require human review before posting.
- Insights must disclose source coverage, assumptions and confidence.
- Recommendations never execute purchases, payments, staff actions or price changes automatically.


## Current milestone

- [G1 execution status](docs/G1_EXECUTION_STATUS.md) — prototype direction approved; remaining browser/device/accessibility exit checks are carried forward.
- [G3 execution plan](docs/G3_EXECUTION_PLAN_v1.0.md) — P0 foundation evidence and current P1 implementation status.
- [Clickable prototype](docs/mockui/index.html)

- [G1 revalidation report](docs/reviews/G1_REVALIDATION_ARCHITECT_100_PERSONA_v1.md) — architect-lens and 100-persona durability review.
