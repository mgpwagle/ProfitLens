# ProfitLens — Local Docker Setup

**Scope:** Start the React web app, Laravel API, MySQL 8 database, queue worker and scheduler with one Docker Compose command. This is a local development/test environment, not a production deployment.

## 1. Requirements

- Git
- Docker Desktop (or Docker Engine) with Docker Compose v2
- No local PHP, Composer, Node.js or MySQL installation is required for the Docker workflow.

## 2. Clone and prepare environment files

Run from the repository root:

```bash
git clone https://github.com/mgpwagle/ProfitLens.git
cd ProfitLens

cp infra/docker/.env.example infra/docker/.env
cp services/api/.env.example services/api/.env
```

Edit `infra/docker/.env` and replace both database passwords with different strong local passwords. Then edit `services/api/.env`:

- Set `APP_KEY` to a generated Laravel key.
- Set `EMAIL_LOOKUP_KEY` to a different random secret (at least 32 characters).
- Set `DB_PASSWORD` to exactly the same value as `DB_PASSWORD` in `infra/docker/.env`.

Generate values without installing PHP locally (run each command and copy its output):

```bash
docker run --rm php:8.3-cli-alpine php -r "echo 'base64:'.base64_encode(random_bytes(32)), PHP_EOL;"
docker run --rm php:8.3-cli-alpine php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Use the first output for `APP_KEY` and the second for `EMAIL_LOOKUP_KEY`. Do not reuse either secret as a database password. These local `.env` files are ignored by Git; never commit them.

## 3. Build and start the complete stack

From the repository root:

```bash
docker compose --env-file infra/docker/.env -f infra/docker/docker-compose.yml up --build -d
```

Compose starts MySQL and waits for its health check, builds and starts the API, runs Laravel migrations automatically, then starts the web client, queue worker and scheduler.

Check service status:

```bash
docker compose --env-file infra/docker/.env -f infra/docker/docker-compose.yml ps
```

Follow logs:

```bash
docker compose --env-file infra/docker/.env -f infra/docker/docker-compose.yml logs -f mysql api web worker scheduler
```

## 4. Open ProfitLens and verify the API

- Web app: http://localhost:5173
- API base: http://localhost:8000/api/v1
- API liveness: http://localhost:8000/api/v1/health/live
- API readiness (includes MySQL check): http://localhost:8000/api/v1/health/ready
- MySQL from a desktop DB client: host `127.0.0.1`, port `3307`, database `profitlens`, username `profitlens`, password = `DB_PASSWORD` from `infra/docker/.env`.

Inside Docker, Laravel connects to host `mysql` on port `3306`. Do not use `localhost` or host port `3307` in the API container. The web browser uses `http://localhost:8000/api/v1`; this is intentionally different from the API-to-MySQL Docker network address.

## 5. Useful commands

Restart after changing application code or Docker build configuration:

```bash
docker compose --env-file infra/docker/.env -f infra/docker/docker-compose.yml up --build -d
```

Stop containers but keep database data:

```bash
docker compose --env-file infra/docker/.env -f infra/docker/docker-compose.yml down
```

Stop and permanently delete the local database volume (destructive — all local DB data will be lost):

```bash
docker compose --env-file infra/docker/.env -f infra/docker/docker-compose.yml down -v
```

Open a Laravel shell:

```bash
docker compose --env-file infra/docker/.env -f infra/docker/docker-compose.yml exec api php artisan
```

Run migrations manually if needed:

```bash
docker compose --env-file infra/docker/.env -f infra/docker/docker-compose.yml exec api php artisan migrate:status
```

Connect to MySQL CLI inside the database container:

```bash
docker compose --env-file infra/docker/.env -f infra/docker/docker-compose.yml exec mysql mysql -u profitlens -p profitlens
```

## 6. Run web/API checks

```bash
cd apps/web
npm install
npm test
npm run build
```

For API checks outside the stack, use PHP 8.3+ and Composer 2, then run:

```bash
cd services/api
composer install
vendor/bin/pint --test
vendor/bin/phpunit
```

The Compose runtime health checks verify API database readiness and web HTTP readiness. CI remains the source of truth for automated code quality and integration checks; local startup does not constitute production approval.

## 7. Android emulator

The Flutter client can reach the API on the host using:

```bash
cd apps/mobile
flutter pub get
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1
```

For a physical Android device, use the computer's LAN IP address for port `8000` and ensure the firewall permits access. The current Flutter foundation verifies API liveness; full business workflows are not yet connected.

## 8. Current implementation boundary

MySQL 8 is the local source database and Laravel is the API. This stack is for development/testing only. Full authentication recovery/session lifecycle, future feature-level tenant scopes, production cloud storage/KMS/IAM, external queue delivery guarantees, backup/restore/DR, load/soak tests, privacy/legal approvals and independent specialist security review remain release gates. Do not use production customer data or expose this stack publicly.


## Local account-security email testing (G3 P2 AUTH-01)

The Docker development stack includes Mailpit so verification and password-reset messages can be tested without sending real email.

- Mailpit inbox: http://localhost:8025
- SMTP is internal to the Compose network (mailpit:1025).
- API and queue worker use the local SMTP service automatically.
- Start the queue worker with the full Compose stack; it delivers queued verification and recovery messages.
- Do not use Mailpit or the development mail configuration for production. Configure a real transactional email provider and verify SPF, DKIM, DMARC, bounce handling and deliverability before production.
