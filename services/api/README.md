# ProfitLens API

Laravel 12 REST API foundation. Requires PHP 8.3+, Composer 2 and MySQL 8.

## Local setup

```bash
cp .env.example .env
composer install
php artisan key:generate
# Generate a separate lookup HMAC key and place it in EMAIL_LOOKUP_KEY:
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
# Configure DB_* in .env for a local MySQL 8 instance.
php artisan migrate
php artisan serve
```

Never reuse `APP_KEY` as `EMAIL_LOOKUP_KEY`. Store both in a secret manager outside local development. Email ciphertext is encrypted with Laravel's application key; the separate HMAC key supports equality lookup without storing plaintext email.

## Health endpoints

- `GET /up` — Laravel framework liveness.
- `GET /api/v1/health/live` — API liveness; does not depend on MySQL.
- `GET /api/v1/health/ready` — readiness; returns 503 when MySQL is unavailable.

## Identity endpoints

- `POST /api/v1/auth/register` — creates an account; password is hashed and email encrypted.
- `POST /api/v1/auth/login` — issues a random bearer token; only its SHA-256 hash is stored.
- `POST /api/v1/auth/logout` — revokes the current session.
- `GET /api/v1/auth/sessions` — lists the caller's active sessions.
- `DELETE /api/v1/auth/sessions/{sessionId}` — revokes one of the caller's own sessions.
- `GET /api/v1/me` — returns the authenticated account profile.
- `GET /api/v1/workspaces` — lists active workspace memberships.
- `GET /api/v1/workspace/context` — requires a valid bearer token and `X-Workspace-ID` for an active workspace membership.

Authentication routes are rate-limited. Tokens expire after 30 days. Passwords and raw bearer tokens are never stored. Use TLS in deployed environments.

## Migration baseline

Versioned Laravel migrations establish workspace, user, membership, business, branch, auth-session and audit-event tables. CI runs a clean MySQL 8 migration, rollback and forward migration. The G2 SQL draft remains a design/CI reference, not a production migration.

## Current security and delivery boundary

Workspace access is denied unless the authenticated user has an active membership and the workspace itself is active. The P0 foundation does not yet implement the complete role-permission matrix, email verification/OTP/password reset, cross-business/branch policies, queue/storage tenant boundaries or production key management. Do not connect real customer data or expose the API publicly until those controls and independent security review are complete.
