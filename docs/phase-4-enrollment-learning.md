# Phase 4 — Enrollment and Learning Management

Phase 4 adds real, API-backed student enrollment and learning management on top of the Phase 1–3 Laravel API and React app. Students can enroll in published free API courses, access enrolled course content, complete lessons, track server-calculated progress, manage personal lesson notes, and participate in course discussions. Existing Phase 1–3 catalog, instructor, auth and admin flows remain intact. Legacy localStorage learning data (`Courses`, `CourseProgress`, `LessonNotes`, `Discussions`, `ViewingCourseIndex`) is preserved untouched and is not migrated or deleted.

No payment processing, paid-course enrollment, quizzes/assignments migration, or Phase 5 work is included.

---

## Backend schema

Four additive migrations were added to `lms-api/database/migrations/` (existing tables/data are never modified or dropped):

| Table | Key columns | Constraints / indexes |
| --- | --- | --- |
| `enrollments` | `id`, unique ULID `public_id`, `user_id` → users (cascade), `course_id` → courses (cascade), `status` default `active`, nullable `enrolled_at`, `completed_at`, `last_accessed_at`, timestamps | Unique `(user_id, course_id)` prevents duplicate enrollment; indexes `(user_id, status)`, `(course_id, status)`, `enrolled_at` |
| `lesson_completions` | `id`, unique ULID `public_id`, `enrollment_id` → enrollments (cascade), `lesson_id` → lessons (cascade), nullable `completed_at`, timestamps | Unique `(enrollment_id, lesson_id)` makes completion idempotent; indexes `lesson_id`, `completed_at` |
| `lesson_notes` | `id`, unique ULID `public_id`, `user_id` → users (cascade), `lesson_id` → lessons (cascade), `content` text, timestamps | Indexes `(user_id, lesson_id)`, `(lesson_id, created_at)` |
| `discussion_comments` | `id`, unique ULID `public_id`, `course_id` → courses (cascade), nullable `lesson_id` → lessons (null on delete), `user_id` → users (cascade), `content` text, timestamps | Indexes `(course_id, created_at)`, `(course_id, lesson_id, created_at)`, `user_id` |

Models and support classes:

- `App\Enums\EnrollmentStatus`: `active`, `completed`.
- Models `Enrollment`, `LessonCompletion`, `LessonNote`, `DiscussionComment` use `HasPublicId` (auto-generated ULID route key) and explicit fillable fields only (`status`, `completed_at`, `last_accessed_at` for enrollments; `completed_at` for completions; `content` for notes/comments). Ownership IDs, parent/course/lesson IDs and `public_id` are assigned server-side and cannot be mass-assigned.
- Existing models gained relationships: `User::enrollments()`, `lessonNotes()`, `discussionComments()`; `Course::enrollments()`, `discussionComments()`; `Lesson::completions()`, `notes()`, `discussionComments()`.
- Factories added for tests only (`EnrollmentFactory`, `LessonCompletionFactory`, `LessonNoteFactory`, `DiscussionCommentFactory`). No seeders/users/courses/enrollments were added to production data.

---

## API endpoints

All routes use the standard `{ "success": bool, "message": string, "data": ... }` envelope. Public catalog/auth and instructor routes from Phases 2–3 are unchanged.

### Enrollment (authenticated student only: `auth:sanctum` + `role:student`)

| Method | Endpoint | Description |
| --- | --- | --- |
| `POST` | `/api/v1/courses/{course}/enroll` | Enrolls the authenticated student in a published, free course. Returns `201` with the enrollment, course summary, and server progress. Duplicates return `409`. |
| `GET` | `/api/v1/student/enrollments` | Lists only the authenticated student's enrollments with course and server progress. Supports `status=active|completed`, `course=<coursePublicId>`, `per_page` (1–50), `page`. |
| `GET` | `/api/v1/student/enrollments/{enrollment}` | Shows one own enrollment; another student's enrollment returns `403`; unknown ULID returns `404`. |
| `GET` | `/api/v1/student/dashboard` | Returns `{ stats, enrollments }` for the authenticated student only. Stats include total/active/completed enrollments, completed/total lessons and overall progress percentage. |

Enrollment rules:

- Guests receive `401`; instructors, admins and other non-student roles receive `403`.
- Only published courses can be enrolled in; draft/unknown courses return `404`.
- Duplicate enrollment is rejected with `409` and the unique DB constraint remains the final safeguard. Enrollment is transactional and locks the course row.
- **Temporary development policy — free courses only:** paid courses (`price_cents > 0`) return `422` with `Paid course enrollment is not available yet...`. No payment is processed. Paid enrollment is intentionally deferred to Phase 5.
- `EnrollmentService` assigns `user_id`, `course_id`, `status=active`, `enrolled_at`, `last_accessed_at` server-side; request-supplied IDs/status/progress are ignored.

### Learning (authenticated enrolled student only)

| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/v1/student/courses/{course}/content` | Returns the published course with ordered modules/lessons, own enrollment, and server progress; updates `last_accessed_at`. |
| `GET` | `/api/v1/student/courses/{course}/progress` | Returns course ID plus server-calculated progress for the own enrollment. |
| `POST` | `/api/v1/student/lessons/{lesson}/complete` | Idempotently marks a lesson complete for the student's enrollment and returns updated progress. |
| `DELETE` | `/api/v1/student/lessons/{lesson}/complete` | Idempotently clears the completion and returns updated progress. |

Learning rules:

- Non-enrolled students, other roles and guests are rejected with `403`/`401`.
- Unpublished courses and their lessons return `404` even if an enrollment row exists.
- Request-supplied progress/completion values are ignored; every response progress is derived and persisted server-side.
- Lesson ownership is validated: the lesson's module must belong to the enrollment's course. A lesson from another course returns `403` (not enrolled in that course) or `422` from the service guard; no cross-course completions are created.
- Completion/uncompletion runs in a transaction with an enrollment row lock. Repeated completion returns the original `completed_at` and no extra row; repeated uncomplete is a no-op.
- `LearningService::progressFor()` loads the course's modules/lessons ordered by `position, id`, counts persisted completions restricted to lessons belonging to that course, computes `progressPercent = totalLessons > 0 ? round((completedLessons / totalLessons) * 100) : 0`, and sets enrollment status to `completed` when `totalLessons > 0 && completedLessons === totalLessons` (with `completed_at`) or back to `active` (clearing `completed_at`) otherwise.

### Lesson notes (personal, authenticated enrolled student only)

| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/v1/student/lessons/{lesson}/notes` | Lists only the authenticated student's own notes for the lesson, oldest first. |
| `POST` | `/api/v1/student/lessons/{lesson}/notes` | Creates a note for the authenticated student on an accessible lesson. |
| `PUT` | `/api/v1/student/notes/{note}` | Updates an owned note; non-owners receive `403`. |
| `DELETE` | `/api/v1/student/notes/{note}` | Deletes an owned note; non-owners receive `403`. |

- Content is required, trimmed, string, max 5000 characters.
- Course must be published and the student enrolled; another student never sees or modifies these notes.
- `LessonNotePolicy` checks ownership, published course and enrollment for update/delete.

### Course discussions (authenticated enrolled student only)

| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/v1/student/courses/{course}/discussions` | Lists course comments oldest first. Optional `lesson=<lessonPublicId>` filters to a lesson and is validated to belong to the course (422 otherwise). |
| `POST` | `/api/v1/student/courses/{course}/discussions` | Creates a comment (optionally with `lesson_id`) as the authenticated student. |
| `PUT` | `/api/v1/student/discussions/{discussion}` | Updates an owned comment; non-owner gets `403`. |
| `DELETE` | `/api/v1/student/discussions/{discussion}` | Deletes an owned comment; non-owner gets `403`. |

- Content is required, trimmed, string, max 5000 characters.
- Comments expose author `{ id, name }` only, plus an `author`-derived `canEdit` boolean; no emails/passwords are exposed.
- `DiscussionCommentPolicy` checks ownership, published course and enrollment for update/delete. Draft courses block list/create/edit/delete (404/403).
- Course and lesson relationship is validated server-side; cross-course lesson IDs return 422.

---

## Frontend integration

- New `src/services/learningApi.js` wraps all student enrollment/learning/notes/discussions endpoints through the existing `apiClient` with `Authorization: Bearer <token>` from `AuthContext` (`sessionStorage`, `lms.auth.token`).
- **Course detail** (`CourseDetail.jsx`): API courses now check enrollment for signed-in students and support free enrollment:
  - guests get an "Enroll now" link to `/login` with the student tab selected;
  - non-student roles see a disabled button explaining only student accounts can enroll;
  - students see "Checking enrollment...", an active "Enroll now" action for free published courses (with loading/error feedback and duplicate `409` recovery), "Go to course" linking to `/courseplayer?course=<publicId>` once enrolled, a completed label when finished, or a disabled paid state explaining paid enrollment is not available yet.
  - Legacy localStorage course detail fallback remains untouched.
- **Student dashboard** (`StudentDashboard.jsx`): loads `GET /student/dashboard` with loading/error+retry/empty states. My Courses cards and progress bars use API enrollments and server progress; clicking opens `/courseplayer?course=<publicId>`. Certificates derive from API completed enrollments. The Courses tab still renders the existing API catalog; messaging/upcoming-classes sections keep their existing UI. Legacy localStorage enrollment data is not used as a dashboard source of truth.
- **Course player** (`CoursePlayer.jsx`): when `?course=<publicId>` is present, the API-backed player loads course content, renders server-rendered modules/lessons for `video`, `article` and `link` types, uses server progress and completion IDs for progress bars, roadmap and lesson checkmarks, and supports mark complete / mark incomplete. It includes real notes CRUD, lesson-filtered discussion comments with create/edit/delete for owned comments, and loading/empty/error/retry states. Without a `?course=` parameter, it delegates to `LegacyCoursePlayer.jsx` so preserved legacy localStorage flows still work without mixing data sources. Existing visual layout/classes and CSS were retained; new CSS rules are additive for notes/actions/errors.
- Legacy localStorage keys and `CourseProvider` functions remain untouched and are never written by Phase 4 connected flows. No existing localStorage data is migrated or deleted.

---

## Verification (actual results)

All Phase 4 work was verified locally without committing, pushing, deploying or running destructive database operations.

### Backend feature tests

```bash
php artisan test
```

Result: **61 passed, 780 assertions** (up from the Phase 3 baseline of 47 passed, 463 assertions). Phase 4 tests:

- `tests/Feature/Api/EnrollmentTest.php`: free published enrollment, mass-assignment protection, duplicate 409, draft 404, role/guest blocking, paid course 422, own-only listing/filter/pagination/show/dashboard and other-student isolation.
- `tests/Feature/Api/LearningTest.php`: enrolled content/progress access, non-enrolled/other-role blocking, draft/unpublished lesson 404, cross-course lesson rejection, idempotent complete/uncomplete, server-side percentages, enrollment status/completion timestamp synchronization, filtering stray completions from other courses.
- `tests/Feature/Api/NotesDiscussionsTest.php`: note CRUD, trimming/validation, personal isolation, ownership 403s, draft-course blocking, discussion list/create/filter with lesson validation, owner-only edit/delete, `canEdit`/author privacy, role/guest blocking.
- `tests/Feature/Phase4MigrationsTest.php`: additive tables/columns exist and Phase 1–3 tables remain intact.

### Local MySQL migrations and live API smoke

- `php artisan migrate` ran the four Phase 4 migrations on local `lms_db` (batch 4) without touching existing data.
- `php artisan migrate:status`: all 13 migrations reported `Ran`.
- Live HTTP smoke against `php artisan serve` passed 41 checks: temporary instructor/student registration, published free/paid course creation, free enrollment 201, duplicate 409, paid 422, non-enrolled content 403, content (2 lessons), progress 0 → 50 → 100 completed → 50 active → 100 completed, idempotent completion timestamp, dashboard stats 100%, enrollment list/show, note create/list/update/delete plus other-student isolation/403, discussion create/list filter/canEdit/update/delete plus non-owner 403.
- Temporary smoke users, tokens, courses, modules, lessons and activity records were removed via targeted marker-based cleanup. Final local DB state: `users=0`, `categories=6`, `courses=0`, `course_modules=0`, `lessons=0`, `enrollments=0`, `lesson_completions=0`, `lesson_notes=0`, `discussion_comments=0`, `personal_access_tokens=0`.

### Frontend checks

- `npm run lint`: exit 0; only the same 4 pre-existing warnings in untouched code (`src/main.jsx`, `src/App.jsx` ×2, `src/Context/CourseProvider.jsx`). No new warnings/errors.
- `npm run build`: production build succeeded (`vite build`, 93 modules transformed).

---

## Remaining limitations / out of scope

- Paid courses cannot be enrolled in yet; payment processing and paid enrollment are deferred to Phase 5. No checkout/order/payment tables or fake transactions were added.
- Quizzes and assignments remain legacy-only; API learning supports `video`, `article` and `link` lessons.
- Legacy localStorage records remain preserved and unmigrated; legacy-only flows still use `LegacyCoursePlayer` and legacy catalog/checkout paths.
- No enrollment deletion endpoint, no instructor/admin enrollment roster UI, and no certificate generation beyond the dashboard's completion display.
- No demo data, seeded users or credentials were added.
- Nothing was committed, pushed or deployed; all Phase 1–4 work remains in the working tree.
