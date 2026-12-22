# Phase 10 — Security Hardening, Performance & Production Readiness

Phase 10 audited the existing Phase 1–9 LMS (Laravel API in `lms-api/` and React/Vite frontend) without changing code during the audit, classified verified findings, and remediated the justified security and production-readiness issues with regression tests. No tables were dropped or reset, no data was seeded/truncated, no existing Phase 1–9 feature was removed, and no commit, push or deployment was performed.

---

## Audit scope

- Authentication, Sanctum bearer-token lifecycle, account/role status, password handling and token storage.
- Authorization and IDOR checks across policies, Form Requests, route middleware and ownership scoping.
- Validation, mass assignment and resource/data exposure (including paid lesson material).
- Payment webhooks, order/coupon/payment integrity, enrollment and certificate access/issuance.
- Notification deduplication, email queueing and failure behavior.
- Rate limiting and abuse resistance on public, authenticated, certificate and webhook endpoints.
- SQL/query performance, N+1 risks and index coverage for existing query paths.
- Frontend secrets, unsafe rendering and production build configuration.
- Logging, error envelopes, debug configuration and production deployment prerequisites.
- Composer and npm dependency advisories.

---

## Verified findings and remediation

| Severity | Finding (pre-fix evidence) | Impact | Remediation |
| --- | --- | --- | --- |
| **Critical** | Public course detail returned paid lesson content. `GET /api/v1/courses/{course}` eager-loaded `modules.lessons` in `app/Http/Controllers/Api/V1/CourseController.php` and `CourseResource`/`CourseModuleResource`/`LessonResource` (`app/Http/Resources/LessonResource.php`) serialized `contentUrl`, `contentBody` and `resourceUrl` without checking authorization. | Anyone could read video/link URLs and article bodies of paid lessons from the public course detail JSON without enrolling or signing in. | Lesson content is now opt-in at resource construction time: `LessonResource` defaults to omitting `contentUrl`/`contentBody`/`resourceUrl`; `CourseModuleResource` and `CourseResource` propagate an explicit `includeLessonContent` flag; public `CourseController@show` uses the secure default, while `LearningController::content` and `InstructorCourseController`/`InstructorModuleController`/`InstructorLessonController` pass `true` for authorized enrolled/instructor contexts. Public metadata (title, description, contentType, duration, position) is unchanged. |
| **High** | Sanctum tokens never expired. `config/sanctum.php` had `'expiration' => null`, and `AuthController` issued tokens on every login/registration without any scheduled pruning. | A leaked or stolen bearer token remained valid indefinitely unless the user logged out that exact token. | Default bounded expiration of 7 days (`10,080` minutes) in `config/sanctum.php`, configurable with `SANCTUM_EXPIRATION_MINUTES` and clamped to at least 1 minute (cannot disable via empty/zero/negative config). Added daily `sanctum:prune-expired --hours=24` schedule in `routes/console.php`. Regression tests cover rejection after 7 days and pruning of expired tokens while keeping active tokens. |
| **High** | Queued notification email swallowed delivery failures and could dispatch before commit. `SendNotificationEmail` caught/reported every `Throwable` with no retry settings; `NotificationService::notify()` dispatched email inside DB transactions; `config/queue.php` database connection had `'after_commit' => false`. | Failed emails would never be retried by the queue worker, and an email job could run before the transaction committed (or for rolled-back work). | `SendNotificationEmail` now declares `$tries = 3` and backoff `[60, 300, 900]` seconds and lets failures propagate so queue workers retry/mark failed jobs. `NotificationService` dispatches with `->afterCommit()` and catches dispatch-level exceptions only to report them, so the already-persisted in-app notification and business operation are never blocked. Database queue connection now uses `'after_commit' => true`. Tests verify retry configuration, exception propagation, non-blocking in-app persistence on sync dispatch failure, and no job/notification left behind after transaction rollback. |
| **Medium/High** | Rate limiting existed only on `/register` and `/login` (`throttle:auth`, 10/min/IP in `AppServiceProvider.php`). Public catalog/search/suggestions/related/reviews/questions, certificate verification, signed payment webhooks and all authenticated endpoints had no route-level throttling. | Unbounded scraping/enumeration, credential-stuffing beyond login, certificate-code enumeration and webhook/API abuse. | Added `config/throttling.php` with env-tunable per-minute limits and named limiters in `AppServiceProvider`: `auth` 10, `public` 120/IP, `certificate` 60/IP, `webhooks` 120 per provider+IP, and `authenticated` 120 per user ID (IP fallback). Applied route middleware in `routes/api.php`. Existing JSON 429 envelope mapping in `bootstrap/app.php` returns `{success:false, message:"Too many requests. Please try again later.", data:null}`. Regression tests cover public 429 envelope, per-user authenticated isolation, certificate verification and payment webhook throttling. |
| **Low/Medium** | Queue/batching/failed-job DB fallback defaults in `config/queue.php` pointed to SQLite while the project uses MySQL; `.env.example` lacked Phase 10 expiry/throttle variables and production-safe guidance (local defaults still showed `APP_DEBUG=true`, `LOG_LEVEL=debug`, no secure-session note). | Misleading production configuration; operators could deploy with debug logging or forget to configure token expiry and throttles. | `batching.database` and `failed.database` fallback to `env('DB_CONNECTION', 'mysql')`. `.env.example` now documents `SANCTUM_EXPIRATION_MINUTES`, all throttle variables, `SESSION_SECURE_COOKIE`, and an explicit production checklist (`APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`, HTTPS/session settings, CORS/frontend URLs, real SMTP, queue worker and scheduler). Local defaults remain safe for development and `.env`/secrets stay ignored. |
| **High/Critical (dependencies)** | `npm audit` initially reported 5 advisories (1 critical, 3 high, 1 moderate): `vite` critical range `8.0.0–8.1.6` (installed 8.1.5; dev-server issues incl. launch-editor/fs/middleware RCE-class advisories), `react-router` high via `react-router-dom` (`7.18.2`, advisories `<7.18.5`), transitive `nanoid` high `<3.3.18` and `source-map-js` high `<1.2.2`. | Vulnerabilities in development tooling/dependencies; reduced supply-chain risk posture. | Ran semver-compatible `npm audit fix` (no `--force`, no breaking major upgrades, `package.json` unchanged because existing ranges already allowed the fixes). Lockfile now resolves `vite 8.4.5`, `react-router-dom 7.18.8` with `react-router 7.18.8`, `nanoid 3.3.20`, `source-map-js 1.3.0`, `postcss 8.5.35` and updated `rolldown`/`@oxc-project/types`. `npm audit` now reports **0 vulnerabilities**. `composer audit` reported no Laravel/PHP security advisories or abandoned packages. |

---

## Checked non-findings and residual risks

### Verified non-findings

- **Authorization/IDOR**: policies and Form Requests enforce ownership/role/enrollment for instructor courses/modules/lessons, student enrollments/content/notes/discussions/reviews/questions/certificates, admin users/courses/categories/orders, and notifications; public endpoints expose only published courses/records. Admin safeguards (self-deactivation and last-active-admin protection, token revocation on deactivation) were preserved.
- **Mass assignment and data exposure**: models use explicit `#[Fillable]` fields and server-owned fields are not accepted from client payloads; `UserResource`/`AdminUserResource` omit passwords, remember tokens and credentials; `PublicCertificateResource` exposes only public certificate verification fields; admin order/payment resources omit webhook payloads/raw provider IDs as designed in earlier phases.
- **Payments/integrity**: sandbox webhook signatures/timestamps/payload validation, idempotent events, immutable order snapshots, server-side pricing and verified-only enrollment remain intact; no live payment provider is enabled.
- **Notifications**: deterministic UUID dedupe and safe internal `actionUrl` validation remain intact; email remains opt-in and never required for in-app records.
- **Frontend**: no `dangerouslySetInnerHTML`, `eval`, `new Function`, or secrets found in source; bearer token remains in `sessionStorage` (`lms.auth.token`) and is cleared on logout; external links use `noopener noreferrer`; `.env` files and `lms-api/.env` are gitignored.
- **SQL/indexes**: existing indexes on `courses`, `course_modules`, `lessons`, `enrollments`, `orders`, `payments`, `payment_events`, `reviews`, `notifications` and token morphs cover audited query paths; related queries eager-load counts/relations to avoid N+1. **No Phase 10 migration was added** and no schema/index was changed.
- **Error handling**: API exception rendering keeps the `{success,message,data}` envelope for validation, auth, authorization, 404/405, 429 and 500, with debug messages only when `app.debug` is enabled.

### Residual risks / not proven by automation

- Rate limits use Laravel's configured cache store (default `database` in `.env.example`, shared across app servers when pointed at a shared cache/database). If deployed behind a reverse proxy/load balancer, configure trusted proxies so per-IP limits see real client IPs; also consider CDN/WAF-level DDoS protection.
- Throttling is an abuse control, not CAPTCHA/MFA/account-lockout protection. Auth throttling is per IP, not per email; public/certificate/webhook limits are high enough for normal use but should be tuned per production traffic.
- Production still requires a properly configured web server/TLS/HSTS and security headers at the hosting layer (the API does not add browser CSP/HSTS middleware), HTTPS-only `CORS_ALLOWED_ORIGINS`/`FRONTEND_URL`, `APP_DEBUG=false`, `APP_ENV=production`, non-`log` mail transport for real email, and a running queue worker plus scheduler (`queue:work` and `schedule:run` via cron/supervisor) for email retries and token pruning.
- No real SMTP delivery, live payment provider, browser E2E suite, load/stress test, penetration test, or production deployment was performed; these remain deployment/ops verification items. Frontend has no unit/E2E test runner in this repository; verification is lint/build plus backend API regression tests.
- Legacy `localStorage` records/flows remain browser-local and are intentionally not migrated.

---

## Production configuration checklist

Use `lms-api/.env.example` as the source of defaults and override for production:

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://api.example.com`, `LOG_LEVEL=warning` (or `error`).
- `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true` when serving over HTTPS; keep CORS allowed origins restricted to the exact frontend origin.
- `SANCTUM_EXPIRATION_MINUTES=10080` (or a shorter approved value, minimum 1).
- Tune `THROTTLE_AUTH_PER_MINUTE`, `THROTTLE_PUBLIC_PER_MINUTE`, `THROTTLE_CERTIFICATE_PER_MINUTE`, `THROTTLE_WEBHOOK_PER_MINUTE`, `THROTTLE_AUTHENTICATED_PER_MINUTE`.
- Keep `PAYMENT_PROVIDER` empty unless intentionally using the sandbox/test adapter with a long random `PAYMENT_SANDBOX_WEBHOOK_SECRET`; live payments are not implemented.
- `QUEUE_CONNECTION=database`, run `php artisan queue:work` under supervision, and run `php artisan schedule:run` every minute (or `schedule:work`) so `sanctum:prune-expired` runs daily.
- `NOTIFICATIONS_EMAIL_ENABLED=true` only with a real mail transport (`smtp` and credentials, valid from address); set `NOTIFICATIONS_EMAIL_QUEUE=true` in production so email delivery retries asynchronously.
- Run `php artisan migrate --force` only for additive migrations; do not reset/truncate/seed production data.
- `npm ci && npm run build` for the frontend; client `.env.local` should set only the public `VITE_API_BASE_URL` (no secrets in Vite env vars).

---

## Verification performed

### Automated checks (performed)

- **Phase 10 regression suite**: `php artisan test --filter=SecurityHardeningTest` — **13 tests, 57 assertions passed** (`lms-api/tests/Feature/Api/SecurityHardeningTest.php`).
  - Public course detail omits `contentUrl`/`contentBody`/`resourceUrl` and secret content strings.
  - Enrolled student content endpoint and instructor course view still include lesson content.
  - Default token expiration is 7 days; expired token returns `401` envelope; expired tokens are pruned while active tokens remain.
  - Public catalog rate limit returns JSON `429` envelope; authenticated limit is per user (second user unaffected); certificate verification and webhook routes throttle.
  - Database queue `after_commit` is enabled; queued email job has `tries=3`/backoff and rethrows failures; dispatch failure does not block persisted in-app notification; rolled-back transaction leaves no notification/job.
- **Full backend test suite**: `php artisan test` — **162 tests, 2849 assertions passed** (~17.6s), preserving all Phase 1–9 tests alongside Phase 10 regressions.
- **MySQL checks (read-only, no reset/truncate/seed)**:
  - `php artisan migrate:status`: all **26 existing migrations** remain `Ran`; no Phase 10 migration added.
  - Read-only counts via `php artisan tinker`: `categories=6`, `courses=0`, `users=0`, `enrollments=0`, `lessons=0`, `reviews=0` (clean local data unchanged).
  - `php artisan schedule:list`: daily `sanctum:prune-expired --hours=24` scheduled.
  - `php artisan route:list`: route throttle middleware present on public, certificate, webhook and authenticated routes.
- **Frontend**: `npm run lint` — **0 errors**, only the 4 pre-existing warnings (`src/main.jsx` unused `UserProvider`, `src/App.jsx` unused `Navbar`/`CoursesList`, `src/Context/CourseProvider.jsx` exhaustive-deps). `npm run build` succeeded with Vite `8.4.5` (112 modules transformed, production `dist/` generated).
- **Dependencies**:
  - `composer audit`: no security vulnerability advisories or abandoned packages (`composer validate` only reports the pre-existing unbound constraint warning for `barryvdh/laravel-dompdf: *`).
  - `npm audit`: **0 vulnerabilities** after lockfile remediation (down from 5 findings: 1 critical, 3 high, 1 moderate).

### Checks not performed

- No browser E2E/UI automation, no frontend unit test runner (none configured), no real SMTP delivery test, no live payment provider test, no load/stress test, no third-party penetration test, no production deployment/TLS/reverse-proxy validation, and no commit/push/deploy.

---

## Key files

- Backend code: `lms-api/app/Http/Resources/LessonResource.php`, `CourseModuleResource.php`, `CourseResource.php`, `app/Http/Controllers/Api/V1/CourseController.php`, `LearningController.php`, `InstructorCourseController.php`, `InstructorModuleController.php`, `InstructorLessonController.php`, `app/Providers/AppServiceProvider.php`, `config/sanctum.php`, `config/throttling.php`, `config/queue.php`, `routes/api.php`, `routes/console.php`, `app/Jobs/SendNotificationEmail.php`, `app/Services/NotificationService.php`, `.env.example`.
- Backend tests: `lms-api/tests/Feature/Api/SecurityHardeningTest.php`.
- Frontend/dependencies: `package-lock.json` (semver-compatible security updates; `package.json` unchanged from prior phase state).
- Related docs: `docs/phase-2-authentication.md`, `docs/phase-5-commerce-payments.md`, `docs/phase-8-notifications-communication.md`, `docs/phase-9-search-discovery-recommendations.md`, `lms-api/README.md`, `README.md`.
