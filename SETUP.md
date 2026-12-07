# ProfitLens — Developer Setup

**Status:** G3 P0 identity/tenant/audit foundation is implemented. G3 P1 API, Docker, React and Flutter foundations are in progress and require CI/runtime evidence. This repository is not production-ready.

## 1. Prerequisites

- Git
- Docker Desktop with Docker Compose v2
- Node.js 22+ and npm
- PHP 8.3+ and Composer 2 (for API development outside Docker)
- Flutter stable SDK and Android Studio (for Android development)

## 2. Clone the repository

```bash
git clone https://github.com/mgpwagle/ProfitLens.git
cd ProfitLens
```

## 3. Repository structure

```text
ProfitLens/
├── apps/web/                 # React + Vite client foundation
├── apps/mobile/              # Flutter Android client foundation
├── services/api/             # Laravel REST API
├── infra/docker/             # Local API, MySQL and worker stack
├── database/                 # Schema documentation and seeds
├── docs/                     # BRD, architecture, API and task plans
├── tests/                    # Contract, integration and E2E plans
├── README.md
└── SETUP.md
```

## 4. Start the local API, MySQL and worker

Create local-only environment files:

```bash
cp infra/docker/.env.example infra/docker/.env
cp services/api/.env.example services/api/.env
```

Edit `infra/docker/.env` and set distinct strong values for `DB_PASSWORD` and `DB_ROOT_PASSWORD`. In `services/api/.env`, set a unique Laravel `APP_KEY` and a separate random `EMAIL_LOOKUP_KEY` of at least 32 characters. Never commit either file or reuse the application key as the email lookup key.

With PHP/Composer installed locally, install API dependencies and generate the application key:

```bash
cd services/api
composer install
php artisan key:generate
cd ../..
```

The Docker Compose stack also runs the API migrations at startup. Start it from the repository root:

```bash
docker compose --env-file infra/docker/.env -f infra/docker/docker-compose.yml up --build -d
```

Local endpoints:
- API: `http://localhost:8000/api/v1`
- Liveness: `http://localhost:8000/api/v1/health/live`
- Readiness: `http://localhost:8000/api/v1/health/ready`
- MySQL host port: `127.0.0.1:3307`

The named volume `profitlens_mysql_data` persists local database data. Follow logs:

```bash
docker compose --env-file infra/docker/.env -f infra/docker/docker-compose.yml logs -f api worker mysql
```

Stop the stack without deleting data:

```bash
docker compose --env-file infra/docker/.env -f infra/docker/docker-compose.yml down
```

To intentionally delete the local database volume, add `-v` to `down`. The worker is a local database-queue process; production retry/backoff, outbox recovery and failed-job operations are not complete.

## 5. Run the web client

```bash
cd apps/web
npm install
npm run dev
```

Open `http://localhost:5173`. The default API base URL is `http://localhost:8000/api/v1`; override it with `VITE_API_BASE_URL` in a local `.env` file if needed. This is only a platform status screen, not the complete ProfitLens dashboard.

## 6. Run the Android client

Install Flutter stable and Android Studio. Generate the Android platform scaffolding once:

```bash
cd apps/mobile
flutter create --platforms=android --project-name=profitlens_mobile .
flutter pub get
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1
```

Android emulator uses `10.0.2.2` to reach the host machine. For a physical device, provide an API URL reachable from that device. The Flutter app currently verifies API liveness only; login, workspace selection and business workflows are not yet connected.

## 7. Quality checks

API:

```bash
cd services/api
composer install
vendor/bin/pint --test
vendor/bin/phpunit
```

Web:

```bash
cd apps/web
npm install
npm run build
```

Android:

```bash
cd apps/mobile
flutter pub get
flutter analyze
flutter test
flutter build apk --debug
```

GitHub Actions workflows are defined under `.github/workflows`. Do not mark a task complete until its workflow and required runtime/device checks have passed.

## 8. Product and security guardrails

- MySQL 8 is the selected database.
- Laravel is the source of truth for business, inventory, payment and subscription records.
- React and Flutter must not calculate authoritative financial balances independently.
- AI/OCR extraction is untrusted input; deterministic validation and required owner review precede posting.
- An invoice is not proof of payment.
- Aggregate daily Z reports reconcile totals; they do not create item-level stock movements.
- Use tenant-scoped authorization for every business record, job, cache key and file.
- Never commit API keys, passwords, access tokens, signing secrets or real customer documents.
- Keep local secrets in ignored `.env` files; use secret management and TLS in deployed environments.

## 9. Current implementation boundary

G3 P1 work is in progress, not complete. Full RBAC, email verification/OTP/password reset, private tenant-scoped object storage, durable retry/outbox/failure monitoring, complete business/branch authorization, authenticated web/mobile flows, backups/restore, load testing, privacy/legal approvals and independent specialist security review remain open.

Do not connect production customer data or expose a public production API until the relevant gates are closed.
