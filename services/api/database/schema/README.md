# Database schema

The ordered Laravel migrations in `services/api/database/migrations` are the
canonical, reviewable schema source for this application. Do not maintain a
second hand-edited SQL definition here: it would drift from the migrations and
would not be a safe source for production deployments.

A MySQL schema snapshot can be generated from a fully migrated MySQL database
with:

```sh
cd services/api
php artisan migrate:fresh --force
php artisan schema:dump --database=mysql
```

Review the generated `database/schema/mysql-schema.sql` before committing it.
The migration history remains authoritative for upgrade and rollback testing.
CI must continue to test fresh migration, rollback/reapply and MySQL-specific
foreign keys/indexes against the configured MySQL service.

Seed reference/catalogue data with:

```sh
php artisan db:seed --class=Database\\Seeders\\DatabaseSeeder
```

The feature catalogue seeder is idempotent and deliberately does not enable
any paid feature for a workspace. Workspace entitlements must be granted by
the subscription/administration workflow.
