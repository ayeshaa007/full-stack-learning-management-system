# Phase 1 — Foundations

> Phase 2 now implements authentication and frontend auth integration on top of these foundations; see [`phase-2-authentication.md`](phase-2-authentication.md). The statements below describe the Phase 1 state and remain as a historical decision record.

Phase 1 adds the backend and integration foundations without changing the existing React UI or the browser-only LMS behavior. In Phase 1 the frontend still stored its demo data in `localStorage`; no page, route, provider, or authentication flow was migrated in that phase.

## What is included

- `lms-api/`: Laravel 13 REST API project (PHP `^8.3`, MySQL 8.4 locally).
- Laravel Sanctum installed and enabled on the `User` model (`HasApiTokens`) and `personal_access_tokens` migration.
- API routes under `/api/v1` with a consistent JSON response envelope.
- `GET /api/v1/health` liveness endpoint.
- Central API exception rendering so failures on `/api/*` use the same envelope.
- Environment-driven CORS allowing the local Vite dev origins by default.
- Local MySQL database `lms_db` configured and baseline migrations verified.
- Frontend environment config (`VITE_API_BASE_URL`) and an `ApiClient` in `src/services/apiClient.js`.
- Focused backend feature tests.

## What is intentionally not included

- No authentication endpoints (login, register, logout, password reset), registration flow, or seeded accounts.
- No default admin credentials or demo records; `DatabaseSeeder` is empty.
- No LMS business tables or business endpoints yet (courses, lessons, enrollments, payments, etc.).
- No frontend migration to the API and no changes to existing React screens, routes, auth guards, or `localStorage` keys.
- No payments or checkout integration.

## Project layout

```
.
├── src/                         Existing React frontend (unchanged UI)
│   ├── config/env.js            Frontend env access
│   └── services/apiClient.js    Fetch wrapper for the API envelope
├── .env.example                 Frontend env template (`VITE_API_BASE_URL`)
├── lms-api/                     Laravel 13 backend
│   ├── app/Http/Controllers/Api/V1/HealthController.php
│   ├── app/Support/ApiResponse.php
│   ├── bootstrap/app.php        API v1 prefix + JSON exception handling
│   ├── config/cors.php          CORS configuration
│   ├── routes/api.php           Versioned API routes
│   └── tests/Feature/           Health, error envelope, CORS, migration tests
└── docs/phase-1-foundations.md  This document
```

## Requirements

- PHP 8.3+ with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `tokenizer`, `xml`, `ctype`, `bcmath`, `dom` (present in the local Laragon PHP 8.3.30 build; `zip` is also needed when Composer extracts dist archives and is enabled with `-d extension=zip` in this local PHP setup).
- Composer 2.x.
- MySQL 8.x (locally MySQL 8.4.3 on `127.0.0.1:3306`).
- Node.js 20.19+ and npm for the existing frontend.

## Backend setup

Run these from `lms-api/` (use your PHP/Composer binaries; on this machine they live under `C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe` and `C:\laragon\bin\composer\composer.phar`).

```bash
# 1. Install PHP dependencies
composer install

# 2. Create local environment file and application key
cp .env.example .env
php artisan key:generate

# 3. Create the empty database (only if it does not exist; never drop existing data)
mysql -u root -e "CREATE DATABASE IF NOT EXISTS lms_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 4. Run baseline Laravel/Sanctum migrations
php artisan migrate

# 5. Start the API server
php artisan serve --host=127.0.0.1 --port=8000
```

`lms-api/.env` defaults to local MySQL:

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=lms_db
DB_USERNAME=root
DB_PASSWORD=
```

Use a password-protected database user outside this local Laragon setup. Never commit `.env` or real credentials.

### Local Laragon notes

PHP, Composer, and MySQL are not on the default `PATH` in this environment. Prefix commands with the Laragon binaries, for example in PowerShell:

```powershell
$env:PATH = 'C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64;' + $env:PATH
cd lms-api
php artisan migrate
php artisan test
```

Composer on this PHP build needed the bundled `zip` extension enabled explicitly:

```powershell
& 'C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe' -d extension=zip 'C:\laragon\bin\composer\composer.phar' install
```

MySQL local connection for this machine: `127.0.0.1:3306`, user `root`, empty password (local-only default; do not reuse in shared or production environments).

## API conventions

- Base prefix: `/api/v1`
- Requests/responses are JSON (`Accept: application/json`).
- Success envelope:

```json
{
  "success": true,
  "message": "Service is healthy.",
  "data": {}
}
```

- Failure envelope:

```json
{
  "success": false,
  "message": "Resource not found.",
  "data": null
}
```

All exceptions rendered for `/api/*` use the failure envelope. Validation failures return `422` with the first validation error as `message`; unauthenticated requests return `401`; unknown routes `404`; unsupported methods `405`; throttling `429`; unexpected errors `500` (debug message in local debug mode, generic message otherwise).

`ApiResponse` is the single helper for constructing responses:

```php
use App\Support\ApiResponse;

return ApiResponse::success($data, 'Message.', 200);
return ApiResponse::error('Message.', 400);
```

### Implemented endpoints

| Method | Path | Auth | Response |
| --- | --- | --- | --- |
| GET | `/api/v1/health` | None | `200` with `{ success, message, data: { status, service, api_version, timestamp } }` |

Example:

```bash
curl -i http://127.0.0.1:8000/api/v1/health
```

```json
{
  "success": true,
  "message": "Service is healthy.",
  "data": {
    "status": "ok",
    "service": "LMS API",
    "api_version": "v1",
    "timestamp": "2026-12-18T12:00:00+00:00"
  }
}
```

The health endpoint is a lightweight liveness check and does not query the database. Database connectivity is verified separately with migrations/artisan commands.

## Authentication architecture decision (Sanctum)

**Decision: use Laravel Sanctum bearer-token mode for the API foundation; cookie-based SPA session authentication is not enabled.**

Inspection of the repository showed separate development servers: the React SPA runs on Vite (`http://localhost:5173`) while the Laravel backend runs on `http://127.0.0.1:8000` (or another host in deployment). The frontend is currently entirely `localStorage`-based, and the long-term architecture treats the frontend and API as decoupled applications.

Bearer tokens fit this setup because:

- The SPA and API are separate origins and may be deployed to different hosts/domains.
- API clients other than the browser SPA (future mobile clients, scripts, integrations) can use the same `Authorization: Bearer <token>` mechanism.
- It avoids coupling the API to cookie/session domain rules and CSRF cookie handling in cross-site deployments.
- Sanctum still provides first-party token management and hashing via `personal_access_tokens`.

Trade-offs: bearer tokens must be stored carefully in the frontend (not in `localStorage` for production auth if XSS is a concern; an in-memory + refresh strategy can be decided in the auth phase), and `supports_credentials` stays `false` in CORS. If the deployment later becomes strictly same-site/same-domain, Sanctum's cookie SPA mode can be adopted deliberately, with `SANCTUM_STATEFUL_DOMAINS`, CSRF cookie handling, and credentialed CORS updated together.

What is prepared now:

- `laravel/sanctum` installed and configured (`config/sanctum.php`).
- `App\Models\User` uses `Laravel\Sanctum\HasApiTokens`.
- `personal_access_tokens` table migration exists.
- Unauthenticated requests to `auth:sanctum` routes return the standard `401` failure envelope.

What is intentionally deferred: actual login/register/logout endpoints, token issuance, roles/permissions, rate-limit tuning, and frontend auth integration. Those belong to the authentication phase.

## Database and migrations

Baseline tables created by Laravel/Sanctum only:

- `users`, `password_reset_tokens`, `sessions`
- `cache`, `cache_locks`
- `jobs`, `job_batches`, `failed_jobs`
- `personal_access_tokens`
- `migrations`

The database was created as `lms_db` (`utf8mb4` / `utf8mb4_unicode_ci`) without dropping or altering any existing database or table. No demo/seeded records are inserted.

### CORS

`lms-api/config/cors.php` allows only origins listed in `CORS_ALLOWED_ORIGINS` (default `http://localhost:5173,http://127.0.0.1:5173`), applies to `api/*` and `sanctum/csrf-cookie`, and has `supports_credentials=false` for bearer-token mode. Set the variable per environment in `.env`; never use `*` for a production allowlist.

## Frontend integration foundation

Copy `.env.example` to `.env.local` (or `.env`) and adjust if your API runs elsewhere:

```
VITE_API_BASE_URL=http://127.0.0.1:8000/api/v1
```

`src/config/env.js` reads `VITE_API_BASE_URL` (falling back to same-origin `/api/v1`). `src/services/apiClient.js` provides:

- `apiClient.get/post/put/patch/delete(path, ...)`
- JSON request/response handling and `Accept: application/json`
- `ApiError` with `status`, `data`, and `errors` for non-2xx responses
- Network failures mapped to `ApiError` with `status: 0` and a friendly message
- AbortError propagation when using `signal`

Example usage (not wired into existing screens in Phase 1):

```js
import { apiClient } from './services/apiClient';

const response = await apiClient.get('/health');
// response -> { success, message, data }
```

No existing screen, route, context provider, CSS, or `localStorage` key was modified. The only dependency cleanup was removing the direct `react-router` dependency, which was verified unused by all source imports (`react-router-dom` serves the app's routing and declares its own nested router version).

## Tests and verification

Backend:

```bash
cd lms-api
php artisan test
```

Feature tests cover:

- health endpoint success envelope and data shape
- `404` and `405` failure envelopes
- validation `422` envelope
- unauthenticated `401` envelope on an `auth:sanctum` route
- allowed-origin CORS preflight and rejection of unconfigured origins
- baseline migration tables via `RefreshDatabase` (SQLite in-memory configured by `phpunit.xml`)

MySQL migration verification was run against `lms_db`:

```bash
php artisan migrate
php artisan migrate:status
```

Frontend:

```bash
npm run lint
npm run build
```

The tests use SQLite in memory (`lms-api/phpunit.xml`) so the suite does not depend on a running MySQL server; MySQL is used for local development and was verified separately by running migrations against `lms_db`.

## Known limitations / next steps

- No business schema or endpoints; the proposed LMS schema is not created yet. Existing tables are only Laravel/Sanctum baselines.
- No auth endpoints or frontend API integration yet; existing browser auth/localStorage remains active until a later phase.
- No CI pipeline added for the new backend in this phase.
- Local toolchain quirk: Laragon PHP's `zip` extension is not enabled in `php.ini` for CLI; Composer installs from dist archives require `-d extension=zip` as shown above.
