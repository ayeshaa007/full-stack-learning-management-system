# Phase 2 — Authentication and Role Authorization

Phase 2 replaces the React app's client-side account login/signup with real Laravel API authentication using Sanctum bearer tokens and role-based authorization. The existing UI, visual design, dashboard flows, course/learning `localStorage` data, and legacy account data are preserved. Legacy plaintext credentials and legacy `Current*` sessions are **not** migrated, reused, or used for authentication.

## Architecture overview

- **Backend:** Laravel 13 API in `lms-api/`, Sanctum bearer-token mode, MySQL locally (`lms_db`), SQLite in-memory for tests.
- **API prefix:** `/api/v1` (configured in `lms-api/bootstrap/app.php`).
- **Roles:** `student`, `instructor`, `admin` stored in `users.role` (default `student`) and represented by `App\Enums\UserRole`.
- **User model:** `App\Models\User` uses `HasApiTokens`; `password` is automatically hashed by Laravel's `hashed` cast; `password` and `remember_token` are hidden. `role` is not mass assignable.
- **Response envelope:** all API success/failure responses use `App\Support\ApiResponse`:
  - Success: `{ "success": true, "message": "...", "data": ... }`
  - Failure: `{ "success": false, "message": "...", "data": null }`
- **User resource:** `App\Http\Resources\UserResource` exposes only `id`, `name`, `email`, `role`, `createdAt`.
- **Frontend:** `AuthProvider` calls the API through the existing `src/services/apiClient.js` and `src/config/env.js`, stores only the bearer token in `sessionStorage` under `lms.auth.token`, and retrieves the current user with `GET /user` on reload.

## Database migration

`lms-api/database/migrations/2026_12_18_130000_add_role_to_users_table.php` adds:

```php
users.role VARCHAR(20) NOT NULL DEFAULT 'student'
```

The default keeps any existing rows valid without rewriting or deleting data. It is additive only; no tables or databases are dropped.

## API endpoints

| Method | Path | Auth | Rate limit | Purpose |
| --- | --- | --- | --- | --- |
| `POST` | `/api/v1/register` | None (public) | `throttle:auth` (10/min per IP) | Register a `student` or `instructor` and issue a token |
| `POST` | `/api/v1/login` | None (public) | `throttle:auth` (10/min per IP) | Verify credentials and issue a token |
| `POST` | `/api/v1/logout` | `auth:sanctum` + `Authorization: Bearer <token>` | none | Revoke the current access token |
| `GET` | `/api/v1/user` | `auth:sanctum` + `Authorization: Bearer <token>` | none | Retrieve the authenticated user's safe profile |
| `GET` | `/api/v1/admin/users` | `auth:sanctum` + `role:admin` + `UserPolicy::viewAny` | none | Admin-only read-only user listing |
| `GET` | `/api/v1/health` | None | none | Existing Phase 1 liveness check |

### Registration request

```json
{
  "name": "Ada Student",
  "email": "ada@example.com",
  "password": "Secret123",
  "role": "student"
}
```

Rules (`RegisterRequest`):

- `name`: required string, max 255, trimmed.
- `email`: required valid email, max 255, trimmed and lowercased before validation; must be unique in `users`.
- `password`: required, min 8 characters, max 255, must contain letters and numbers. Stored only as a Laravel password hash.
- `role`: optional; only `student` or `instructor` are accepted. Omitted/null defaults to `student`. Any other value, especially `admin`, returns `422` and creates no user.

`201 Created` response data:

```json
{
  "user": {
    "id": 1,
    "name": "Ada Student",
    "email": "ada@example.com",
    "role": "student",
    "createdAt": "2026-12-18T13:00:00.000000Z"
  },
  "token": "<sanctum plain-text token>",
  "tokenType": "Bearer"
}
```

The plain-text token is returned only when issued by register/login. Only its hash is stored in `personal_access_tokens`.

### Login request

```json
{
  "email": "ada@example.com",
  "password": "Secret123"
}
```

- Email is trimmed/lowercased before lookup.
- Successful login returns `200` with the same `{ user, token, tokenType }` payload as registration.
- Wrong password and unknown email both return the same generic `401` response: `{ "success": false, "message": "Invalid email or password.", "data": null }`.

### Logout and current user

- `POST /api/v1/logout` deletes only `$request->user()->currentAccessToken()` and returns `200` with `data: null`. Other tokens for the same user remain valid.
- `GET /api/v1/user` returns `{ "success": true, "message": "User retrieved successfully.", "data": { ...UserResource } }` with no password, token, remember token, or verification fields.
- Missing/invalid/revoked tokens return `401` with `{ "success": false, "message": "Unauthenticated.", "data": null }`.

## Registration and admin provisioning decisions

- Public registration supports both existing signup tabs: student and instructor.
- Client input can never create an `admin` through public registration. The Form Request rejects `admin`/unknown roles with `422`, and `AuthController::register()` also enforces that only `UserRole::publicValues()` (`student`, `instructor`) may be assigned.
- No admin is seeded, and no default/demo credentials exist in the backend (`DatabaseSeeder` remains empty).
- Administrators are created only through the interactive Artisan command:

```bash
cd lms-api
php artisan admin:create
```

The command prompts for name/email if not supplied via `--name`/`--email`, and always reads the password and confirmation with hidden interactive input (never as a CLI option). It validates the same password strength/email uniqueness rules and assigns `UserRole::Admin`. No password is stored in code, `.env`, or documentation.

## Role authorization

- `App\Http\Middleware\EnsureUserHasRole` is registered as the `role` middleware alias in `bootstrap/app.php` and checks the authenticated user's role server-side, returning a `403` envelope for a role mismatch.
- `App\Policies\UserPolicy` defines `viewAny` (admin-only user listing) and `manage` (admin-only management) and is invoked via `Gate::authorize('viewAny', User::class)` in `AdminUserController`.
- `bootstrap/app.php` maps Laravel `AuthorizationException` to the standard `403` failure envelope (`You do not have permission to access this resource.`).
- `auth:sanctum` handles `401 Unauthenticated.` responses.

## Token lifecycle

1. Register/login creates a Sanctum personal access token named `auth-token` and returns its one-time plain-text value.
2. The frontend stores only that token in `sessionStorage` (`lms.auth.token`), not `localStorage`. It does not store passwords or the user profile in browser storage.
3. The frontend sends `Authorization: Bearer <token>` and `Accept: application/json` on authenticated requests via the shared `apiClient`.
4. On app load, if a token exists, `AuthProvider` calls `GET /api/v1/user` to restore the authenticated user. Any failure clears the local token.
5. Logout calls `POST /api/v1/logout` with the bearer token to revoke it server-side, then clears `sessionStorage` and React auth state even if the network call fails.
6. `sessionStorage` is scoped to the tab and cleared when the tab closes; bearer tokens are still accessible to JavaScript on the page, so production deployments should keep a strict CSP and consider HttpOnly cookie mode if the deployment becomes same-site.

## Frontend integration

Created:

- `src/Context/AuthContext.jsx` — auth context definition.
- `src/Context/AuthProvider.jsx` — current-user state, `login`, `register`, `logout`, boot-time `/user` restore.
- `src/services/authApi.js` — auth endpoints via existing `apiClient`, bearer header helper, and `sessionStorage` token helpers.

Modified:

- `src/App.jsx` — wraps providers in `AuthProvider`.
- `src/Context/StudentProvider.jsx`, `InstructorProvider.jsx`, `AdminProvider.jsx` — derive `currentUser` from `AuthContext` by role instead of legacy `Current*` keys; removed legacy credential login/signup code and the hardcoded frontend default admin; legacy `Students`/`Instructors` arrays remain available to existing dashboards.
- `src/Context/UserProvider.jsx` — calls real API login/register through `AuthProvider`, enforces matching role tab, resets password fields after success, surfaces `ApiError.message` through the existing `alert` UX.
- `src/Components/Login/Login.jsx`, `Signup/Signup.jsx` — await async auth calls, prevent double submissions; UI/CSS unchanged.
- `src/Components/RequireAuth/RequireAuth.jsx` — waits for auth initialization, redirects unauthenticated users to `/login`, redirects authenticated users away from routes for other roles.
- `src/Components/Navbar/Navbar.jsx` — reads auth user role and calls API logout.

Error handling remains centralized in `src/services/apiClient.js` (`ApiError` with backend envelope message). No duplicate API base URL config was added; all requests use `src/config/env.js` through the existing client.

## Legacy localStorage review and handling

Reviewed existing keys:

- `Students`, `Instructors`: JSON arrays of legacy accounts with `name`, `email`, `password` (plain text in legacy data).
- `Admins`: legacy array; previously defaulted to a hardcoded `admin@lms.com` / `admin123` account.
- `CurrentStudent`, `CurrentInstructor`, `CurrentAdmin`: legacy email strings used to restore browser-only sessions.
- `Courses`, `CourseProgress`, `LessonNotes`, `Discussions`, `ViewingCourseIndex`: existing LMS learning data, unchanged.

Phase 2 handling:

- No legacy key is deleted, migrated, or auto-authenticated from. `Current*` keys are ignored; `Admins` is no longer read/written or seeded with a default account; no new passwords are ever written to `localStorage` or `sessionStorage`.
- `Students`/`Instructors` remain loaded by their providers for existing dashboard statistics/removal behavior, preserving current UI functionality; newly registered API users live in the backend database and are not written into those legacy lists.
- Existing legacy plaintext credentials remain in the browser until the user manually clears site data; the app does not use them.

## Environment requirements

- Backend: PHP 8.3+, Composer, MySQL 8.x (local `lms_db`), `lms-api/.env` with `APP_KEY` and database settings; never commit `.env`. Configure `CORS_ALLOWED_ORIGINS` to trusted frontend origins (defaults to local Vite origins). Run migrations with `php artisan migrate`.
- Frontend: Node.js 20.19+ and npm. Copy `.env.example` to `.env.local` and set `VITE_API_BASE_URL=http://127.0.0.1:8000/api/v1`.
- Auth rate limit is configured in `AppServiceProvider` as the `auth` limiter: 10 requests/minute per IP.
- No default admin credentials, seeded users, or hardcoded secrets exist.

## Testing instructions

Backend (from `lms-api/`):

```bash
php artisan test
```

The suite uses SQLite in-memory (`phpunit.xml`) and covers:

- student registration, instructor registration, default student role
- admin/unknown role registration rejection
- duplicate email rejection after normalization
- invalid registration data and validation envelope
- successful login with normalized email
- wrong password / unknown email rejection
- logout revoking only the current token and subsequent `401`
- authenticated `/user` retrieval and unauthenticated rejection
- password hashing and sensitive-field exclusion
- auth rate limiting (`429`)
- role middleware and policy authorization (`401`/`403`/`200`)
- secure admin provisioning command

Frontend (from repository root):

```bash
npm run lint
npm run build
```

Local database migration check (from `lms-api/`):

```bash
php artisan migrate
php artisan migrate:status
```

## Known limitations

- Sanctum token expiration is not configured (`config/sanctum.php` expiration is `null`); tokens remain valid until logout or explicit revocation.
- No password reset/email verification flows, token refresh, or "log out all devices" endpoint yet.
- `/api/v1/admin/users` is read-only; admin user CRUD is not part of this phase.
- Legacy `Students`/`Instructors`/`Admins` localStorage data is preserved and not synchronized with backend users; existing course/learning data remains browser-local.
- The frontend currently stores bearer tokens in `sessionStorage`; production hardening should add CSP and consider HttpOnly cookie-based Sanctum mode if same-site deployment is adopted.
- Auth error alerts use the existing browser `alert` UI to avoid redesigning the existing screens.
