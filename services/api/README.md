# ProfitLens API

Laravel 12 REST API foundation. Requires PHP 8.3+, Composer 2 and MySQL 8.

## Local setup

```bash
cp .env.example .env
composer install
php artisan key:generate
# Configure DB_* in .env for your local MySQL 8 instance.
php artisan migrate
php artisan serve
```

## Health endpoints

- `GET /up` — Laravel framework liveness.
- `GET /api/v1/health/live` — process/API liveness; does not depend on MySQL.
- `GET /api/v1/health/ready` — readiness; returns 503 when MySQL is unavailable.

## Migration baseline

The first migration establishes the identity/tenant root tables only: workspaces, users, workspace memberships, businesses and branches. Domain tables will be added as ordered Laravel migrations after the canonical design is reconciled. The G2 SQL draft is a design/CI reference, not a production migration.

## Security boundary

No registration/login endpoints, authentication middleware, tenant policies, file uploads or business posting commands are exposed yet. Do not connect real customer data or production credentials to this foundation.
