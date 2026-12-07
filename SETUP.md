# ProfitLens — Developer Setup

**Status:** G3 P0 API foundation is being implemented directly on `main`. The Laravel API, MySQL migrations, identity/session endpoints and basic workspace membership boundary are present; the web/mobile clients and full production controls remain pending.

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

## 6. Current API setup and next implementation sequence

The Laravel API is in `services/api`. Follow `services/api/README.md` for local environment setup, the separate `EMAIL_LOOKUP_KEY`, health routes and identity endpoints. Install dependencies with `composer install` after cloning; the CI pipeline commits the validated Composer lockfile after its first successful run.

The local Docker Compose stack is now present for the API, MySQL 8.4 and a database queue worker. It is a developer environment only; it is not a production deployment. Complete role-permission matrix, email verification/OTP, private tenant-scoped object storage, retry/outbox reliability, React and Flutter clients, and end-to-end/device validation remain open.

Do not copy production credentials into the repository. Keep local secrets in ignored `.env` files and provide only safe placeholders in any future `.env.example` files.

## 7. Configuration principles

- MySQL 8 is the selected database.
- Laravel is the system of record for business, inventory, payment and subscription data.
- React and Flutter must not calculate authoritative financial balances independently.
- Use Laravel queues for OCR, imports and other long-running tasks.
- Store uploaded source files in object storage; keep file metadata and extracted values in MySQL.
- Use tenant-scoped authorization for every business record and file.
- Verify payment webhooks and enforce feature entitlements on the server; client-side tab hiding is not security.
- Do not treat invoice totals as cash movements.
- Do not post OCR results until validation and required owner review are complete.

## 8. Prototype

The current P1 mock UI is a static HTML prototype and does not require Node, PHP, Docker or credentials.

Open `docs/mockui/index.html` in a modern browser, or use the repository's configured static hosting when available. See [mock UI instructions](./docs/mockui/README.md).

All values in the prototype are illustrative. No backend, persistence, authentication or live payment processing is connected.

## 9. Environment and security

- Never commit API keys, database passwords, access tokens, signing secrets or real customer documents.
- Use separate development, staging and production environments.
- Encrypt transport traffic in deployed environments.
- Apply least-privilege access and tenant isolation.
- Record audit events for imports, corrections, posting, exports and subscription changes.
- Provide backup and restore procedures before any production data is accepted.

## 10. Current implementation boundary

The API foundation and initial migrations are implemented, but this is not a production-ready service. React and Flutter clients, Docker Compose, full RBAC, verification/reset flows, private storage, queue reliability, full tenant isolation across every data path, backup/restore and independent security review remain open. Do not connect production customer data.
