# Phase 8 — Notifications & Communication

Phase 8 adds persistent **in-app notifications** and optional email notifications on top of the completed Phases 1–7 LMS API and React app. Notifications are stored in MySQL through Laravel's notification pipeline, exposed through an authenticated API scoped strictly to the signed-in account, and surfaced in the navbar and a dedicated notifications page. Existing tables, rows, endpoints, roles and earlier flows are unchanged; no data is migrated, seeded or reset, and no commit, push or deployment was performed.

---

## Backend schema

One additive migration was added to `lms-api/database/migrations/`:

| Migration | Table | Key columns and constraints |
| --- | --- | --- |
| `2026_12_20_120000_create_notifications_table` | `notifications` (new) | UUID primary key `id`; `type`; `notifiable_type`/`notifiable_id` (`morphs`, with the standard Laravel morphs index `notifications_notifiable_type_notifiable_id_index`); JSON `data` stored as `text`; nullable `read_at` timestamp(6); `created_at`/`updated_at` timestamp(6); composite index `notifications_notifiable_read_created_idx` on `(notifiable_type, notifiable_id, read_at, created_at)`. |

Supporting backend classes:

- **Model**: `App\Models\Notification` extends Laravel's `DatabaseNotification`. It keeps the standard Laravel notifications shape (UUID key, morphs, JSON `data`, nullable `read_at`) and uses `$dateFormat = 'Y-m-d H:i:s.u'` so notifications created within the same second keep a stable newest-first order. `User` keeps Laravel's `Notifiable` trait and overrides its `notifications()`, `readNotifications()` and `unreadNotifications()` relations to use `App\Models\Notification`.
- **Base notification**: `App\Notifications\LmsNotification` extends Laravel's `Notification`. Every concrete notification defines `eventName()`, a stable `dedupeKey()`, a structured `payload()` (category, title, message, optional action label, internal action URL and metadata) and `shouldSendMail()`. `toDatabase()` stores the safe payload; `toMail()` builds a `MailMessage` whose action link prefixes `config('notifications.frontend_url')` to the internal action path.
- **Concrete notifications (12)**: `EnrollmentConfirmedNotification`, `PaymentSucceededNotification`, `PaymentFailedNotification`, `PaymentCancelledNotification`, `OrderCancelledNotification`, `CoursePublishedNotification`, `CourseUnpublishedNotification`, `CourseModeratedNotification`, `NewCourseQuestionNotification`, `InstructorAnswerNotification`, `CertificateIssuedNotification`, `AccountStatusChangedNotification`.
- **Dispatch service**: `App\Services\NotificationService` stores the in-app notification immediately through Laravel's `database` channel (`notifyNow`). Before writing, it sets the notification's UUID primary key to a deterministic UUIDv5 of `lms:notification:{dedupeKey}`. An existing row or a primary-key collision from a concurrent retry returns `false` instead of inserting a duplicate. Email failure never removes or blocks the in-app record.
- **Destinations**: `App\Support\NotificationDestinations` builds server-owned destination paths only. `NotificationResource` additionally rejects any non-internal URL (anything not starting with a single `/`), so external or protocol-relative links can never be emitted.

### Notification events and duplicate prevention

| Event | Recipient | Trigger / source | Dedupe basis |
| --- | --- | --- | --- |
| `enrollment.confirmed` | Student | Free enrollment (`EnrollmentService::enroll`) or first paid enrollment created by a verified `payment.succeeded` webhook | Enrollment record ID |
| `payment.succeeded` | Student | Verified `payment.succeeded` webhook (`PaymentService`) | Payment record ID (one success notification per payment) |
| `payment.failed` | Student | Verified `payment.failed`/payment failure webhook, or checkout initiation failure (`CheckoutService::failInitiation`) | Payment record ID |
| `payment.cancelled` | Student | Verified `payment.cancelled` webhook | Payment record ID |
| `order.cancelled` | Student | Pending order cancellation (`OrderService::cancel`); repeated cancellation of an already-cancelled order writes nothing | Order record ID |
| `course.published` | Owning instructor | Instructor publish or admin status change from draft to published (`CourseService`) | Transition token (only on an actual non-published → published transition) |
| `course.unpublished` | Owning instructor | Instructor unpublish or admin status change from published to draft (only after a real transition) | Transition token |
| `course.moderated` | Owning instructor | Admin moderation (`CourseService::updateCourse` with `moderated = true`) only when moderated fields actually changed | Transition token |
| `question.created` | Owning instructor | New student question on a course (`QaService`) | Question record ID |
| `answer.created` | Student who asked | Instructor answer to a student's question (`QaService`; not sent when the asker is the answering instructor) | Answer record ID |
| `certificate.issued` | Student | Newly issued certificate (`CertificateService`; repeat eligibility sweeps do not create duplicates) | Certificate record ID |
| `account.status_changed` | Target account | Admin account deactivation/activation only when the status actually changes (`AdminUserService`) | Transition token with the resulting status |

Commerce and lifecycle hooks sit inside the existing transactions/locks, so a failed business operation stores no notification and a retried webhook, duplicate checkout replay, repeated cancel request or repeated certificate sweep is idempotent for both the domain data and the notification rows. `NotificationEventsTest` verifies both in-app storage and duplicate prevention for these retries.

---

## API endpoints

All notification routes are under `/api/v1/notifications` inside `auth:sanctum` + `account.active` (available to every active authenticated role, strictly for the caller's own notifications) and use the standard `{ success, message, data }` envelope.

| Method & path | Policy | Behavior |
| --- | --- | --- |
| `GET /notifications` | `NotificationPolicy::viewAny` | Paginated own notifications, ordered newest first with a stable ID tie-break. Query params: `filter` (`all` default, `unread`, `read`), `per_page` (1–50, default 15) and `page`. Data contains `items`, `pagination` (`currentPage`, `lastPage`, `perPage`, `total`, etc.) and the caller's `unreadCount`. |
| `GET /notifications/unread-count` | `NotificationPolicy::viewAny` | Returns `{ unreadCount }` for the authenticated account only. |
| `POST /notifications/{notification}/read` | `NotificationPolicy::markRead` | Marks one own notification as read; idempotent when already read. Returns the updated notification resource, including `read` and `readAt`. |
| `POST /notifications/read-all` | `NotificationPolicy::markAllRead` | Marks all unread own notifications as read in one update and returns `{ updatedCount, unreadCount: 0 }`. |
| `DELETE /notifications/{notification}` | `NotificationPolicy::delete` | Deletes one own notification; returns `data: null`. |

`NotificationResource` returns only `id`, `event`, `category`, `title`, `message`, `actionLabel`, `actionUrl`, `metadata`, `read`, `readAt` and `createdAt`. The policy requires both the notification's `notifiable_id` to match the signed-in user and its morph type to be the user morph class; accessing, marking or deleting another user's notification returns `403`, and unauthenticated requests return `401`. Feature tests cover ownership isolation and safe URL filtering.

---

## Frontend integration

- **Service**: `src/services/notificationApi.js` wraps the shared `apiClient` with bearer headers for list, unread count, mark read, mark all read and delete, and exposes a `lms:notifications-changed` browser event plus an internal-URL safety check.
- **Navbar bell**: `src/Components/Navbar/NotificationBell.jsx` is rendered in `Navbar` for signed-in users, with matching styles appended to `Navbar.css`. It polls the unread count every 30 seconds and refreshes on the change event. It displays a badge (capped at `99+`), opens a responsive recent-notifications dropdown (latest 6) with loading/empty/error states, unread indicators, per-item mark-read, mark-all-read, click-to-mark-read-and-navigate for safe internal destinations, a "View all notifications" link to `/notifications`, and closes on outside click or `Escape`. On small screens the panel becomes a fixed overlay within the viewport.
- **Notifications page**: `/notifications` is registered in `src/App.jsx` behind `RequireAuth` (any signed-in role) and implemented in `src/Components/Notifications/Notifications.jsx` + `Notifications.css`. It provides `All`/`Unread`/`Read` filters, server pagination (10 per page) synced to `?filter=&page=`, read/unread indicators, category labels, formatted timestamps, mark-read, mark-all-read, delete (stepping back when deleting the last item on a later page), loading/empty/error states with retry, action feedback messages and destination navigation that marks unread notifications read first.
- **Dashboard deep links**: destination links open existing screens with the appropriate tab selected:
  - `/courseplayer?course={courseId}` (enrollment)
  - `/courses/{courseId}?tab=qa` (student question, instructor answer)
  - `/instructor/courses/{courseId}/edit` (course moderation/publish where applicable)
  - `/student?tab=orders` (payment and order notifications)
  - `/student?tab=certificates` (certificate issuance)
  - `/instructor?tab=qa` (new course questions)
  - `/student`, `/instructor`, `/admin` (account/dashboard fallbacks)
  `StudentDashboard`, `InstructorDashboard` and `CourseDetail` now initialize and update their active tab from `?tab=` and keep the query string in sync when tabs are clicked. Existing tab behavior is unchanged.

---

## Optional email notifications

Email is **opt-in and best-effort**, using Laravel's `mail` channel and optional queue job `App\Jobs\SendNotificationEmail`. In-app persistence never depends on email configuration.

- Default configuration: `NOTIFICATIONS_EMAIL_ENABLED=false`, `NOTIFICATIONS_EMAIL_QUEUE=false` in `lms-api/config/notifications.php`. With the defaults no email channel is attached and nothing is claimed as sent.
- `NotificationService::emailConfigured()` requires `notifications.email.enabled` to be true **and** a real mail transport: the default `log`, `array` and `null` mailers are treated as unconfigured, the from-address must be non-empty, and `smtp` additionally requires a non-empty host. A transport like SMTP or another configured Laravel mailer with credentials can receive mail; the repository has no SMTP credentials and no live delivery is asserted.
- When email is configured and `shouldSendMail()` is true for a recipient, the notification includes the `mail` channel. When `notifications.email.queue` is true, the database record is written synchronously and `SendNotificationEmail` is dispatched on Laravel's queue (so `QUEUE_CONNECTION=database` must be processed by a worker); the queued job itself re-checks configuration and recipient email before sending.
- `NotificationEmailTest` verifies the default disabled behavior, unconfigured transports (log/missing host/blank from address), configured mail channel content and action URL, queued job dispatch, and unconfigured no-op behavior using `Notification::fake()`/`Queue::fake()` rather than real SMTP.

---

## Verification performed

- **Backend tests** (`php artisan test`, run from `lms-api/`): **137 passed, 2528 assertions**. The Phase 8 suites are `Phase8MigrationsTest`, `NotificationApiTest`, `NotificationEventsTest` and `NotificationEmailTest`, contributing **24 tests / 412 assertions** covering the additive migration/schema, API auth/roles/ownership, listing filters/pagination/newest-first ordering, unread counts, read/read-all idempotency, deletion, safe internal URLs, every event trigger (free enrollment, payment webhook success/failure/cancellation including replay and fresh-ID retries, order cancellation retries, checkout initiation failure, Q&A and answers, certificate issuance idempotency, instructor publish/unpublish including republish and failed publication, admin moderation only on real changes, admin account status transitions only on actual changes), service-level UUID dedupe, and configured/unconfigured/queued email behavior. All Phase 1–7 suites remain green.
- **MySQL additive verification**: `php artisan migrate --force` applied `2026_12_20_120000_create_notifications_table` in **batch 8**; `migrate:status` shows all 26 migrations `Ran`. Post-migration inspection confirmed `notifications.id char(36) NOT NULL PRIMARY KEY`, `notifiable_type varchar(255)`, `notifiable_id bigint unsigned`, `data text`, nullable `read_at/created_at/updated_at timestamp(6)`, index `notifications_notifiable_read_created_idx(notifiable_type,notifiable_id,read_at,created_at)` and the standard Laravel morphs index. Existing clean local data is unchanged: `categories=6`, and `users`, `courses`, `enrollments`, `orders`, `payments`, `course_questions`, `course_answers`, `course_reviews`, `certificates`, `notifications` and `personal_access_tokens` are all `0`; no reset/truncate/seed was used.
- **Frontend checks**: `npm run lint` reports **no errors**, only the four pre-existing warnings (`src/main.jsx` unused `UserProvider`, `src/App.jsx` unused `Navbar`/`CoursesList`, `src/Context/CourseProvider.jsx` exhaustive-deps). `npm run build` succeeds (113 modules transformed). There is no frontend unit-test framework in this repository, so frontend verification is lint/build plus the backend API contract tests.
- **Limitations**: no live SMTP provider or credentials exist, so real email delivery is unverified by design and email remains optional/off by default. The notification bell refreshes through 30-second polling plus local change events rather than websockets; no broadcast driver is added. The sandbox payment provider remains the only payment adapter.

---

## Key files

- Backend: `lms-api/database/migrations/2026_12_20_120000_create_notifications_table.php`, `app/Models/Notification.php`, `app/Models/User.php`, `app/Support/NotificationDestinations.php`, `config/notifications.php`, `app/Services/NotificationService.php`, `app/Jobs/SendNotificationEmail.php`, `app/Notifications/*`, `app/Http/Requests/Notifications/ListNotificationsRequest.php`, `app/Http/Resources/NotificationResource.php`, `app/Policies/NotificationPolicy.php`, `app/Http/Controllers/Api/V1/NotificationController.php`, `routes/api.php`.
- Backend hooks: `EnrollmentService`, `PaymentService`, `CheckoutService`, `OrderService`, `CourseService` (including admin moderation via `AdminCourseController::update`), `QaService`, `CertificateService`, `AdminUserService`.
- Backend tests: `tests/Feature/Phase8MigrationsTest.php`, `tests/Feature/Api/NotificationApiTest.php`, `tests/Feature/Api/NotificationEventsTest.php`, `tests/Feature/Api/NotificationEmailTest.php`.
- Frontend: `src/services/notificationApi.js`, `src/Components/Navbar/NotificationBell.jsx`, `src/Components/Navbar/Navbar.jsx`, `src/Components/Navbar/Navbar.css`, `src/Components/Notifications/Notifications.jsx`, `src/Components/Notifications/Notifications.css`, `src/App.jsx`, `src/Components/StudentDashboard/StudentDashboard.jsx`, `src/Components/InstructorDashboard/InstructorDashboard.jsx`, `src/Components/CourseDetail/CourseDetail.jsx`, `src/Components/RequireAuth/RequireAuth.jsx`.
