# ProfitLens — Developer Setup

**Status:** G3 platform foundation started. These instructions describe the current target setup; application packages and services are being implemented in controlled slices.

## 1. Prerequisites

Install the following tools before implementation begins:

- Git
- Docker Desktop with Docker Compose
- Node.js LTS and npm
- PHP 8.3 or newer
- Composer 2
- MySQL 8 (Docker is preferred for local development)
- Flutter stable SDK and Android Studio for Android development

Verify installations:

```bash
git --version
docker --version
docker compose version
node --version
npm --version
php --version
composer --version
flutter --version
```

## 2. Clone the repository

```bash
git clone https://github.com/mgpwagle/ProfitLens.git
cd ProfitLens
```

## 3. Repository structure

```text
ProfitLens/
├── apps/
│   ├── web/                 # React + Vite dashboard
│   └── mobile/              # Flutter Android app
├── services/
│   └── api/                 # Laravel REST API
├── database/
│   ├── schema/              # Schema documentation / exports
│   └── seeds/               # Development seed data
├── infra/
│   └── docker/              # Docker Compose and service configuration
├── docs/
│   ├── architecture/        # Architecture and technical decisions
│   ├── api/                 # API contracts
│   ├── decisions/            # Architecture decision records
│   └── mockui/               # P1 clickable prototype
├── scripts/                  # Developer utility scripts
├── tests/
│   ├── contract/
│   ├── integration/
│   └── e2e/
├── README.md
└── SETUP.md
```

## 4. Planned local development sequence

The scaffold intentionally does not contain generated application packages yet. Once the P1 prototype and product requirements are approved, implementation should proceed in this order:

1. **API:** Create the Laravel application in `services/api`; configure environment variables, Sanctum, queues and health checks.
2. **Database:** Configure MySQL 8; add versioned Laravel migrations and deterministic seed data.
3. **Web:** Create the React + Vite application in `apps/web`; connect it to the REST API through a typed API client.
4. **Mobile:** Create the Flutter application in `apps/mobile`; use the same REST API and authentication model.
5. **Infrastructure:** Add Docker Compose, health checks, persistent local database storage and documented service ports under `infra/docker`.
6. **Quality:** Add API contract, integration and end-to-end tests before connecting real customer data.

Do not copy production credentials into the repository. Keep local secrets in ignored `.env` files and provide only safe placeholders in any future `.env.example` files.

## 5. Configuration principles

- MySQL 8 is the selected database.
- Laravel is the system of record for business, inventory, payment and subscription data.
- React and Flutter must not calculate authoritative financial balances independently.
- Use Laravel queues for OCR, imports and other long-running tasks.
- Store uploaded source files in object storage; keep file metadata and extracted values in MySQL.
- Use tenant-scoped authorization for every business record and file.
- Verify payment webhooks and enforce feature entitlements on the server; client-side tab hiding is not security.
- Do not treat invoice totals as cash movements.
- Do not post OCR results until validation and required owner review are complete.

## 6. Prototype

The current P1 mock UI is a static HTML prototype and does not require Node, PHP, Docker or credentials.

Open `docs/mockui/index.html` in a modern browser, or use the repository's configured static hosting when available. See [mock UI instructions](./docs/mockui/README.md).

All values in the prototype are illustrative. No backend, persistence, authentication or live payment processing is connected.

## 7. Environment and security

- Never commit API keys, database passwords, access tokens, signing secrets or real customer documents.
- Use separate development, staging and production environments.
- Encrypt transport traffic in deployed environments.
- Apply least-privilege access and tenant isolation.
- Record audit events for imports, corrections, posting, exports and subscription changes.
- Provide backup and restore procedures before any production data is accepted.

## 8. Current implementation boundary

This commit creates folders and project documentation only. It does **not** claim that React, Flutter, Laravel, MySQL, Docker services, migrations, CI pipelines or production APIs are already running.
