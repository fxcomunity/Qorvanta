# Hermes Laravel — KiosPanel Deployment Guide (Phase 1)

## 1. Requirements & Runtime Constraints
- **PHP**: `8.3+` with `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `curl`, `zip`, `fileinfo`
- **Database**: Existing PostgreSQL instance using dedicated schema `hermes` (`DB_SCHEMA=hermes`)
- **Queue**: `database` (with `sync` fallback when no persistent queue worker is configured)
- **Cache & Session**: `database` (no Redis required)
- **Frontend**: Built locally via `npm run build` before SFTP upload (no Node.js server required on KiosPanel)

## 2. Environment Variables (`.env`)
Configure production values on the server without committing `.env`:

```dotenv
APP_NAME=Hermes
APP_ENV=production
APP_KEY=base64:<generated-via-php-artisan-key:generate>
APP_DEBUG=false
APP_URL=https://your-domain.example

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=<existing_postgres_database>
DB_USERNAME=<postgres_username>
DB_PASSWORD=<postgres_password>
DB_SCHEMA=hermes
DB_SSLMODE=prefer

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
HERMES_QUEUE_FALLBACK=sync
```

> **Schema Isolation**: Hermes automatically ensures `CREATE SCHEMA IF NOT EXISTS "hermes"` and sets `SET search_path TO "hermes"`. No existing `public` or other application tables are modified or deleted.

## 3. SFTP Upload & Permissions
1. Run `npm run build` locally to generate `public/build/`.
2. Upload project files via SFTP (exclude `node_modules/`, `.git/`, `.env`, `tests/`).
3. Point KiosPanel document root to the `public/` directory.
4. Ensure writable permissions on:
   - `storage/` (recursive)
   - `bootstrap/cache/`
5. Never expose `.env` inside `public/`.

## 4. Database Migration & Startup Command
Never run `migrate:fresh` on production. Recommended KiosPanel startup command:

```bash
php artisan config:clear && php artisan view:clear && php artisan migrate --force && php artisan db:seed --force && php -S 0.0.0.0:${PORT:-${SERVER_PORT:-3000}} -t public
```

Or run individually:

```bash
php artisan migrate --force
php artisan db:seed --force
php artisan hermes:doctor
```

If KiosPanel provides cron/worker support for queues:

```bash
php artisan queue:work database --sleep=3 --tries=3 --max-time=3600
```

Otherwise, set `QUEUE_CONNECTION=sync` in `.env` as the initial fallback.
