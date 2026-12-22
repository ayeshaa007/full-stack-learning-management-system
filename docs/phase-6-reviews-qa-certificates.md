# Phase 6 — Reviews, Q&A and Certificates

Phase 6 adds API-backed **course reviews**, **course Q&A**, and **completion-verified PDF certificates** on top of the completed Phases 1–5 LMS API and React app. All changes are additive: existing tables, data, endpoints, dashboards, legacy localStorage flows and Phase 1–5 tests remain untouched and working. No legacy data was migrated automatically, no records were seeded/fabricated, and no commits, pushes, deployments or Phase 7 work were performed.

---

## Backend schema

Five additive migrations were added to `lms-api/database/migrations/` (existing tables/rows are never modified or dropped):

| Migration | Table / change | Key columns and constraints |
| --- | --- | --- |
| `2026_12_19_150000_create_course_reviews_table` | `course_reviews` | `id`, unique ULID `public_id`, `course_id` → `courses` (cascade delete), `user_id` → `users` (cascade delete), `rating` tiny unsigned integer, `content` text, timestamps. Unique `(user_id, course_id)` enforces one review per student/course; indexes `(course_id, created_at)` and `(course_id, rating)`. |
| `2026_12_19_150100_add_rating_columns_to_courses_table` | `courses` (additive columns) | `rating_average` decimal(3,2) default `0`, `reviews_count` unsigned integer default `0`, plus index on `rating_average`. Existing course rows are preserved with zeroed aggregates until reviews exist. |
| `2026_12_19_150200_create_course_questions_table` | `course_questions` | `id`, unique ULID `public_id`, `course_id` → `courses` (cascade delete), `user_id` → `users` (cascade delete), nullable `title` string, `content` text, timestamps. Indexes `(course_id, created_at)` and `user_id`. |
| `2026_12_19_150300_create_course_answers_table` | `course_answers` | `id`, unique ULID `public_id`, `question_id` → `course_questions` (cascade delete), `user_id` → `users` (cascade delete), `content` text, timestamps. Indexes `(question_id, created_at)` and `user_id`. |
| `2026_12_19_150400_create_certificates_table` | `certificates` | `id`, unique ULID `public_id`, unique `certificate_number` (`CERT-<ULID>`), unique 64-char `verification_code` (stored 48-char hex), unique `enrollment_id` → `enrollments` (cascade delete), `user_id` → `users` (cascade delete), `course_id` → `courses` (cascade delete), snapshot columns `student_name`, `course_title`, `instructor_name`, `completed_at`, `issued_at`, timestamps. Indexes `(user_id, issued_at)`, `course_id`, `completed_at`. |

Supporting backend classes:

- **Models** (`App\Models`): `CourseReview`, `CourseQuestion`, `CourseAnswer`, `Certificate`. All use `HasPublicId` (ULID `public_id` route binding) and explicit `#[Fillable]` attributes: only `rating`/`content` on reviews, `title`/`content` on questions, `content` on answers and no mass-assignable fields on certificates. Ownership, foreign keys, snapshots and public/verification identifiers are server-owned.
- **Relationships**: `Course` has `reviews()`, `questions()`, `certificates()`; `Course` casts `rating_average`/`reviews_count` and `CourseResource` exposes `ratingAverage`/`reviewsCount`. `User` has `courseReviews()`, `courseQuestions()`, `courseAnswers()`, `certificates()`. `Enrollment` has `certificate()` (hasOne).
- **Factories** (tests only): `CourseReviewFactory`, `CourseQuestionFactory`, `CourseAnswerFactory`, `CertificateFactory`.
- **Policies** (auto-discovered): `CourseReviewPolicy` (update/delete owner student only), `CourseQuestionPolicy` (update/delete owner student only; `answer` requires instructor who owns the question's course), `CourseAnswerPolicy` (update/delete requires instructor authorship **and** ownership of the question's course), `CertificatePolicy` (list/view/download own certificates for students), and `CoursePolicy::review()` / `CoursePolicy::askQuestion()` delegate to the existing `learn()` rule (student role + published course + enrollment).
- **Services**: `ReviewService` (transactional create/update/delete with server-side aggregate recalculation), `QaService` (transactional question/answer CRUD with course/ownership checks), `CertificateService` (server-verified eligibility, idempotent issuance, PDF rendering, verification lookup).

---

## API endpoints

All endpoints live under `/api/v1` and use the standard `{ success, message, data }` envelope. Route models bind by ULID `public_id`. Existing routes and response shapes from Phases 1–5 are unchanged.

### Course reviews

| Method & path | Access | Behavior |
| --- | --- | --- |
| `GET /courses/{course}/reviews` | Public (optional bearer token for `canEdit`/`canDelete`) | Published courses only (draft returns `404`). Paginated (`per_page` 1–50, default 12, newest first) with `data.items`, `data.pagination` and `data.summary: { averageRating, reviewsCount }`. Items expose public author name only (no email/internal IDs) plus `canEdit`/`canDelete` for the owning student. |
| `POST /student/courses/{course}/reviews` | Student bearer (`role:student`) | Published course, student must be enrolled; rating required integer 1–5, content required trimmed string max 5000. Duplicate review returns `409`; unique `(user_id, course_id)` enforces at DB level too. |
| `PUT /student/reviews/{review}` | Student owner only | Partial validation (`rating` sometimes integer 1–5, `content` sometimes required trimmed string max 5000). Non-owner students/other roles receive `403`. Recalculates aggregates. |
| `DELETE /student/reviews/{review}` | Student owner only | Deletes review and recalculates aggregates (last deletion resets both columns to `0`). |

`ReviewService` recalculates `courses.rating_average` (`AVG(rating)` rounded to 2 decimals) and `courses.reviews_count` inside a transaction with row locks on every create/update/delete; client-supplied counters are never accepted.

### Course Q&A

| Method & path | Access | Behavior |
| --- | --- | --- |
| `GET /courses/{course}/questions` | Public (optional bearer token for `canEdit`/`canDelete`) | Published courses only (`404` for drafts). Paginated (newest first), returns each question's public author name, `answersCount` and ordered `answers` array (`questionId`, content, public author name, timestamps, instructor edit flags). Only public Q&A data is returned. |
| `POST /student/courses/{course}/questions` | Enrolled student (`role:student` + `CoursePolicy::askQuestion`) | Published course + enrollment required. `title` optional nullable trimmed string max 255; `content` required trimmed string max 5000. Author/course are server-set. |
| `PUT /student/questions/{question}` | Owning student only | Partial update of optional `title` and/or `content` with same validation. Other students/roles receive `403`. |
| `DELETE /student/questions/{question}` | Owning student only | Deletes question; database cascade removes its answers. |
| `GET /instructor/questions` | Instructor bearer (`role:instructor`) | Additive instructor Q&A inbox scoped to courses the instructor owns, with optional `course` (course public ID) filter and pagination; includes answers and instructor edit flags. |
| `POST /instructor/questions/{question}/answers` | Owning instructor only (`CourseQuestionPolicy::answer`) | Instructor must own the question's course (`403` otherwise). `content` required trimmed string max 5000; author/question are server-set. |
| `PUT /instructor/answers/{answer}` | Owning instructor of that answer **and** course | `content` sometimes required trimmed string max 5000. Another instructor or non-owner (`403`) cannot edit. |
| `DELETE /instructor/answers/{answer}` | Owning instructor of that answer **and** course | Deletes the answer; unauthorized roles/owners (`403`) cannot delete. |

### Certificates

| Method & path | Access | Behavior |
| --- | --- | --- |
| `GET /student/certificates` | Student bearer (`role:student`) | Ensures eligible completed enrollments have certificates issued (idempotent safety net), then returns only the signed-in student's certificates newest-first with `id`, `certificateNumber`, `verificationCode`, `studentName`, `courseId`, `courseTitle`, `instructorName`, `completionDate`, `completedAt`, `issuedAt`, `downloadUrl`, `verificationUrl`. |
| `GET /student/certificates/{certificate}` | Student owner only (`CertificatePolicy::view`) | Returns one own certificate; other students/roles receive `403`. |
| `GET /student/certificates/{certificate}/download` | Student owner only (`CertificatePolicy::download`) | Returns `application/pdf` with `Content-Disposition: attachment; filename="certificate-CERT-....pdf"` and `Cache-Control: private, no-store`. |
| `GET /certificates/verify/{verificationCode}` | Public | Looks up an issued certificate by exact verification code. Unknown/blank codes return `404` envelope with no data. Response exposes only `verified`, `certificateNumber`, `studentName`, `courseTitle`, `instructorName`, `completionDate`, `completedAt`, `issuedAt` — no internal IDs, verification code, email, enrollment, course ID or download URL. |

---

## Eligibility rules and certificate generation

- **Reviews**: only an authenticated student with an existing enrollment in a **published** course can create a review. Unauthenticated/unenrolled/other-role requests are rejected (`401`/`403`/`404`/`422` as appropriate). One review per `(user_id, course_id)` is enforced by both service check (`409`) and unique index. Only the owning student can edit/delete; anonymous and other users can only read reviews on published courses.
- **Questions/answers**: only an enrolled student can ask questions on a published course; only the question owner can edit/delete it. Only the instructor who owns the question's course can post answers; only the answer's author who also owns the course can edit/delete that answer. Cross-course and role boundaries are enforced by policies plus service-level transaction checks. Draft courses do not expose or accept Q&A.
- **Certificate issuance** (`CertificateService::issueIfEligible`): inside a transaction with row locks on the enrollment, it verifies persisted `lesson_completions` for that enrollment against **all** lessons belonging to the course. Courses with zero lessons are rejected. A certificate is created only when every required lesson is verifiably complete; the service synchronizes enrollment status/timestamp to completed if needed, then snapshots student name, course title and instructor name into immutable columns. `certificate_number` is generated as `CERT-<ULID>` with uniqueness retry; `verification_code` is 48 hex characters from `random_bytes(24)` with uniqueness retry. Duplicate prevention is guaranteed by the unique `enrollment_id` index plus the transactional existing-certificate check. When the final required lesson is completed, `LearningService` calls the issuing service immediately; `GET /student/certificates` calls the idempotent eligibility sweep as a safety net. No certificate is fabricated from client data or inferred from progress fields.
- **PDF generation**: `barryvdh/laravel-dompdf` v3.1.2 (`dompdf/dompdf` v3.1.6) renders `resources/views/certificates/pdf.blade.php` on A4 landscape using the built-in Helvetica font. The template displays “Certificate of Completion”, student name, course title, instructor name, completion date, certificate ID and verification URL. Generated PDFs are served only through the owner-authorized download endpoint.

---

## Frontend integration

- Added `src/services/communityApi.js` (reviews, Q&A, instructor answers, student certificates, PDF blob download and public verification) and `src/utils/apiError.js` for consistent validation-error messages. `apiClient.js` gained an additive `requestBlob()` method for authenticated PDF downloads; existing request methods are unchanged.
- **Course detail** (`CourseDetail.jsx`, `CourseDetail.css`, new `CourseReviews.jsx` / `CourseQuestions.jsx`): shows API `ratingAverage`/`reviewsCount` in the course header, loads real reviews and Q&A with pagination/loading/empty/error/success states, lets enrolled students submit/edit/delete their own review (1–5 rating, max 5000 content) and ask/edit/delete their own questions, and displays instructor answers. Guest/non-student/unenrolled guidance is shown instead of forms; course rating summary refreshes after review mutations. Legacy localStorage course tabs retain their preserved fallback display.
- **Student dashboard** (`StudentDashboard.jsx`, `StudentDashboard.css`): Certificates tab now lists API-issued certificates (no fabricated cards), supports viewing a certificate's detail, authenticated PDF download, and linking to public verification. Loading/error/retry/empty/success states added; existing dashboard and Orders tabs untouched.
- **Instructor dashboard** (`InstructorDashboard.jsx`, `InstructorDashboard.css`): added a Q&A tab backed by `GET /instructor/questions` scoped to owned courses, with answer creation, inline answer editing and deletion plus loading/error/empty/success states and pagination; existing Overview, My courses, Students, Earnings and New course flows preserved.
- **Public verification** (`src/Components/Certificates/CertificateVerify.jsx` + CSS, routes `/certificates/verify` and `/certificates/verify/:verificationCode` in `App.jsx`, Navbar “Verify” link): public code entry/auto-verification, loading/error/verified states and display of only public certificate fields.
- **Public Q&A page** (`src/Pages/Q&A/QandA.jsx` + CSS): replaced hardcoded mock Q&A with a published-course selector backed by the public catalog and course questions APIs, answer expansion, search across loaded questions, pagination and loading/error/empty states.

---

## Verification performed

- **Backend tests** (`php artisan test`, run in `lms-api/`): **92 passed, 1738 assertions** overall. New Phase 6 suites (`Phase6MigrationsTest`, `ReviewsTest`, `QaTest`, `CertificatesTest`) contribute **18 tests / 479 assertions** covering additive schema/indexes, review eligibility/uniqueness/ownership/validation/aggregate recalculation, Q&A permissions/course isolation/cascade/instructor inbox, certificate role gates/eligibility/foreign completion rejection/duplicate prevention/ownership, PDF generation/content, and public verification privacy/uniqueness. All pre-existing Phase 1–5 suites remain green.
- **MySQL additive verification**: `php artisan migrate` applied the five Phase 6 migrations in batch 6 (all 24 migrations now `Ran`). Post-migration inspection confirmed `categories=6`, `users=0`, `courses=0`, `enrollments=0`, `orders=0`, `payments=0`, `course_reviews=0`, `course_questions=0`, `course_answers=0`, `certificates=0`; `courses.rating_average`/`reviews_count` columns and expected unique/index names exist. No fresh/drop/truncate or destructive command was used.
- **Frontend checks**: `npm run lint` reports **no errors**, only the four pre-existing warnings (`src/Context/CourseProvider.jsx`, `src/main.jsx`, `src/App.jsx` ×2). `npm run build` succeeds with 101 modules transformed.
