# Eduvia — Learning Management System

Eduvia is a Learning Management System (LMS) built with **React**, **Vite** and a **Laravel API** backed by MySQL. It has three roles — **students**, **instructors** and **admins** — and covers the full flow from publishing a course to completing it.

Authentication, the **course catalog/category/detail** screens, the **instructor dashboard/course wizard**, **student enrollment, learning, progress, notes and discussions**, **paid-course checkout, coupons, orders and verified sandbox payments**, **course reviews, Q&A and verifiable PDF certificates**, the **admin platform management console**, **in-app notifications** and **search, discovery and recommendations** now use the Laravel API. Legacy browser **localStorage** records and legacy-only quiz/assignment/admin flows are preserved but not migrated. See [Phase 2 authentication](docs/phase-2-authentication.md), [Phase 3 course management](docs/phase-3-course-management.md), [Phase 4 enrollment & learning](docs/phase-4-enrollment-learning.md), [Phase 5 commerce & payments](docs/phase-5-commerce-payments.md), [Phase 6 reviews, Q&A & certificates](docs/phase-6-reviews-qa-certificates.md), [Phase 7 admin platform management](docs/phase-7-admin-platform-management.md), [Phase 8 notifications & communication](docs/phase-8-notifications-communication.md), [Phase 9 search, discovery & recommendations](docs/phase-9-search-discovery-recommendations.md), [Phase 10 security, performance & production readiness](docs/phase-10-security-performance-production-readiness.md), [Phase 11 final integration & release validation](docs/phase-11-final-integration-release-validation.md) and [Backend API](#backend-api-phases-1-11).

---

## Features

### Public pages
- **Home** — hero section, stats bar and a **Browse by category** section loaded from the API with published course counts. Clicking a category opens the Courses page with that category filter already selected.
- **Courses** — API-backed published course catalog with debounced search and live suggestions from published courses/categories, sorting (relevance, newest, top rated, popularity, price, title), sidebar filters (category, level, price range, free/paid, minimum rating), pagination and loading/error/empty states.
- **Course detail** — API-backed overview, curriculum, reviews and Q&A tabs with ordered modules and lessons, plus related published courses ranked by real shared attributes (category, level, instructor) with loading/empty/error/retry states. Reviews show server-calculated rating summaries; enrolled students can submit, edit and delete their own review, ask/edit/delete their own questions and read instructor answers. Signed-in students can enroll in published free courses and continue the player when enrolled; published paid courses link to secure checkout (`/checkout?course=<courseId>`). The legacy `/courses/coursename` route still opens preserved localStorage course selections.
- **About** and API-backed public **Q&A** pages (published-course selector, search, public answers and pagination).
- Fully **responsive**: phone, tablet and desktop, with a hamburger menu on small screens.

### Students
- Sign up / log in, and stay logged in after a refresh.
- **API-backed student dashboard**: own enrollments, server-calculated progress, API-issued certificates (view details, authenticated PDF download and public verification links), loading/error/empty states and retry, with course cards opening the API player. The overview tab also shows **recommended published courses** derived from the student's own enrollments and lesson completions, clearly falling back to general recommendations based on real popularity/ratings when the student has no activity. The **Orders** tab (`/student?tab=orders`) lists order history with amounts, coupons, payment status, status refresh, pending-order cancellation and paid-course player links.
- **API-backed course player** (`/courseplayer?course=<courseId>`): video, article and link lessons; mark complete/incomplete; roadmap and progress from the server; personal lesson notes CRUD; lesson discussions with owned-comment edit/delete.
- **Secure paid checkout**: server-calculated prices, discounts and totals; coupon preview/application; immutability and idempotency; pending/success/failure/cancelled order states. No card numbers, CVV or payment credentials are collected or stored in the browser, and no fake success is shown. Only the sandbox/test payment adapter exists, and paid enrollment is granted only after a verified signed webhook payment event.
- Legacy localStorage-only flows (legacy free-course enrollment, quizzes/assignments, demo course records and `LegacyCoursePlayer`) remain preserved and are not connected to API enrollment or payments; legacy paid browser-only courses cannot be purchased through secure checkout.

### Instructors
- **API-backed course wizard** in four steps: **Basics → Curriculum → Pricing → Publish**.
- Choose a category from API reference data, upload/pick a thumbnail (compressed automatically), and save as draft or publish.
- Add, edit, delete and reorder **modules and lessons**. Lessons support **Video**, **Article** and **Link** content with validation, plus an optional resource link.
- **Instructor dashboard** lists only your own API courses (including drafts), with status badges, module/lesson counts, edit, publish/unpublish and delete actions. A **Q&A** tab lists questions from owned courses and supports posting, editing and deleting answers.
- Existing modules/lessons can be managed from `/instructor/courses/:courseId/edit`. Legacy quizzes/assignments remain only in the preserved localStorage student data.

### Admins
- **API-backed admin console** with real database statistics: users by role and status, courses by status, enrollments, orders, payment statuses, verified revenue from succeeded payments only, and recent platform activity.
- **Users**: paginated search, role/status filters, sorting, detail inspection, and confirmed activate/deactivate controls. Admins cannot deactivate their own account, and deactivation revokes the account's sessions without deleting history.
- **Courses**: view all courses including drafts, inspect curriculum (modules/lessons), publish/unpublish, and moderate course content; publication rules remain enforced by the API.
- **Categories**: create, view, edit, search and delete categories; deletion is blocked while courses depend on a category.
- **Orders**: read-only order and payment inspection with transaction/payment-event details; administrators cannot create, cancel, or mark payments/orders successful. Financial records are never deleted.
- Legacy localStorage admin flows are preserved in their original providers but are no longer used by the admin dashboard.

### Notifications
- **In-app notifications** for all active signed-in roles: event-driven notifications are persisted in MySQL for enrollment confirmation, successful/failed/cancelled payments, order cancellation, course publication/unpublication/moderation, new course questions, instructor answers, certificate issuance and admin account status changes. Retried webhooks/operations never create duplicates.
- The **navbar bell** shows the unread count (refreshed by 30-second polling and local change events) and a responsive recent-notifications dropdown with mark-read, mark-all-read and safe destination navigation.
- The **`/notifications` page** lists only your own notifications with read/unread indicators, All/Unread/Read filters, pagination, mark-read, mark-all-read, delete, feedback and loading/empty/error states, navigating to the relevant course, player, Q&A, order, certificate or dashboard tab.
- **Optional email notifications** are opt-in and off by default; they are attempted only when `NOTIFICATIONS_EMAIL_ENABLED=true` and a real Laravel mail transport is configured, and in-app notifications always work independently.

### Access control
`/student`, `/instructor`, `/admin`, `/newCourse`, `/instructor/courses/:courseId/edit`, `/checkout`, `/courseplayer` and `/notifications` redirect to the login page if you are not signed in with the right role. API routes enforce the same roles server-side and notification access is restricted to the owning account.

---

## Public portfolio demo

The deployed portfolio uses three **shared public demonstration accounts**. Their credentials are intentionally public and are safe to share with reviewers, but they are **not private accounts**: anyone who knows them can sign in as the demo student or demo instructor and change that demo account's data. Never reuse these passwords anywhere else.

| Role | Email | Password | Academic placement / purpose |
| --- | --- | --- | --- |
| Student | `student.demo@example.com` | `demostu1234` | BSc Computer Science (`bsc-computer-science`), Computing & Engineering; approved in three demo courses with sample progress, two reviews and two questions. |
| Instructor | `teacher.demo@example.com` | `demotea1234` | Software Engineering department, Computing & Engineering; owns all nine published demo courses and has answered the two demo student questions. |
| Admin | `admin.demo@example.com` | `demoadm1234` | Read-only demonstration administrator; sees demo records only (see [Demo administrator restrictions](#demo-administrator-restrictions)). |

Real administrators are still created only with `php artisan admin:create`.

### Seeded portfolio data

`php artisan demo:seed` is the explicit, reviewed, idempotent entrypoint for this portfolio data. It is **not** run by `php artisan db:seed` / `DatabaseSeeder`. It orchestrates the existing `CategorySeeder` and `AcademicStructureSeeder` (both create-only `firstOrCreate` seeders) followed by `DemoAccountSeeder`, a demo-admin role check and `DemoCourseSeeder`.

Demo records created when missing (stable keys are the demo emails, course codes and academic slugs):

- **3** demo accounts (student, instructor, read-only admin), active and email-verified with the roles/placements above. If the shared academic structure is absent, the reused academic seeder creates **1** institution, **3** faculties, **4** departments, **5** programs, **1** active session and **2** semesters; existing units are never modified.
- **9** published, free (`price_cents = 0`) demo courses across all **6** existing categories: `web-development` (2), `app-development` (1), `graphic-designing` (2), `database` (2), `speaking-languages` (1), `digital-marketing` (1). Each course has a unique course code (`DEMO-WEB-101`, `DEMO-WEB-201`, `DEMO-APP-101`, `DEMO-DES-101`, `DEMO-DES-201`, `DEMO-DB-101`, `DEMO-DB-201`, `DEMO-LANG-101`, `DEMO-MKT-101`), is owned by the demo instructor, is allocated to an existing faculty/department/program/semester (`bsc-software-engineering`, `bsc-computer-science`, `msc-data-science`, `ba-graphic-design`, `bba-business-administration`), and has **2 modules** and **4 lessons** in valid video/article formats (**18 modules, 36 lessons**).
- **3** approved active demo-student enrollments: `DEMO-WEB-101` (3 of 4 lessons complete), `DEMO-DB-101` (2 of 4) and `DEMO-MKT-101` (1 of 4) = **6 lesson completions**.
- **2** course reviews (one 5-star on `DEMO-WEB-101`, one 4-star on `DEMO-DB-101`) with server-calculated course rating summaries.
- **2** course questions and **2** instructor answers on `DEMO-WEB-101` and `DEMO-DB-101`.
- **0** demo orders, payments or certificates. No payment transaction is created or implied by the demo data, and all demo courses are free.

Idempotency and preservation rules:

- Re-running `demo:seed` creates only missing demo records; it never deletes, overwrites or duplicates existing records, and it never changes non-demo users, categories, academic units or courses (even if a category slug or demo email already exists with customized data).
- Existing records with a demo email or code are left untouched; the orchestrator fails loudly if an existing demo account does not have the expected role.
- `php artisan demo:inspect` is a read-only JSON snapshot (`DemoPortfolioReport`) used before/after seeding; it contains counts and demo account roles/active flags only, never passwords or tokens. `php artisan demo:seed` prints the before/after delta plus the after snapshot.
- Never seed the local `lms_db` or `lms_testing` databases by hand. Automated tests use `RefreshDatabase` against `lms_testing`; for production, review the current snapshot first, then run only this dedicated idempotent command in the deployed environment (for the Wasmer deployment, through the `after_deploy` post-deployment job and its logs) and verify the reported counts and that existing real records were preserved.

### Demo administrator restrictions

The shared demo admin is intentionally read-only and isolated from real accounts and commerce data, enforced in the Laravel API (permissions, policies and query scoping) and reflected in the admin UI:

- **Permission allowlist:** only `view_academics` and `view_grades` are granted. Writes and governance/commerce permissions are denied, so admin routes for enrollments, calendar events, role permissions, analytics/reports and activity logs return `403`. Read-only academic structure GET endpoints remain available with demo-scoped course counts; all academic writes/allocations/admissions decisions are denied.
- **Users:** `GET /api/v1/admin/users` lists only the three demo accounts and `GET /api/v1/admin/users/{user}` returns `403` for real users. Account status changes (`PATCH .../status`), academic-placement changes and all account-management actions are denied.
- **Courses:** `GET /api/v1/admin/courses` lists only demo-instructor courses; real courses return `403` on detail/update/status/allocate routes, and moderation/status/update/allocate actions are denied even for demo courses. Category list/detail course counts are scoped to demo courses; category create/update/delete are denied.
- **Dashboard:** stats, recent activity and revenue/order/payment/enrollment totals are computed only from demo records (so real student, course and commerce data are never exposed); the UI also hides revenue/commerce cards.
- **Orders and enrollments:** order list/detail and enrollment list/detail/decision endpoints return `403`; no order/payment mutations or deletion routes exist.
- **Admin UI:** for a signed-in demo admin, the Orders and Academic tabs are hidden; Overview, Users, Courses and Categories render in read-only mode with mutation controls omitted/disabled and clear demo-scope messaging.
- Real administrators (`isDemoAdmin() === false`) keep the full admin console, permissions and cross-platform access.
- The safe user payload returned by `/login`, `/register` and `GET /api/v1/user` includes an `isDemo` flag; the admin UI uses it to switch to read-only demo mode.

### Course photography and attribution

All nine course thumbnails are stored locally under `lms-api/public/images/courses/` (1200px-wide, visually reviewed, optimized JPEGs, roughly 44–141 KB each) and are tracked in the repository. `Course.thumbnail` stores the root-relative path `/images/courses/<file>.jpg`; `CourseResource` resolves it to an absolute URL on the API host (including in `AdminCourseResource`, which delegates to it), so thumbnails load correctly when the frontend and API are on separate hosts (for example Vercel frontend + Wasmer API). The Wasmer `start` command serves the Laravel `public/` directory, which serves these files.

Sources are royalty-free Pexels photos under the [Pexels License](https://www.pexels.com/license/) (free to use; attribution not required). Each photo was downloaded from Pexels' image CDN, visually verified for course relevance, then resized/compressed for local hosting. Pexels photo-page metadata returned Cloudflare `403` to the automation environment, so canonical page slugs/creator fields could not all be fetched; photo IDs, CDN source pattern and any creator credits embedded in the original files are recorded below.

| Local file (under `lms-api/public/images/courses/`) | Demo course | Pexels source | Creator credit found in embedded metadata |
| --- | --- | --- | --- |
| `modern-web-development-foundations.jpg` | Modern Web Development Foundations (`DEMO-WEB-101`) | Photo ID `574071` — `https://www.pexels.com/photo/574071/` | Not embedded / not retrieved |
| `react-api-integration.jpg` | React and API Integration (`DEMO-WEB-201`) | Photo ID `577585` — `https://www.pexels.com/photo/577585/` | Not embedded / not retrieved |
| `mobile-app-development.jpg` | Mobile App Development with Flutter (`DEMO-APP-101`) | Photo ID `1092644` — `https://www.pexels.com/photo/1092644/` | Not embedded / not retrieved |
| `visual-design-brand-identity.jpg` | Visual Design and Brand Identity (`DEMO-DES-101`) | Photo ID `326502` — `https://www.pexels.com/photo/326502/` | Not embedded / not retrieved |
| `ux-ui-design-principles.jpg` | UX and UI Design Principles (`DEMO-DES-201`) | Photo ID `196644` — `https://www.pexels.com/photo/196644/` | Artist: ViktorHanacek.cz |
| `relational-databases-sql.jpg` | Relational Databases and SQL (`DEMO-DB-101`) | Photo ID `1148820` — `https://www.pexels.com/photo/1148820/` | Artist: Panumas Nik; Copyright: PANUMAS NIKHOMKHAI |
| `data-modeling-analytics.jpg` | Data Modeling and Analytics Dashboards (`DEMO-DB-201`) | Photo ID `590016` — `https://www.pexels.com/photo/590016/` | Not embedded / not retrieved |
| `business-english-communication.jpg` | Business English Communication (`DEMO-LANG-101`) | Photo ID `1181605` — `https://www.pexels.com/photo/1181605/` | © Mike Ngo Photography |
| `digital-marketing-strategy.jpg` | Digital Marketing Strategy (`DEMO-MKT-101`) | Photo ID `7688336` — `https://www.pexels.com/photo/7688336/` | Not embedded / not retrieved |

Source image URL pattern used for download: `https://images.pexels.com/photos/<photo-id>/pexels-photo-<photo-id>.jpeg`.

### Route-change scroll behaviour

`ScrollToTop` is mounted once inside the app's `BrowserRouter` (in `src/App.jsx`), so it applies to every public, auth, student, instructor and admin route without per-page wiring:

- New pathname navigations scroll to the top immediately (using explicit `instant` scroll behaviour so the global smooth-scroll CSS does not animate route changes) using the existing React Router location (`useLocation`/`useNavigationType`); React re-renders on the same route never re-trigger the effect.
- Same-pathname updates (query-string filters, dashboard tabs, hash links) leave the current scroll position alone.
- New navigations with a hash target scroll to that anchor when present; otherwise they fall back to the top.
- Back/forward (`POP`) restores the saved scroll position for that history entry when recorded (manual `history.scrollRestoration`, per-history-key map continuously updated on scroll so the next route's layout clamping cannot erase it). If route content loads asynchronously and the page is temporarily too short, restoration waits briefly (up to 1.5s via `ResizeObserver`, cancelled by user input or a new navigation) for enough height before restoring; it falls back gracefully when no saved position exists. Same-page back/forward preserves in-page scrolling.
- The pure planning logic lives in `src/utils/scroll.js` (`getRouteScrollPlan`) and is covered by `tests/scroll.test.js`.

---

## Architecture

- **React frontend (`src/`):** React 19 + React Router 7 + Vite single-page app. Shared context providers (`src/Context/`) manage authenticated session state, catalog data, notifications and role-aware views; feature components/pages call typed API helpers in `src/services/` through `src/services/apiClient.js`. The foundation API base URL comes from `src/config/env.js`.
- **Laravel REST API (`lms-api/`):** Laravel 13 API with routes under `/api/v1` (`lms-api/routes/api.php`). Controllers coordinate Form Requests for validation, policies/Gates for role and ownership checks, domain services for transactional business rules, and API Resources for safe response shaping. Responses use the consistent `{ success, message, data }` envelope.
- **Data and auth:** MySQL stores users, courses/modules/lessons, enrollments/completions, notes/discussions, coupons/orders/payments/payment events, reviews/questions/answers, certificates and notifications. Authentication uses Laravel Sanctum bearer tokens kept in browser `sessionStorage` (`lms.auth.token`); roles are `student`, `instructor` and `admin`. Default seeders (`php artisan db:seed`) create only reference categories and academic structure; the public portfolio demo accounts, courses and sample activity are created only by the explicit opt-in `php artisan demo:seed` command described in [Public portfolio demo](#public-portfolio-demo). No admin credentials are created by default.
- **Background work and documents:** queued notification emails use Laravel's queue; the scheduler prunes expired Sanctum tokens daily; certificate PDFs are rendered server-side with `barryvdh/laravel-dompdf`.
- **Payments:** sandbox/test adapter only. Paid checkout creates a pending order/payment and grants enrollment only after a correctly signed server webhook; no live payment provider, card storage or real charges exist.

---

## Installation and local setup

**Requirements:** Node.js 20.19 or newer, npm, PHP 8.3+, Composer and MySQL 8.x for the backend.

```bash
# 1. Install dependencies
npm install

# 2. Optional: point the frontend at the local Laravel API
#    (when unset, VITE_API_BASE_URL falls back to the same-origin /api/v1)
cp .env.example .env.local

# 3. Start the development server
npm run dev
```

Then open the address shown in the terminal (usually `http://localhost:5173`).

Backend setup is in the [Backend API](#backend-api-phases-1-11) section below (copy `lms-api/.env.example` to `lms-api/.env`, install Composer dependencies, create the database, run migrations and seed reference data only; run `php artisan demo:seed` only if you explicitly want the public portfolio demo accounts and catalog).

### Other scripts

| Command | What it does |
| --- | --- |
| `npm run dev` | Starts the development server with hot reload |
| `npm run build` | Creates a production build in `dist/` |
| `npm run preview` | Serves the production build locally |
| `npm run lint` | Checks the code with Oxlint |

---

## Backend API (Phases 1-11)

A separate Laravel API lives in [`lms-api/`](lms-api/) with a MySQL database and a versioned `/api/v1` API. Authentication, catalog/detail, instructor course/module/lesson management, student enrollment/learning/notes/discussions, paid-course commerce with sandbox payment webhooks, course reviews/Q&A, completion-verified PDF certificates, admin platform management, in-app/optional email notifications and search/discovery/recommendations are integrated into the React app. Phase 11 validated the integrated journeys with isolated test data and fixed the verified frontend authentication form usability/accessibility issue; see [Phase 11](docs/phase-11-final-integration-release-validation.md).

- Frontend architecture: React 19 + React Router 7 + Vite; context providers in `src/Context/`, API helpers in `src/services/`, screens in `src/Pages/` and `src/Components/`.
- Backend: Laravel 13 + Sanctum (bearer tokens) + MySQL (`lms_db`); controllers, Form Requests, policies, services and resources in `lms-api/app/`, versioned routes in `lms-api/routes/api.php`
- Health check: `GET http://127.0.0.1:8000/api/v1/health`
- Auth endpoints: `POST /api/v1/register`, `POST /api/v1/login`, `POST /api/v1/logout`, `GET /api/v1/user`
- In-app notifications (any active authenticated role, own records only): `GET /api/v1/notifications` (filter `all|unread|read`, `per_page`, `page`), `GET /api/v1/notifications/unread-count`, `POST /api/v1/notifications/{notification}/read`, `POST /api/v1/notifications/read-all`, `DELETE /api/v1/notifications/{notification}`; other accounts' notifications return `403`
- Admin-only platform management (`role:admin` + policies): `GET /api/v1/admin/dashboard`, `GET /api/v1/admin/users`, `GET /api/v1/admin/users/{user}`, `PATCH /api/v1/admin/users/{user}/status`, `GET /api/v1/admin/courses`, `GET /api/v1/admin/courses/{course}`, `PATCH /api/v1/admin/courses/{course}/status`, `PATCH /api/v1/admin/courses/{course}`, `GET/POST /api/v1/admin/categories`, `GET/PUT/DELETE /api/v1/admin/categories/{category}`, and read-only `GET /api/v1/admin/orders` and `GET /api/v1/admin/orders/{order}` (no admin write routes for orders or payments)
- Public catalog (published courses only): `GET /api/v1/categories`, `GET /api/v1/courses` (search across title/description/instructor/category; filters for category, level, price range, free/paid and minimum rating; sorting by relevance/newest/oldest/rating/popularity/price/title; pagination), `GET /api/v1/courses/{course}` (public curriculum metadata omits paid lesson `contentUrl`/`contentBody`/`resourceUrl` fields; those are returned only in enrolled student content and instructor management responses), `GET /api/v1/search/suggestions?q=&limit=` (real published course/category suggestions) and `GET /api/v1/courses/{course}/related?limit=` (related published courses with real `matchReasons`; drafts return `404`)
- Instructor management (`role:instructor` + ownership policies): `GET/POST /api/v1/instructor/courses`, `GET/PUT/DELETE /api/v1/instructor/courses/{course}`, plus nested module and lesson CRUD and reorder endpoints
- Student enrollment/learning (`role:student`): `POST /api/v1/courses/{course}/enroll` (published free courses only), `GET /api/v1/student/enrollments`, `GET /api/v1/student/enrollments/{enrollment}`, `GET /api/v1/student/dashboard`, `GET /api/v1/student/recommendations?limit=` (personalized from own enrollments/completions, or explicitly general fallback), `GET /api/v1/student/courses/{course}/content`, `GET /api/v1/student/courses/{course}/progress`, `POST|DELETE /api/v1/student/lessons/{lesson}/complete`, lesson notes CRUD and course discussion comment CRUD
- Student commerce (`role:student`, own orders only): `POST /api/v1/checkout` (published paid courses, optional coupon code and idempotency key), `POST /api/v1/student/coupons/validate` (server-side preview, no reservation), `GET /api/v1/student/orders`, `GET /api/v1/student/orders/{order}`, `POST /api/v1/student/orders/{order}/cancel`; amounts are integer cents with explicit currency, and discounts/totals are always calculated server-side
- Payment webhooks (public, signature-verified): `POST /api/v1/payments/webhooks/{provider}`. Only the sandbox/test provider is implemented (`PAYMENT_PROVIDER=sandbox` plus `PAYMENT_SANDBOX_WEBHOOK_SECRET`); live payments are disabled and paid checkout returns `503` when no provider is configured. Verified `payment.succeeded` creates enrollment once; failures/cancellations grant no access.
- Reviews and Q&A: public `GET /api/v1/courses/{course}/reviews` and `GET /api/v1/courses/{course}/questions` (published courses only); enrolled students can `POST /api/v1/student/courses/{course}/reviews`, `PUT|DELETE /api/v1/student/reviews/{review}`, `POST /api/v1/student/courses/{course}/questions` and `PUT|DELETE /api/v1/student/questions/{question}`; owning instructors (`role:instructor`) can `GET /api/v1/instructor/questions`, `POST /api/v1/instructor/questions/{question}/answers` and `PUT|DELETE /api/v1/instructor/answers/{answer}`
- Certificates (`role:student`, own records only): `GET /api/v1/student/certificates` (issues eligible certificates after server-verified completion), `GET /api/v1/student/certificates/{certificate}`, `GET /api/v1/student/certificates/{certificate}/download` (PDF); public verification `GET /api/v1/certificates/verify/{verificationCode}` returns only public certificate fields
- Frontend API config: copy `.env.example` to `.env.local` and set `VITE_API_BASE_URL` if the API is not same-origin (for example `http://127.0.0.1:8000/api/v1` for local Vite development); when unset it falls back to the same-origin `/api/v1`. Do not put secrets in `VITE_*` variables because they are bundled into the client.
- Client helpers: `src/services/apiClient.js`, `src/services/authApi.js`, `src/services/courseApi.js`, `src/services/learningApi.js`, `src/services/commerceApi.js`, `src/services/communityApi.js`, `src/services/adminApi.js`, `src/services/notificationApi.js`

See [`docs/phase-1-foundations.md`](docs/phase-1-foundations.md) for foundational setup/API conventions, [`docs/phase-2-authentication.md`](docs/phase-2-authentication.md) for auth architecture, roles, token lifecycle, admin provisioning, legacy localStorage handling, and testing, [`docs/phase-3-course-management.md`](docs/phase-3-course-management.md) for catalog/instructor schema, publication rules and frontend integration, [`docs/phase-4-enrollment-learning.md`](docs/phase-4-enrollment-learning.md) for enrollment/learning schema, access rules, progress calculation and verification, [`docs/phase-5-commerce-payments.md`](docs/phase-5-commerce-payments.md) for the commerce schema, coupon rules, order/payment lifecycle, sandbox provider/webhook signing, security decisions and verification, [`docs/phase-6-reviews-qa-certificates.md`](docs/phase-6-reviews-qa-certificates.md) for reviews/Q&A/certificate schema, eligibility rules, PDF generation, public verification and testing, and [`docs/phase-7-admin-platform-management.md`](docs/phase-7-admin-platform-management.md) for admin schema, authorization, dashboard statistics, user/course/category/order management rules and verification, and [`docs/phase-8-notifications-communication.md`](docs/phase-8-notifications-communication.md) for notification schema, event hooks, duplicate prevention, API/UI behavior, optional email configuration and verification, and [`docs/phase-9-search-discovery-recommendations.md`](docs/phase-9-search-discovery-recommendations.md) for search/filter/sort/suggestion rules, related-course ranking, recommendation signals/fallbacks, API/UI behavior, indexes and verification, and [`docs/phase-10-security-performance-production-readiness.md`](docs/phase-10-security-performance-production-readiness.md) for the Phase 10 audit findings, security hardening, token expiry/rate limits, queued email retry behavior, dependency remediation and production checklist, and [`docs/phase-11-final-integration-release-validation.md`](docs/phase-11-final-integration-release-validation.md) for the Phase 11 integration audit, verified frontend fix, isolated live HTTP smoke test, release checks and final release-readiness assessment.

```bash
# Backend (from lms-api/)
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed        # seeds reference categories and academic structure only (no users/courses)
# Optional: only if you explicitly want the public portfolio demo accounts/courses
# php artisan demo:seed
php artisan serve --host=127.0.0.1 --port=8000
```

### Production readiness (Phase 10)

- Configure production environment values in `lms-api/.env` per the checklist in [`lms-api/.env.example`](lms-api/.env.example): `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`, HTTPS-aware CORS/frontend URLs, and restricted session/cookie settings.
- Bearer tokens expire after `SANCTUM_EXPIRATION_MINUTES` (default 7 days / `10080`) and expired tokens are pruned by the daily `sanctum:prune-expired` scheduled command.
- API rate limits are configured with `THROTTLE_AUTH_PER_MINUTE`, `THROTTLE_PUBLIC_PER_MINUTE`, `THROTTLE_CERTIFICATE_PER_MINUTE`, `THROTTLE_WEBHOOK_PER_MINUTE` and `THROTTLE_AUTHENTICATED_PER_MINUTE`; 429 responses use the standard JSON envelope.
- Run `php artisan queue:work` under a supervisor/process manager and schedule `php artisan schedule:run` every minute (cron or `schedule:work`) so queued emails retry (3 attempts with backoff) and expired tokens are pruned. Public course detail never returns paid lesson content fields.
- Run the audit and verification checks documented in [Phase 10](docs/phase-10-security-performance-production-readiness.md): backend `php artisan test`, `composer audit`, frontend `npm run lint`, `npm run build` and `npm audit`.

### Environment configuration

- **Frontend:** copy `.env.example` to `.env.local` and set only the public `VITE_API_BASE_URL` (for example `http://127.0.0.1:8000/api/v1`; if unset, the app uses the same-origin `/api/v1`). Vite variables are included in client bundles, so never put secrets in `VITE_*`. The browser stores only the bearer token in `sessionStorage` under `lms.auth.token`.
- **Backend:** copy `lms-api/.env.example` to `lms-api/.env`, then configure `APP_*`, MySQL (`DB_*`), `CORS_ALLOWED_ORIGINS`, `FRONTEND_URL`, `SANCTUM_EXPIRATION_MINUTES`, throttle limits, `COMMERCE_CURRENCY`, and optional sandbox/notification settings. Run `php artisan key:generate` locally. `.env` files are gitignored and must not be committed.
- **Paid checkout:** set `PAYMENT_PROVIDER=sandbox` and a long random `PAYMENT_SANDBOX_WEBHOOK_SECRET` to test the sandbox adapter; leave `PAYMENT_PROVIDER` empty to disable paid checkout (`503`). No live payment provider is implemented.

### Migrations, queue and scheduler

- Schema changes use standard Laravel migrations in `lms-api/database/migrations/`; run `php artisan migrate` locally or `php artisan migrate --force` during a controlled deployment. Never reset, truncate or seed over existing production data. `php artisan db:seed` seeds only reference categories and academic structure and creates no users, courses or demo data.
- The public portfolio demo data is managed only by the explicit, idempotent `php artisan demo:seed` command (preview with `php artisan demo:inspect` first). In the Wasmer deployment, the `lms-api/Anybuild` `after_deploy` post-deployment job runs the reviewed command and its output is available in the deployment logs; a second run creates zero new records. Demo seeding is additive only and supports existing production data. See [Public portfolio demo](#public-portfolio-demo) for exact counts and safety rules.
- Run `php artisan queue:work` under a supervisor/process manager for queued email delivery and `php artisan schedule:run` every minute (cron) or `php artisan schedule:work`. The scheduled daily `sanctum:prune-expired --hours=24` removes expired bearer tokens.
- Provision real administrators only with `php artisan admin:create`; the default seeders create no administrator account or credentials. The only seeded admin is the documented public, read-only portfolio demo admin created by `php artisan demo:seed`.
- See [Phase 11](docs/phase-11-final-integration-release-validation.md) and [Phase 10](docs/phase-10-security-performance-production-readiness.md) for the production deployment checklist (HTTPS, `APP_ENV=production`, `APP_DEBUG=false`, restricted CORS, real SMTP, queue worker/scheduler).

### Testing and verification commands

```bash
# Frontend (repository root)
npm test
npm run lint
npm run build
npm audit

# Backend tests use a dedicated MySQL database named lms_testing (never lms_db).
# Create it once if missing:
# mysql -u root -e "CREATE DATABASE IF NOT EXISTS lms_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# Backend (from lms-api/)
php artisan test
composer audit
php artisan migrate:status
php artisan schedule:list
php artisan route:list
```

---

## Accounts and admin provisioning

- Students and instructors create their own accounts on the **Sign up** page; public registration can never create an admin.
- The default seeders create no admin account and no default credentials. Create a real administrator securely from `lms-api/`:

```bash
php artisan admin:create
```

The command asks for the admin details and a hidden password/confirmation. Real administrator credentials are never hardcoded.
- The only seeded accounts are the three documented, intentionally public shared portfolio accounts in [Public portfolio demo](#public-portfolio-demo), created only by the explicit `php artisan demo:seed` command. The demo admin is read-only and scoped to demo records.

---

## Try it out

### Instructor course management (API)

1. Start the Laravel API, run `php artisan migrate` and `php artisan db:seed` (categories only), and start the frontend.
2. **Sign up as an instructor** and open **+ New course** from `/instructor`.
3. Fill in the basics (title, category, level, overview, thumbnail, start date).
4. In **Curriculum**, add a module, then add lessons with a type:
   - **Video** — paste a video URL (YouTube links show a live preview), e.g. `https://www.youtube.com/watch?v=dQw4w9WgXcQ`.
   - **Article** — enter article content.
   - **Link** — paste a full `http(s)` URL.
   You can reorder or remove modules and lessons.
5. Set Free/Paid price in **Pricing**, then **Save draft** or **Publish course** from **Publish**. Publishing requires complete course details and at least one lesson in every module.
6. Edit the course later from **My courses** (`/instructor/courses/:courseId/edit`); draft courses stay hidden from the public catalog until published.
7. Open **Courses** to see published API courses and course detail with ordered curriculum.

### Student enrollment and learning (API)

1. Sign up or log in as a **student**, then open a published API course from **Courses**.
2. **Free courses:** click **Enroll now** on the course detail page. **Paid courses:** click **Buy now** to open secure checkout (`/checkout?course=<courseId>`).
3. In the player, switch lessons, mark them complete/incomplete, and watch the server-calculated progress and roadmap update.
4. Use the **Notes** tab to add, edit or delete your personal lesson notes; use **Discussion** to post lesson comments and edit/delete only your own comments.
5. Open **Dashboard → My Courses/Certificates/Orders** from the student dashboard to see enrollments, real certificates (view details, download the PDF and open public verification) and order history.

### Reviews, Q&A and certificates (API)

1. As an enrolled student, open a published course and use the **Reviews** tab to submit one review (1–5 rating plus content), then edit or delete your own review. The course header shows the server-calculated average rating and review count.
2. Use the **Q&A** tab to ask a question, edit/delete your own question and read instructor answers. The public `/QandA` page lets anyone browse questions by published course and search within the loaded questions.
3. Instructors open **Dashboard → Q&A** to see questions from their own courses, post answers, and edit or delete their own answers.
4. Complete every lesson in a course. When the final required lesson is verified, the API issues one certificate per enrollment (never from client-side progress). The student **Certificates** tab lists it with view/download actions.
5. Open **Verify** in the navbar or `/certificates/verify` to validate a certificate code publicly. Only student name, course title, instructor, completion date, certificate ID and issue date are shown.

### Paid checkout (sandbox provider)

1. Configure the sandbox payment adapter on the API:
   - `PAYMENT_PROVIDER=sandbox`
   - `PAYMENT_SANDBOX_WEBHOOK_SECRET=<long random local test secret>` (never commit real secrets)
   - optional `COMMERCE_CURRENCY=USD` (default)
   
   Leave `PAYMENT_PROVIDER` empty to disable paid checkout (`503`). No live provider or real credentials exist.
2. As a student, open a published paid course, click **Buy now** and optionally apply a coupon (server-calculated preview). Then click **Continue to payment**.
3. The API creates a pending order and a pending sandbox payment (`sbx_...`) with no hosted checkout URL. The UI shows pending status and never collects or stores card/CVV data.
4. Deliver a correctly signed `payment.*` webhook to `POST /api/v1/payments/webhooks/sandbox` (payload, signature header and timestamp are documented in [Phase 5 commerce & payments](docs/phase-5-commerce-payments.md)). Only a verified `payment.succeeded` event marks the order paid and creates the enrollment.
5. Use **Student dashboard → Orders** to see order history, refresh status, cancel pending orders and open the player for paid orders. Failed/cancelled payments grant no access; coupons have no admin UI/API in this phase and must be provisioned in the database.

### Admin platform management (API)

1. Provision an administrator with `php artisan admin:create` in `lms-api/` (no default admin is seeded), then sign in and open `/admin`.
2. **Overview** shows live counts from persisted records, verified revenue from succeeded payments and recent activity.
3. **Users** supports search/filter/sort/pagination, detail inspection and safe activate/deactivate. Your own account cannot be deactivated.
4. **Courses** lists drafts and published courses; inspect curriculum, publish/unpublish and moderate course content.
5. **Categories** supports create/edit/delete; categories still assigned to courses cannot be deleted.
6. **Orders** is read-only and shows order, item, payment and payment-event details. There are no admin controls to create or alter financial records.

### In-app notifications (API)

1. Sign in with any active role; the navbar shows a bell with an unread badge once notifications exist.
2. Trigger activity through the normal flows: enroll in a free course, complete a verified payment webhook, ask/answer a question, receive a certificate, publish/unpublish/moderate a course, or activate/deactivate an account as admin.
3. Open the bell to preview recent notifications, mark one or all as read, and click through to the relevant course player, Q&A tab, order list, certificates tab or dashboard.
4. Open **View all notifications** (`/notifications`) for the paginated list with All/Unread/Read filters, read/unread indicators, deletion and retry states.
5. Optional email: only when `NOTIFICATIONS_EMAIL_ENABLED=true` in `lms-api/.env` **and** a real mailer (for example SMTP with credentials) is configured will email be attempted; with the defaults no email is sent.

### Search, discovery and recommendations (API)

1. Open **Courses** and type a term; suggestions load from actual published courses and categories after a short debounce. Selecting a course opens its detail page; selecting a category applies that category filter.
2. Combine category, level, free/paid or price-range and minimum-rating filters with sorting by relevance, newest, top rated, popularity, price or title; clear filters resets the catalog.
3. Open a published course detail page and review the **Related courses** section, which shows only published courses ranked by shared category/level/instructor with real reason badges.
4. Sign in as a student and open the dashboard overview to see **Recommended for you**. Recommendations use only that student's enrollments and lesson completions and exclude courses already enrolled; students with no activity see an explicit general fallback based on real popularity/ratings.

### Legacy localStorage demo

Preserved legacy localStorage data and legacy-only flows (`Courses`, `CourseProgress`, `LessonNotes`, `Discussions`, `ViewingCourseIndex`, legacy free-course enrollment and quizzes/assignments) remain untouched. Opening `/courseplayer` without a `?course=` query param uses the legacy player against legacy localStorage records; API courses never read or write those keys. A legacy paid browser-only course opened in `/checkout` is marked as not purchasable through secure checkout, and no payment is simulated.

**Supported video links:** `youtube.com/watch?v=…`, `youtu.be/…`, `youtube.com/embed/…`, `youtube.com/shorts/…` and `youtube.com/live/…`. A start time such as `?t=1m30s` is respected. Some videos have embedding turned off by their owner; the player shows a "Watch it on YouTube" link for those.

---

## Project structure

```
src/
├── App.jsx                  Routes and context providers
├── main.jsx                 App entry point
├── index.css                Global styles
├── assets/                  Images and logo
├── utils/
│   ├── youtube.js           YouTube link parsing and embed URLs
│   ├── image.js             Thumbnail compression helper
│   ├── money.js             Currency (integer cents) and date formatting
│   ├── status.js            Status label formatting
│   ├── scroll.js            Route-change scroll planning helper
│   └── courseHelpers.js     Shared course helper functions
├── Context/                 State management (React Context)
│   ├── AuthProvider.jsx     API authentication and token session state
│   ├── CatalogProvider.jsx  API catalog, debounced search/suggestions, filters, sorting, pagination
│   ├── CourseProvider.jsx   Preserved legacy localStorage courses/progress/notes/comments
│   ├── StudentProvider.jsx  Student form state, legacy lists, role profile
│   ├── InstructorProvider.jsx
│   ├── AdminProvider.jsx
│   └── UserProvider.jsx     Login/signup tab selection and API calls
├── services/                Shared API client, auth/course/learning/commerce/reviews-Q&A-certificates/admin helpers
├── config/                  Frontend environment config
├── Pages/                   Home, Courses, About, Q&A
└── Components/
    ├── Navbar, HeroSection, Linebar, FeaturedCourses (API categories),
    │   BlueBar, Footer
    ├── CourseSidebar, CoursesList, CourseDetail (API-backed with filters/suggestions, free enrollment, reviews, Q&A and related courses)
    ├── Login, Signup, RequireAuth
    ├── ScrollToTop (route-change scroll restoration mounted in App.jsx)
    ├── Checkout (API-backed paid checkout with coupons/orders, legacy fallback), CoursePlayer (API-backed with ?course=, legacy fallback), LegacyCoursePlayer
    ├── Certificates (public certificate verification page)
    └── StudentDashboard (API-backed enrollments, recommendations, certificates and orders), InstructorDashboard (API courses and Q&A), AdminDashboard (API-backed overview, users, courses, categories, read-only orders and demo-admin read-only mode), NewCourse (API wizard)
```

Each component keeps its own `.jsx` and `.css` file side by side.

---

## How data is stored

Authentication and API learning/commerce data use the Laravel API. The browser stores only the bearer token in `sessionStorage` (`lms.auth.token`); no passwords, card numbers, CVV or payment credentials are stored by the new flows. Enrollment, progress, lesson completions, personal notes, discussion comments, coupons/redemptions, orders, order item snapshots, payments, verified payment events, course reviews, course questions/answers, issued certificates and in-app notifications for API courses/accounts are stored in MySQL. Legacy account keys and the remaining legacy LMS data stay in the browser's localStorage and are preserved untouched:

| Key | Contents |
| --- | --- |
| `Students`, `Instructors`, `Admins` | Legacy account data preserved for existing dashboard views (not used for authentication) |
| `CurrentStudent`, `CurrentInstructor`, `CurrentAdmin` | Legacy session keys preserved but ignored (no auto-login) |
| `Courses` | All courses, including modules, lesson video links and enrolled students |
| `CourseProgress` | Completed lessons, quizzes and assignments per student and course |
| `LessonNotes`, `Discussions` | Student notes and lesson comments |
| `ViewingCourseIndex` | The course currently open |

To reset browser data completely, clear the site's data in your browser (DevTools → Application → Local Storage → Clear). The backend database is separate.

---

## Tech stack

- [React](https://react.dev) 19
- [React Router](https://reactrouter.com) 7
- [Vite](https://vite.dev) for development and builds
- [Oxlint](https://oxc.rs) for linting
- Plain CSS with media queries (no UI framework)

---

## Limitations

This project is a front-end demo, so keep these in mind:

- **Authentication, API learning, API commerce, reviews/Q&A, certificates, admin management, in-app notifications and discovery/recommendations are backend-backed; legacy data is still browser-local.** Passwords are hashed in the Laravel database, but legacy plaintext account entries may still exist in old localStorage data and are not migrated/used. API routes enforce roles, account status, enrollment, ownership, certificate ownership, order privacy, notification ownership and admin-only management server-side; do not use real passwords or personal data in legacy localStorage demo data.
- **Discovery and recommendations are deterministic and built from existing tables.** Search uses SQL `LIKE` matching rather than an external search engine; related courses rank by shared published course attributes; student recommendations use only that student's persisted enrollments and lesson completions and fall back explicitly to general popularity/ratings when no activity exists. No machine-learning model, fabricated ratings or private student signals are used.
- **Legacy localStorage data stays on one device and browser.** Browsers allow roughly 5 MB of localStorage; legacy courses and legacy-only flows still live there. Legacy course progress, notes and comments are keyed by course position and kept in sync when a legacy course is deleted.
- **Payments are sandbox-only.** Paid API checkout uses a clearly separated sandbox/test payment adapter (`PAYMENT_PROVIDER=sandbox` + `PAYMENT_SANDBOX_WEBHOOK_SECRET`) that completes only after a correctly signed server webhook; no live provider, SDK, hosted checkout page, real charges or credentials are included. Without a configured provider, paid checkout returns `503` while free courses remain enrollable. Coupons have no admin UI/API and are provisioned in the database. Legacy paid browser-only courses cannot be purchased through secure checkout.
- **Notifications are in-app by default; email is optional and unconfigured by default.** In-app notifications poll every 30 seconds plus refresh on local actions (no websocket/broadcast driver is added). Email is attempted only when explicitly enabled and a real mail transport exists; with the default `log` mailer or missing credentials nothing is delivered and nothing is reported as sent. No real SMTP delivery is verified in this repository.
- **Legacy quizzes/assignments are not API-backed**; API courses support video, article and link lessons.
- **The public portfolio demo accounts are shared and intentionally public.** They demonstrate the three roles with seeded demo content only; the demo admin is read-only and scoped to demo records. Demo student/instructor accounts can be modified by any visitor using the public credentials, and demo data may be changed during a public session. The idempotent seeder only creates missing demo records and never touches real accounts, courses, orders, payments or certificates. Local course photography is sourced from Pexels under the Pexels License; see [Course photography and attribution](#course-photography-and-attribution).
