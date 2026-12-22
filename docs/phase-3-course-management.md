# Phase 3 — Course Management API and Catalog Integration

Phase 3 replaces the hardcoded/localStorage course catalog and course creation flow with a real Laravel API backed by MySQL. Public catalog/course detail screens and instructor course management now use the API, while existing legacy localStorage data used by the student player, checkout, progress, notes and admin views is preserved untouched.

Enrollment, checkout, payments, student progress, notes, discussions, quizzes/assignments and legacy course migrations are **out of scope** for Phase 3 and were not implemented or migrated.

---

## Backend schema

Four additive Phase 3 migrations were added to `lms-api/database/migrations/`:

| Table | Key columns | Notes |
| --- | --- | --- |
| `categories` | `id`, unique `name`, unique `slug`, nullable `icon`, timestamps | Reference data only |
| `courses` | `id`, unique ULID `public_id`, `instructor_id` → users (cascade), `category_id` → categories (restrict), `title`, nullable `description`, nullable `thumbnail` (longText), nullable `level`, nullable `start_date`, `price_cents` unsigned int default 0, `status` default `draft`, nullable `published_at`, timestamps | Indexed by `(status, published_at)`, `(category_id, status)`, `(instructor_id, status)`, `price_cents` |
| `course_modules` | `id`, unique ULID `public_id`, `course_id` → courses (cascade), `title`, nullable `description`, nullable `duration`, `position` unsigned int default 0, timestamps | Ordered by `position`, `id` |
| `lessons` | `id`, unique ULID `public_id`, `course_module_id` → course_modules (cascade), `title`, nullable `description`, `content_type` default `video`, nullable `content_url` (2048), nullable `content_body` (longText), nullable `resource_url` (2048), nullable `duration`, `position` unsigned int default 0, timestamps | Ordered by `position`, `id` |

Models (`Category`, `Course`, `CourseModule`, `Lesson`) use explicit fillable fields; ownership, public IDs and publication timestamps cannot be mass-assigned. `HasPublicId` generates a ULID on creation and uses it as the route key, so array indexes are never persistent identifiers.

Enums and support classes:

- `App\Enums\CourseStatus`: `draft`, `published`
- `App\Enums\LessonContentType`: `video`, `article`, `link`
- `App\Support\CourseLevel`: `Beginner`, `Intermediate`, `Advanced`
- `App\Support\LessonContentValidator`: validates required content references per lesson type
- `App\Rules\SafeThumbnail`: only `http(s)` URLs or base64 image data URLs
- `App\Support\Pagination`: normalized pagination metadata

### Reference categories

`Database\Seeders\CategorySeeder` seeds only the platform's six reference categories (`Web Development`, `App Development`, `Graphic Designing`, `Database`, `Speaking Languages`, `Digital Marketing`) with stable slugs and icons. `DatabaseSeeder` calls only `CategorySeeder`.

- No users, admins, credentials, courses, modules or lessons are seeded.
- Seeding is idempotent (`updateOrCreate` on slug).
- Categories are required by the course creation wizard, so run `php artisan db:seed` after `php artisan migrate`.

---

## Public API

All endpoints use the existing `{ "success": bool, "message": string, "data": ... }` envelope. Unknown resources and drafts return the standard 404 envelope.

| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/v1/categories` | Lists categories ordered by name with `coursesCount` counting **published** courses only |
| `GET` | `/api/v1/courses` | Paginated public catalog; **published courses only** |
| `GET` | `/api/v1/courses/{course}` | Published course detail by ULID public ID with ordered modules and lessons; drafts return 404 |

`GET /api/v1/courses` query parameters:

- `search` — case-insensitive title search (`LIKE`)
- `category` — category slug, or `categories[]` for multiple slugs
- `level` — one level, or `levels[]` for multiple levels
- `min_price`, `max_price` — price range in integer cents; `max_price` must be ≥ `min_price`
- `sort` — `latest` (default), `oldest`, `price_asc`, `price_desc`, `title_asc`, `title_desc`
- `per_page` — 1–50 (default 12), `page` — page number

Public course resources expose safe fields only: `id`, `title`, `description`, `thumbnail`, `level`, `startDate`, `priceCents`, `status`, `publishedAt`, `category`, `instructor` (`id`, `name`), `modulesCount`, `lessonsCount`, and nested `modules[].lessons[]` on detail. Drafts are excluded from listings, category counts and public detail.

---

## Instructor API

All instructor routes are under `auth:sanctum` + `role:instructor` and every course/module/lesson action is checked by a policy.

| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/v1/instructor/courses` | Own courses only, including drafts; supports `search`, `status`, `sort`, `per_page`, `page` |
| `POST` | `/api/v1/instructor/courses` | Creates an own draft/published course; accepts optional nested `modules[].lessons[]` in one transaction |
| `GET` | `/api/v1/instructor/courses/{course}` | Own course detail with modules/lessons |
| `PUT` | `/api/v1/instructor/courses/{course}` | Updates own course; publishing rules apply |
| `DELETE` | `/api/v1/instructor/courses/{course}` | Deletes own course and cascades its modules/lessons |
| `POST` | `/api/v1/instructor/courses/{course}/modules` | Creates a module at the end of the course |
| `PUT` | `/api/v1/instructor/courses/{course}/modules/{module}` | Updates a module |
| `DELETE` | `/api/v1/instructor/courses/{course}/modules/{module}` | Deletes a module and its lessons |
| `POST` | `/api/v1/instructor/courses/{course}/modules/reorder` | Reorders all modules; body `{ "ids": [modulePublicId, ...] }` |
| `POST` | `/api/v1/instructor/courses/{course}/modules/{module}/lessons` | Creates a lesson for the module |
| `PUT` | `/api/v1/instructor/courses/{course}/modules/{module}/lessons/{lesson}` | Updates a lesson |
| `DELETE` | `/api/v1/instructor/courses/{course}/modules/{module}/lessons/{lesson}` | Deletes a lesson |
| `POST` | `/api/v1/instructor/courses/{course}/modules/{module}/lessons/reorder` | Reorders all lessons; body `{ "ids": [lessonPublicId, ...] }` |

### Ownership and authorization

- `CoursePolicy`: only the owning instructor can view (instructor endpoint), update, delete or publish a course; only instructors can list/create.
- `CourseModulePolicy`: only the owning instructor can create, update, delete or reorder modules for a course.
- `LessonPolicy`: only the owning instructor can create, update, delete or reorder lessons for a module.
- Nested URL consistency is verified (`module` must belong to `course`, `lesson` must belong to `module`), otherwise 404.
- Students, admins and non-owners receive 403; guests receive 401 with the standard envelope (including requests without an `Accept: application/json` header).

### Validation and mass-assignment protection

- Course: `title` required, `category_id` must exist, `level` in allowed values, `start_date` `YYYY-MM-DD`, `price_cents` integer 0–100000000, `thumbnail` must pass `SafeThumbnail`, `status` must be `draft` or `published`.
- Module: `title` required; optional `description`, `duration`.
- Lesson: `title` required; `content_type` in `video|article|link`; video and link require an `http(s)` `content_url`; article requires `content_body`; optional `resource_url` must be `http(s)`; optional `description`, `duration`.
- Reorder requests must contain **every** child public ID exactly once, with no duplicates or foreign IDs.
- `instructor_id`, `public_id`, `published_at`, course/module/lesson parent IDs and positions are never accepted from request input and are assigned server-side.
- Form Request validation plus explicit service assignment keeps mass-assignment fields out of `Course::create`/`update`.

### Publication rules

Publishing (either on creation with `status=published` or by updating a draft to published) requires all of the following, otherwise a 422 validation error is returned and the transaction rolls back:

- title, category, description, valid level, start date and thumbnail
- at least one module
- every module has a title and at least one lesson
- every lesson has a title and a valid content reference for its content type

Additional integrity rules:

- `published_at` is set when a course becomes published, preserved on subsequent published updates, and cleared when unpublished to draft.
- Updates to a published course that would make it incomplete are rejected and rolled back (for example clearing required course fields or deleting the last lesson/module).
- Adding an empty module to a published course is rejected so the published curriculum stays complete.
- Multi-record operations (course create with nested content, course update, module/lesson create/update/delete/reorder) run in database transactions; course updates and content mutations lock the course row.

---

## Frontend integration

New API helper and contexts:

- `src/services/courseApi.js`: public categories/courses/course and instructor course/module/lesson endpoints using the shared `apiClient`; bearer token is passed from `AuthContext` (stored in `sessionStorage` key `lms.auth.token`).
- `src/Context/CatalogContext.jsx` / `CatalogProvider.jsx`: API-backed categories, catalog search/filter/sort/page state, loading/error/empty handling.
- `src/utils/image.js`: shared thumbnail compression helper used by the wizard.

Screens connected to the API without redesigning the existing UI/CSS:

- **Home — Browse by category** (`FeaturedCourses`): API categories with published course counts; clicking a category opens `/courses` with that category filter selected.
- **Courses catalog** (`CourseSidebar`, `CoursesList`): API categories/levels/price filters, search, sorting, pagination, loading/error/empty states; cards link to `/courses/:courseId` API detail.
- **Course detail** (`CourseDetail`): API detail by ULID for `/courses/:courseId`, with overview/curriculum/reviews/Q&A tabs, ordered modules/lessons and disabled "Enroll now" button noting enrollment is not available yet. The legacy `/courses/coursename` route still falls back to the preserved legacy localStorage course selection.
- **Instructor dashboard** (`InstructorDashboard`): API own-course list with drafts/published badges, module/lesson counts, edit, publish/unpublish and delete actions, plus loading/error/empty states. Legacy localStorage-based Students/Earnings tabs remain available for preserved legacy data.
- **Course wizard** (`NewCourse`): create mode posts basics/pricing plus nested modules/lessons to `POST /instructor/courses` as draft or published; edit mode (`/instructor/courses/:courseId/edit`) loads the course from the API and manages basics/pricing, module/lesson CRUD, ordering and publish/unpublish through instructor endpoints.

Legacy behavior preserved:

- `CourseProvider` and its localStorage keys (`Courses`, `CourseProgress`, `LessonNotes`, `Discussions`, `ViewingCourseIndex`) remain untouched.
- Student dashboard, course player, checkout and admin dashboard continue to use the legacy localStorage flows; no enrollment, checkout or payment behavior was added to API courses.
- Existing CSS files and layouts were kept; Phase 3 CSS additions are additive for states, badges, actions and wizard management controls.
- No legacy data was deleted or migrated; no course records or user accounts were seeded.

---

## Verification (actual results)

All Phase 3 work was verified locally without committing, pushing, deploying or running destructive database operations.

### Backend tests

```bash
php artisan test
```

Result: **47 passed, 463 assertions** (covers existing Phase 1/2 auth tests plus Phase 3 feature tests):

- `tests/Feature/Api/CatalogTest.php`: category listing and published counts; published-only public listing/detail; draft privacy; ordered modules/lessons with ULIDs; search, category/multi-category, price range, sorting, pagination, invalid filter validation.
- `tests/Feature/Api/InstructorCourseTest.php`: draft creation with server-owned fields; own-course list including drafts; view/update/delete; ownership isolation (403); student/admin/guest blocking including non-JSON `Accept` 401 envelope; validation; incomplete publication rules; unpublish timestamp clearing; published-course invalid update rollback; nested transaction creation and rollback.
- `tests/Feature/Api/InstructorContentTest.php`: module and lesson create/update/delete/reorder for video/article/link; ownership isolation; nested URL consistency 404s; content-reference validation; published integrity rules (empty module, last lesson/module deletion rollback); public detail visibility only after publication.

### Local MySQL migration, seeding and live HTTP smoke

- `php artisan migrate`: four Phase 3 migrations ran successfully and non-destructively on local `lms_db`.
- `php artisan migrate:status`: all migrations reported `Ran`.
- `php artisan db:seed`: seeded 6 categories only.
- Live HTTP smoke against `php artisan serve` verified:
  - `GET /api/v1/categories` → 200, 6 reference categories with published `coursesCount` 0
  - `GET /api/v1/courses` → 200 empty public catalog initially
  - `GET /api/v1/instructor/courses` unauthenticated → 401 envelope (without requiring a JSON Accept header)
  - Registering two temporary instructors and creating a draft course → 201 draft with server-owned instructor and null `publishedAt`
  - Draft excluded from public search and returning 404 on public detail; other instructor gets 403
  - Publishing incomplete course → 422
  - Creating module and video lesson → 201 with ULID IDs and positions starting at 0
  - Publishing complete course → 200 with `publishedAt`; public search returns 1 and detail exposes module/lesson
  - Adding an empty module to published course → 422; invalid reorder → 422; valid reorder → 200
  - Deleting course → public detail returns 404; temporary account logout succeeded
- Temporary smoke users, tokens and courses were removed after verification; final local DB state: `categories=6`, `users=0`, `courses=0`, `course_modules=0`, `lessons=0`, `personal_access_tokens=0`.

### Frontend checks

- `npm run lint`: exit 0 with only 4 pre-existing warnings in untouched files (`App.jsx` unused imports, `main.jsx` unused import, `CourseProvider.jsx` exhaustive-deps).
- `npm run build`: production build succeeded (`vite build`, 91 modules transformed).

---

## Intentionally out of scope

- Enrollment, checkout, payments and purchase flows for API courses
- Student progress, note/discussion persistence, certificates and quizzes/assignments for API courses
- Migrating or deleting legacy localStorage records
- Seeding demo users, admins, credentials or courses
- File upload storage for thumbnails (thumbnails remain safe URLs or compressed base64 data URLs)
