# Phase 7 — Admin Platform Management

Phase 7 turns the admin area into an **API-backed platform management console** on top of the completed Phases 1–6 LMS API and React app. It adds real database-backed dashboard statistics/activity, safe account activation/deactivation, course publishing and content moderation, category CRUD, and read-only order/payment inspection. All changes are additive: existing tables, rows, endpoints, dashboards, legacy localStorage flows and Phase 1–6 tests remain preserved and working. No legacy data was migrated, no records or payments were fabricated/seeded, no historical financial/enrollment records can be deleted or altered through admin management endpoints, and no commits, pushes, deployments or Phase 8 work were performed.

---

## Backend schema

One additive migration was added to `lms-api/database/migrations/` (existing tables/rows are never modified or dropped):

| Migration | Table / change | Key columns and constraints |
| --- | --- | --- |
| `2026_12_20_100000_add_account_status_to_users_table` | `users` (additive columns) | `is_active` boolean default `true` (MySQL `tinyint(1) NOT NULL DEFAULT 1`), nullable `deactivated_at` timestamp, and composite index `users_role_is_active_index` on `(role, is_active)`. Existing accounts stay active by default; no rows are deleted or rewritten. |

Supporting backend classes:

- **Account lifecycle**: `User` casts `is_active` to boolean, adds `isActive()`, and exposes `deactivated_at`; `UserFactory::inactive()` supports tests only. `EnsureAccountIsActive` middleware (`account.active` alias) rejects requests from deactivated accounts, `AuthController::login` rejects inactive accounts, and `AdminUserService::updateStatus` runs in a transaction with `lockForUpdate()` on the target user, prevents self-deactivation and deactivation of the final active administrator, and deletes the target's Sanctum tokens on deactivation. Activation clears `deactivated_at`.
- **Policies** (auto-discovered): `UserPolicy` (`viewAny`, `view`, `manage`, `changeStatus` admin-only; self-protection is enforced by `changeStatus` plus the service), `CategoryPolicy` (admin-only CRUD), `CoursePolicy` gained admin-facing `adminViewAny`/`adminView`/`moderate`/`adminChangeStatus` while keeping existing instructor ownership rules, and `OrderPolicy` gained `adminViewAny`/`adminView` with `modify`/`delete` always returning `false`.
- **Form Requests** (`App\Http\Requests\Admin`): `ListAdminUsersRequest`, `UpdateUserStatusRequest`, `ListAdminCoursesRequest`, `UpdateAdminCourseStatusRequest`, `ModerateCourseRequest`, `ListAdminCategoriesRequest`, `StoreCategoryRequest`, `UpdateCategoryRequest`, `ListAdminOrdersRequest`.
- **Resources** (`App\Http\Resources`): `AdminUserResource` (adds `status`, `isActive`, `deactivatedAt`, `updatedAt` and count fields; never password hashes or tokens), `AdminCourseResource` (wraps the existing `CourseResource` plus `enrollmentsCount`/`ordersCount`), `AdminCategoryResource` (adds `coursesCount`/`publishedCoursesCount`), `AdminPaymentResource` (omits `provider_checkout_url`, webhook payloads and raw provider event IDs), `AdminOrderResource` (read-only order, items, payments, coupon summary, student summary and sanitized payment events).
- **Services**: `AdminDashboardService` (grouped counts from persisted records plus recent activity), `AdminUserService`, `CategoryService` (transactional CRUD with unique slug handling and dependency-checked deletion). Course updates/status changes reuse the existing `CourseService`, so publication rules continue to be enforced server-side.

---

## API endpoints

All endpoints live under `/api/v1/admin` inside `auth:sanctum` + `account.active` and nested `role:admin` middleware, and use the standard `{ success, message, data }` envelope. Responses are paginated with `data.items` and `data.pagination`.

### Dashboard

| Method & path | Access | Behavior |
| --- | --- | --- |
| `GET /admin/dashboard` | Admin bearer (`role:admin`, `UserPolicy::viewAny`) | Returns real persisted statistics only: `users` (`total`, `active`, `inactive`, `byRole`), `courses` (`total`, `byStatus`), `enrollments` (`total`, `byStatus`), `orders` (`total`, `byStatus`), `payments` (`total`, `byStatus`), `revenue` (`currency`, `verifiedCents`, `verifiedPaymentsCount`, `byCurrency[]` counting **succeeded** payments only), and `recentActivity` (up to 12 newest entries from users, courses, enrollments, orders, payments, certificates, reviews and questions). No mock or hardcoded statistics. |

### User management

| Method & path | Access | Behavior |
| --- | --- | --- |
| `GET /admin/users` | Admin (`UserPolicy::viewAny`) | Paginated users with `search` (name/email), `role`, `status` (`active|inactive`), `sort` (`latest|oldest|name_asc|name_desc`), `per_page` (1–50) and `page`. Includes count fields for courses, enrollments, orders and certificates. |
| `GET /admin/users/{user}` | Admin (`UserPolicy::view`) | Inspect one account with the same safe resource shape and counts. |
| `PATCH /admin/users/{user}/status` | Admin (`UserPolicy::changeStatus`) | Body `status: active|inactive`. Deactivation revokes the target's API tokens and blocks login; admins cannot deactivate themselves, and the last active administrator cannot be deactivated (`422`). Historical data is never deleted. |

### Course management and moderation

| Method & path | Access | Behavior |
| --- | --- | --- |
| `GET /admin/courses` | Admin (`CoursePolicy::adminViewAny`) | Lists all courses including drafts with `search` (title/instructor name), `status` (`published|draft`), `category_id`, `instructor_id`, `sort` (`latest|oldest|title_asc|title_desc|price_asc|price_desc`), `per_page` and `page`, with curriculum and engagement counts. |
| `GET /admin/courses/{course}` | Admin (`CoursePolicy::adminView`) | Full course detail including ordered modules/lessons, category, instructor and counts. |
| `PATCH /admin/courses/{course}/status` | Admin (`CoursePolicy::adminChangeStatus`) | Publish/unpublish through `CourseService`; existing publication requirements (complete details, category, thumbnail, level, start date and at least one lesson per module) remain enforced and invalid transitions return validation errors. |
| `PATCH /admin/courses/{course}` | Admin (`CoursePolicy::moderate`) | Moderation update of course content (title, description, category, level, start date, price, thumbnail) through `CourseService`, preserving publication/curriculum rules and server-owned fields. |

### Category management

| Method & path | Access | Behavior |
| --- | --- | --- |
| `GET /admin/categories` | Admin (`CategoryPolicy::viewAny`) | Paginated categories ordered by name with optional `search` (name/slug), `per_page` and `page`, including total and published course counts. |
| `POST /admin/categories` | Admin (`CategoryPolicy::create`) | Create a category (`name` required; optional `slug` and `icon`). Slugs are normalized; omitted slugs are generated uniquely with numeric suffixes on collision. |
| `GET /admin/categories/{category}` | Admin (`CategoryPolicy::view`) | Inspect one category with dependency counts. |
| `PUT /admin/categories/{category}` | Admin (`CategoryPolicy::update`) | Update name, slug and/or icon. Duplicate slugs return `422`. |
| `DELETE /admin/categories/{category}` | Admin (`CategoryPolicy::delete`) | Deletes only when no course references the category; otherwise returns `422` validation envelope. |

### Read-only orders and payments

| Method & path | Access | Behavior |
| --- | --- | --- |
| `GET /admin/orders` | Admin (`OrderPolicy::adminViewAny`) | Read-only paginated order listing with `search` (reference, customer name/email, provider payment ID), `status`, `payment_status`, `sort` (`latest|oldest`), `per_page` and `page`. Exposes order amounts, customer/student summary and payment statuses. |
| `GET /admin/orders/{order}` | Admin (`OrderPolicy::adminView`) | Read-only transaction detail: order items, payments, coupon summary, student summary and sanitized payment events (`eventType`, `provider`, `signatureVerified`, processing timestamps/errors). Provider checkout URLs, raw webhook payloads and raw provider event IDs are never exposed. |

No admin write routes exist for orders, payments or payment events. Attempts to create, update or delete financial records through the admin API return `404`/`405` and leave persisted orders, payments and timestamps unchanged; `OrderPolicy::modify`/`delete` always deny. There is no way for an administrator to mark an order paid, fabricate a successful payment or alter verified financial records through these endpoints.

---

## Security and integrity rules

- Every `/admin` route requires a valid Sanctum bearer token, an active account (`account.active`), the `admin` role (`role:admin`) and a policy check in the controller. Guests receive `401`; students/instructors and non-admin roles receive `403`.
- Inactive accounts are blocked at login and on authenticated requests, and their tokens are revoked on deactivation. Deactivation never deletes users, courses, enrollments, orders, payments, certificates or other history.
- Self-protection: an admin cannot deactivate their own account, and the final active administrator cannot be deactivated. Admins are identified by the authenticated actor and locked target row inside the transaction.
- Admin resources output only the fields needed for management. No password hashes, remember tokens, personal access tokens, provider checkout URLs, raw webhook payloads or unnecessary private payment data are returned. `AuthController`/`UserResource` response shapes remain unchanged.
- Categories cannot be deleted while any course depends on them; this is enforced transactionally in `CategoryService`.
- Course moderation/publishing runs through the existing validated `CourseService` rules; admins cannot bypass publication requirements or overwrite server-owned relations/IDs.

---

## Frontend integration

- Added `src/services/adminApi.js` using the shared `apiClient`, bearer token headers, query builder and `getApiErrorMessage`. Covers dashboard, users, courses, categories and read-only orders.
- Added `src/utils/status.js` (`formatStatus`) and `src/Components/AdminDashboard/AdminShared.jsx` (status badges, feedback, loading/empty states, pagination).
- Replaced the legacy localStorage admin dashboard content in `src/Components/AdminDashboard/AdminDashboard.jsx` and `AdminDashboard.css` with API-backed tabs while preserving the `Navbar` and the existing visual design language:
  - **Overview** (`AdminOverview.jsx`): real dashboard statistics, verified revenue by currency, payment statuses and recent platform activity, with refresh/loading/error/empty states.
  - **Users** (`AdminUsers.jsx`): search, role/status filters, sorting, pagination, user detail inspection and confirmed activate/deactivate controls. Self-deactivation is disabled in the UI and enforced server-side.
  - **Courses** (`AdminCourses.jsx`): search/status/sort filters, pagination, full course detail with curriculum, confirmed publish/unpublish and a moderation form pre-filled from the course with server-side validation feedback.
  - **Categories** (`AdminCategories.jsx`): create/edit form, search, pagination, view detail, edit and confirmed delete with dependency-aware disabled state and server error display.
  - **Orders** (`AdminOrders.jsx`): read-only notice, search/status/payment-status filters, pagination, and full order detail with items, payments and sanitized payment events. No mutating controls exist.
- Legacy `AdminContext`/`AdminProvider` and other localStorage providers and pages remain untouched and preserved.

---

## Verification performed

- **Backend tests** (`php artisan test`, run in `lms-api/`): **113 passed, 2116 assertions** overall. New Phase 7 suites (`Phase7MigrationsTest`, `AdminAuthorizationTest`, `AdminDashboardTest`, `AdminUserManagementTest`, `AdminCourseManagementTest`, `AdminCategoryManagementTest`, `AdminOrderManagementTest`) contribute **21 tests / 375 assertions** covering the additive migration/schema/index, admin-only authorization (guest `401`, student/instructor `403`, admin allowed), dashboard statistics from real persisted records plus recent activity, user search/filter/sort/pagination/detail/status lifecycle/self-protection/token revocation, course listing/detail/publish/unpublish/moderation and permission denial, category CRUD/slug handling/dependency-checked deletion, order/payment read-only access, absence of admin financial write endpoints, sensitive-field exclusion, and unchanged financial records after mutation attempts. The updated `RoleAuthorizationTest` matches the paginated admin users contract. All pre-existing Phase 1–6 suites remain green.
- **MySQL additive verification**: `php artisan migrate` applied the single Phase 7 migration in batch 7 (all 25 migrations now `Ran`). Post-migration inspection confirmed `users.is_active` is `tinyint(1) NOT NULL DEFAULT 1`, `users.deactivated_at` is nullable, `users_role_is_active_index(role,is_active)` exists, and existing clean local data is unchanged (`categories=6`, `users=0`, `courses=0`, `course_modules=0`, `lessons=0`, `enrollments=0`, `orders=0`, `order_items=0`, `payments=0`, `payment_events=0`, `coupon_redemptions=0`, `course_reviews=0`, `course_questions=0`, `course_answers=0`, `certificates=0`). No fresh/drop/truncate/reset/seed or destructive command was used.
- **Frontend checks**: `npm run lint` reports **no errors**, only the four pre-existing warnings (`src/Context/CourseProvider.jsx`, `src/main.jsx`, `src/App.jsx` ×2). `npm run build` succeeds with 109 modules transformed. There is no frontend unit-test framework; verification is lint/build plus backend API coverage.
- **Limitations**: the admin UI remains subject to browser-side confirmation dialogs only; all protection is enforced server-side. No live payment provider exists, so order/payment views reflect only records already persisted by the verified sandbox webhook flow; administrators cannot trigger or simulate payments. Legacy localStorage admin data and legacy-only flows are preserved but not surfaced in the new API-backed admin tabs.
