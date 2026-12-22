# Phase 5 — Commerce and Payments

Phase 5 adds secure, API-backed paid-course commerce on top of the Phase 1–4 Laravel API and React app: server-priced checkout, immutable order snapshots, coupons, payment records, signed provider webhooks, student order history/cancellation, and payment-verified enrollment.

Only a clearly separated **sandbox/test payment adapter** is implemented. No live payment provider, SDK, real credentials or real charges are included. Paid enrollment is granted **only** after a verified, signed successful payment event is processed server-side. Existing free enrollment, legacy localStorage data and legacy-only flows remain intact and are not migrated or deleted.

No Phase 6 work, commits, pushes or deployments were performed for this phase.

---

## Backend schema

Six additive migrations were added to `lms-api/database/migrations/` (existing tables and data are never modified or dropped). All tables use bigint primary keys, ULID `public_id` values for routing, explicit integer-cent money columns and a 3-character uppercase ISO currency column.

| Table | Key columns | Constraints / indexes |
| --- | --- | --- |
| `coupons` | `id`, unique ULID `public_id`, unique `code`, `description`, `discount_type` (`percentage`\|`fixed`), nullable `percent_off`, nullable `amount_off_cents`, `currency` default `USD`, nullable `min_order_cents`, nullable `usage_limit`, nullable `usage_limit_per_user`, `is_active` default true, nullable `starts_at`/`expires_at`, timestamps | Unique `code`; index `(is_active, starts_at, expires_at)` |
| `orders` | `id`, unique ULID `public_id`, unique `order_reference` (`ORD-<ULID>`), `user_id` → users (restrict), nullable `course_id` → courses (null on delete), nullable `coupon_id` → coupons (null on delete), nullable `idempotency_key`, `status` default `pending`, `currency`, `subtotal_cents`, `discount_cents` default 0, `total_cents`, nullable `coupon_code`, `customer_name`, `customer_email`, nullable `fulfillment_error`, nullable `paid_at`/`failed_at`/`cancelled_at`/`fulfilled_at`, timestamps | Unique `(user_id, idempotency_key)`; indexes `(user_id, status)`, `(user_id, created_at)`, `(course_id, status)`, `(status, created_at)` |
| `order_items` | `id`, unique ULID `public_id`, `order_id` → orders (cascade), nullable `course_id` (null on delete), nullable `instructor_id` (null on delete), `course_public_id`, `course_title`, nullable `instructor_name`/`course_level`/`course_start_date`, `unit_price_cents`, `quantity` default 1, `line_total_cents`, `currency`, timestamps | Index `course_id` |
| `payments` | `id`, unique ULID `public_id`, `order_id` → orders (restrict), `user_id` → users (restrict), `provider`, nullable `provider_payment_id`, `status` default `pending`, `currency`, `amount_cents`, nullable `provider_checkout_url`, nullable `failure_message`, nullable `paid_at`/`failed_at`/`cancelled_at`, timestamps | Unique `(provider, provider_payment_id)`; indexes `(order_id, status)`, `(user_id, status)` |
| `payment_events` | `id`, unique ULID `public_id`, nullable `payment_id` (null on delete), nullable `order_id` (null on delete), `provider`, `provider_event_id`, `event_type`, `payload` longText, `signature_verified` boolean default false, nullable `processed_at`, nullable `processing_error`, timestamps | Unique `(provider, provider_event_id)` for idempotent webhook storage; indexes `(payment_id, created_at)`, `event_type` |
| `coupon_redemptions` | `id`, unique ULID `public_id`, `coupon_id` → coupons (restrict), `user_id` → users (restrict), `order_id` → orders (restrict, unique), `discount_cents`, `currency`, nullable `redeemed_at`/`released_at`, nullable `release_reason`, timestamps | Unique `order_id`; indexes `(coupon_id, released_at)`, `(user_id, coupon_id, released_at)` |

Supporting classes:

- Enums: `App\Enums\DiscountType` (`percentage`, `fixed`), `OrderStatus` (`pending`, `paid`, `failed`, `cancelled`), `PaymentStatus` (`pending`, `succeeded`, `failed`, `cancelled`), `PaymentEventType` (`payment.pending`, `payment.succeeded`, `payment.failed`, `payment.cancelled`).
- Models: `Coupon`, `Order`, `OrderItem`, `Payment`, `PaymentEvent`, `CouponRedemption`. All use `HasPublicId` and explicit `#[Fillable]` fields. Server-owned fields (amounts, currency, snapshots, provider references, timestamps, user/order ownership, public IDs) cannot be mass-assigned from requests.
- Relationships were added to existing models (`User::orders()`, `payments()`, `couponRedemptions()`; `Course::orders()`), and factories exist for tests only. No demo users, courses, coupons or payment records are seeded.

---

## Payment provider architecture

`config/commerce.php` defines the currency and payment provider configuration:

| Env variable | Purpose |
| --- | --- |
| `COMMERCE_CURRENCY` | Platform currency code (default `USD`). Stored on courses' prices (via API), orders, items, payments and redemptions. |
| `PAYMENT_PROVIDER` | `sandbox` to enable the sandbox/test adapter. Empty (default) disables paid checkout with `503`. Unsupported values are rejected the same way. |
| `PAYMENT_SANDBOX_WEBHOOK_SECRET` | Required non-empty HMAC secret for sandbox webhook signing/verification. |
| `PAYMENT_SANDBOX_WEBHOOK_TOLERANCE` | Allowed webhook timestamp skew in seconds (default `300`, minimum 1). |

`.env.example` documents these settings; `phpunit.xml` sets the sandbox provider and a test-only webhook secret for the test suite. No real provider credentials exist. For local sandbox testing, set these variables in the API process environment or local `.env` (never commit real secrets).

Provider-independent contract (`app/Payments/Contracts/PaymentProvider.php`):

- `name(): string`
- `initiate(Order $order, Payment $payment): PaymentInitiationResult` — returns a provider reference, optional hosted `checkoutUrl` and client data.
- `verifyWebhook(string $payload, ?string $signature, ?string $timestamp): bool`
- `parseWebhook(string $payload): PaymentWebhookEvent`
- `verifyPayment(Payment $payment, ?PaymentWebhookEvent $event = null): PaymentVerificationResult`

Supporting DTOs (`PaymentInitiationResult`, `PaymentVerificationResult`, `PaymentWebhookEvent`), exceptions (`PaymentProviderException`, `PaymentProviderNotConfiguredException`, `PaymentVerificationException`) and `PaymentProviderManager` (resolves the configured driver) keep provider logic isolated from order/payment state handling.

### Sandbox adapter

`App\Payments\Providers\Sandbox\SandboxPaymentProvider` is the only implemented adapter:

- `initiate()` returns a pending reference `sbx_<ULID>` and `checkoutUrl = null`. It never implies success.
- Webhook signature: `X-Payment-Signature: sha256=<hex HMAC-SHA256(secret, timestamp + "." + rawBody)>` plus `X-Payment-Timestamp: <unix seconds>`. The timestamp must be digits and within the tolerance window; comparison uses `hash_equals`.
- Webhook payload shape:

```json
{
  "id": "evt_...",
  "type": "payment.succeeded | payment.failed | payment.cancelled | payment.pending",
  "data": {
    "payment_id": "sbx_...",
    "amount_cents": 11700,
    "currency": "USD"
  }
}
```

- `verifyPayment()` requires the stored payment's provider, provider reference, amount in cents and currency to match the signed event exactly. Mismatches are rejected and recorded.

No payment provider SDK, card data, CVV, credentials or live payment rail is present. Success is never inferred from client-side state or payment initiation.

---

## Order and payment lifecycle

### Checkout (`CheckoutService`)

1. The configured payment provider is resolved before any order is created. If none is configured/unsupported, checkout fails with `503` and leaves no order behind.
2. Inside a database transaction, the student user row, course row, existing idempotent order, existing enrollment, pending order and coupon row are locked (`lockForUpdate`).
3. Course must exist and be published (`404` otherwise). Free courses are rejected with `422` — use free enrollment.
4. If an order already exists for `(user_id, idempotency_key)`:
   - same course and same coupon → returns the existing order/payment with `200` and `"Checkout already processed."`;
   - different course or coupon → `409`.
5. Already enrolled or an existing pending order for the same course → `409`.
6. Prices, discounts and totals are calculated only on the server from the published course price and active coupon. Any client-supplied price/total/status fields are ignored by `CheckoutRequest`.
7. The order, an immutable `order_items` snapshot (course title, course public ID, instructor name, level, start date, unit price, quantity, line total, currency) and coupon reservation are created atomically.
8. A pending `payments` row is created and, after the transaction, provider initiation stores `provider_payment_id` / optional hosted URL. If initiation throws, the order and payment are marked failed and the coupon is released with reason `payment_initiation_failed` before returning `502`.

### Webhook processing (`PaymentService`)

`POST /api/v1/payments/webhooks/{provider}` is public (provider-to-provider):

1. The provider must be configured; otherwise `503`.
2. Missing/invalid signature, malformed timestamp or out-of-window timestamp → `401 Invalid webhook signature.` and **no event is stored**.
3. A verified request is parsed into a supported event; malformed JSON, unsupported event types or invalid fields → `400 Invalid webhook payload.` and no event is stored.
4. `payment_events` is inserted with `insertOrIgnore` on unique `(provider, provider_event_id)` inside a transaction, then the payment and order rows are locked. Duplicate delivery of an already stored event returns `200` with `{ "received": true, "duplicate": true, "processed": <previous processing succeeded> }` without side effects.
5. The provider verifies the stored payment reference, amount and currency against the event. Mismatches or unsupported state transitions mark the event with `processing_error` and `processed_at`, change no payment/order state, and return `200` with `{ "received": true, "duplicate": false, "processed": false }`.
6. State changes:

| Verified event | Payment | Order | Fulfillment / Coupon |
| --- | --- | --- | --- |
| `payment.succeeded` (from pending) | `succeeded`, `paid_at` set | `paid`, `paid_at` set | Creates (or keeps existing) enrollment once via `EnrollmentService::enrollForPaidOrder()`; sets `fulfilled_at` on success or `fulfillment_error` if the course is unavailable. |
| `payment.failed` (from pending) | `failed`, `failed_at` set, `failure_message` set | `failed`, `failed_at` set | No enrollment. Coupon redemption released with `payment_failed`. |
| `payment.cancelled` (from pending) | `cancelled`, `cancelled_at` set | `cancelled`, `cancelled_at` set | No enrollment. Coupon redemption released with `payment_cancelled`. |
| `payment.pending` | unchanged | unchanged | Event recorded only. |
| Conflicting late event (e.g. success for cancelled/failed payment or failure for paid payment) | unchanged | unchanged | Event recorded with error; never grants access. |

A duplicate `payment.succeeded` delivery never creates a second enrollment; the unique `(user_id, course_id)` enrollment constraint and transactional lookup are both safeguards. Enrollment is created only after the payment and order are marked succeeded/paid in the same transaction flow.

### Student cancellation (`OrderService`)

- Only the owning student can cancel; others receive `403`.
- Pending orders become `cancelled` (`cancelled_at` set), pending payments become cancelled and the coupon redemption is released with `order_cancelled`.
- Cancelling an already cancelled order returns it unchanged (`200`, idempotent).
- Paid orders (`409 "Paid orders cannot be cancelled."`) and failed orders (`409`) cannot be cancelled.

---

## Coupon rules

`CouponService` normalizes codes with `trim()` + uppercase and evaluates coupons on the server inside checkout/validation transactions:

- Discount configuration: `percentage` requires `percent_off` 1–100 and no fixed amount; `fixed` requires `amount_off_cents > 0` and no percentage.
- Coupon must be active, started (`starts_at` null or in the past), unexpired (`expires_at` null or in the future), and match the platform currency.
- Minimum order: subtotal must be at least `min_order_cents` when set.
- Global usage limit counts unreleased redemptions (`released_at IS NULL`); per-user limit counts unreleased redemptions for that user. Coupon rows are locked during checkout so limits cannot be exceeded concurrently.
- Calculation: percentage discount is `intdiv(subtotal_cents * percent_off, 100)`; fixed discount is `min(amount_off_cents, subtotal_cents)`.
- Coupons that would reduce the total to zero or less are rejected with `422` (`"This coupon cannot reduce the order total to zero."`).
- Reservation creates a `coupon_redemptions` row at checkout. The record is never deleted; on cancellation/failure it is marked with `released_at` and a `release_reason` (`order_cancelled`, `payment_failed`, `payment_cancelled`, `payment_initiation_failed`), which releases usage and per-user quota.
- The preview endpoint validates a coupon and returns computed totals without creating an order or reserving usage.

There is no coupon administration API or UI; coupons must be provisioned operationally/directly in the database in this phase.

---

## API endpoints

All endpoints use the standard `{ "success": bool, "message": string, "data": ... }` envelope. `CourseResource` now includes an additive `currency` field; existing catalog fields are unchanged.

| Method | Endpoint | Access | Notes |
| --- | --- | --- | --- |
| `POST` | `/api/v1/checkout` | Student | Body: `course_id` (published course ULID), optional `coupon_code`, optional `idempotency_key` (alphanumeric `_.:-`, max 64). `201` new order with items/payments; `200` idempotent replay; `409` duplicate pending/already enrolled/key reuse; `422` free course/invalid coupon/validation; `404` unknown/draft course; `503` no provider configured; `502` provider failure. |
| `POST` | `/api/v1/student/coupons/validate` | Student | Additive preview endpoint. Body: `course_id`, `coupon_code`. Returns `{ course, currency, subtotalCents, discountCents, totalCents, coupon }` without reserving usage. `422` for invalid/expired/inactive/future/currency/minimum/usage-limit/zero-total rules. |
| `GET` | `/api/v1/student/orders` | Student | Lists only the authenticated student's orders, newest first, with items, payments and coupon summary. Supports `status`, `per_page` (1–50), `page`; returns `{ items, pagination }`. |
| `GET` | `/api/v1/student/orders/{order}` | Student (owner) | ULID route key; `403` for another student's order, `404` unknown. |
| `POST` | `/api/v1/student/orders/{order}/cancel` | Student (owner) | Cancels a pending order; `403` for other students; `409` for paid/failed; idempotent for cancelled. |
| `POST` | `/api/v1/payments/webhooks/{provider}` | Public, signature-verified | Requires `X-Payment-Signature` and `X-Payment-Timestamp`. `401` invalid signature; `400` malformed/unsupported signed payload; `200` `{ received, duplicate, processed }`; `503` provider not configured. |

```bash
# Backend (from lms-api/)
php artisan migrate --force
PAYMENT_PROVIDER=sandbox \
PAYMENT_SANDBOX_WEBHOOK_SECRET=replace-with-a-long-random-local-test-secret \
COMMERCE_CURRENCY=USD \
php artisan serve --host=127.0.0.1 --port=8000
```

The sandbox has no hosted checkout page. A checkout returns a pending order/payment; it transitions only when a correctly signed webhook is posted to `/api/v1/payments/webhooks/sandbox`. Signing example (server-side only, never in the browser):

```bash
timestamp=$(date +%s)
signature=$(printf '%s.%s' "$timestamp" "$payload" | openssl dgst -sha256 -hmac "$PAYMENT_SANDBOX_WEBHOOK_SECRET" | sed 's/^.* //')
curl -X POST http://127.0.0.1:8000/api/v1/payments/webhooks/sandbox \
  -H "Content-Type: application/json" \
  -H "X-Payment-Signature: sha256=$signature" \
  -H "X-Payment-Timestamp: $timestamp" \
  --data "$payload"
```

---

## Enrollment integration

- `EnrollmentService::enroll()` still handles published **free** courses only and is unchanged for the existing enrollment endpoint.
- Direct paid enrollment via `POST /api/v1/courses/{course}/enroll` remains rejected with `422` and a message beginning `Paid course enrollment is not available yet.` — paid access goes through checkout and verified payment.
- `EnrollmentService::enrollForPaidOrder(Order $order)` creates the enrollment transactionally after verified success, or returns the existing enrollment if one already exists. Failures, cancellations, pending states, invalid signatures and mismatched webhook verifications never call it.
- Existing dashboard, learning content/progress, notes and discussions endpoints then work for the paid enrollment exactly like a free one.

---

## Frontend integration

No new routes were required; existing layout/CSS patterns were preserved with additive styles. The browser still stores only the bearer token in `sessionStorage` (`lms.auth.token`). No card numbers, CVV or payment credentials are collected, sent or stored by the checkout UI, and no client-side fake success is produced.

- `src/services/commerceApi.js`: wraps the new endpoints through the shared `apiClient` with `Authorization: Bearer <token>`: `validateCoupon`, `checkout`, `listOrders`, `getOrder`, `cancelOrder`.
- `src/utils/money.js`: `formatMoney(cents, currency)` and `formatDateTime(value)` for consistent server-currency display.
- **Checkout** (`src/Components/Checkout/Checkout.jsx` + additively extended `Checkout.css`):
  - For API courses opened via `/checkout?course=<publicId>`, loads the published course from `GET /courses/{course}` and displays title, subtotal, coupon input, server-calculated discount and final total.
  - Applying a coupon calls the preview endpoint; removing it clears the preview; checkout is blocked until a typed coupon is applied or removed.
  - "Continue to payment" calls `POST /checkout` with a per-attempt UUID idempotency key and shows the server order reference, amount, status panel (pending/paid/failed/cancelled) and payment provider/status/failure message.
  - Pending orders can be refreshed via `GET /student/orders/{order}` or cancelled via `POST /student/orders/{order}/cancel`. In the sandbox, the pending panel explains that no live charge is made and the order remains pending until a verified signed webhook is processed; it never claims payment succeeded.
  - Paid orders show "Start learning" linking to `/courseplayer?course=<courseId>`; failed/cancelled orders offer "Try checkout again" with a fresh idempotency key.
  - Free API courses show a free summary that directs back to the course page (free enrollment remains on the course detail page).
  - Legacy browser-catalog fallback is preserved: legacy free courses still enroll through the existing `CourseContext.enrollStudent` flow; legacy paid courses are clearly marked as not purchasable through secure checkout (no payment taken, no fake confirmation).
- **Course detail** (`src/Components/CourseDetail/CourseDetail.jsx`): paid API courses now show a "Buy now" link to `/checkout?course=<publicId>` and note that access is granted after payment verification. Free enrollment, enrolled/"Go to course" and completed states are unchanged. Price display uses the server currency.
- **Catalog list** (`src/Components/CoursesList/CoursesList.jsx`): course card prices use `formatMoney(item.priceCents, item.currency)`.
- **Student dashboard** (`src/Components/StudentDashboard/StudentDashboard.jsx` + additively extended `StudentDashboard.css`): a new **Orders** sidebar tab (`/student?tab=orders`) lists the student's own orders with loading/error/retry/empty and pagination states. Order cards show reference, creation time, course item snapshot, subtotal, coupon discount/code, final total, payment status/provider/failure message, timestamp messages and actions: refresh status, cancel pending orders, and "Go to course" for paid orders. Order details are shown inline and refreshed via `GET /student/orders/{order}`.
- Legacy localStorage keys/data, `CourseContext`, `LegacyCoursePlayer.jsx` and legacy quiz/assignment/demo flows are untouched and never auto-migrated by Phase 5.

---

## Verification (actual results)

All Phase 5 work was verified locally. Nothing was committed, pushed, deployed, dropped, truncated or reset.

### Backend tests

```bash
php artisan test
```

Result: **74 passed, 1259 assertions** (Phase 1–4 baseline: 61 passed, 780 assertions). Phase 5 coverage:

- `tests/Feature/Api/CommerceTest.php` (12 tests): priority of server-side pricing and immutable order items; auth/role/published-course blocking; duplicate checkout prevention and idempotency key replay/reuse; percentage and fixed coupons; invalid/expired/inactive/future/currency/minimum coupon rollback; global and per-user usage limits plus release on cancellation; owner-only order listing/show/cancel rules; invalid/malformed webhook rejection before event storage; verified success webhook creating exactly one enrollment and duplicate-webhook idempotency; failed/cancelled webhooks creating no enrollment and releasing coupons; amount/currency/reference verification mismatches recorded without state changes; unconfigured provider `503`; additive Phase 5 table columns.
- `tests/Feature/Phase5MigrationsTest.php`: Phase 5 tables/columns/unique constraints exist while earlier tables remain intact.
- Existing Phase 1–4 tests continue to pass (`EnrollmentTest` paid-course `422` remains satisfied by the `Paid course enrollment is not available yet.` message).

### PHP syntax and routes

- `php -l` passed across `app/`, `database/`, `config/`, `routes/` and `bootstrap/`.
- `php artisan route:list` confirms `/api/v1/checkout`, `/api/v1/student/coupons/validate`, `/api/v1/student/orders` endpoints and `/api/v1/payments/webhooks/{provider}`.

### Local MySQL migrations

- `php artisan migrate --force` applied the six Phase 5 migrations to local MySQL `lms_db` as batch 5.
- `php artisan migrate:status`: all 19 migrations report `Ran` (Phases 1–5).
- Targeted `information_schema` queries verified the six new tables, integer/char columns, foreign keys, unique indexes (coupons code, orders public ID/reference/`(user_id, idempotency_key)`, order_items public ID, payments public ID/`(provider, provider_payment_id)`, payment_events public ID/`(provider, provider_event_id)`, coupon_redemptions public ID/order_id) and helper indexes.
- No `migrate:fresh`, drop, truncate or reset was run.

### Live HTTP smoke (sandbox provider)

Ran `php artisan serve` with process-environment overrides `PAYMENT_PROVIDER=sandbox`, `PAYMENT_SANDBOX_WEBHOOK_SECRET=<temporary local test value>`, `COMMERCE_CURRENCY=USD` (local `.env` untouched; no real secret written to the repo). A temporary 10% coupon with minimum order, usage limits and per-user limit was created directly in the local DB for the smoke.

Result: **63 HTTP checks passed, 0 failed**, covering:

- health; temporary instructor/student registration; published paid courses ($129.99, $99.50, $59.00, $20.00) and a free course;
- coupon preview with case-insensitive code (12999 − 1299 = 11700), minimum-purchase rule `422`, and per-user usage-limit enforcement while two reservations were active;
- checkout `201` pending order with server totals even when client sent `price_cents`/`total_cents`/`status`, pending sandbox payment with `sbx_` reference and no checkout URL, immutable item snapshot; idempotent replay `200` same order; key reuse `409`; second pending order `409`; direct paid enrollment `422`; pending order content access `403`; other-student show/cancel `403` and empty order list; guest `401`; instructor checkout/orders `403`;
- webhook without signature headers `401`; invalid signature `401` with order unchanged; signed event with mismatched amount recorded but not processed (order stays pending, no enrollment); verified signed `payment.succeeded` processed → order paid + fulfilled, payment succeeded, enrollment active and content accessible; duplicate success webhook returned `duplicate: true`, `processed: true` with exactly one enrollment; conflicting late failure recorded unprocessed and paid order unchanged; paid order cancellation `409`;
- second course checkout with coupon (9950 − 995 = 8955), signed failure webhook processed → order/payment failed, no content access, failed order cancellation `409`; coupon released and reusable; third course checkout (5900 − 590 = 5310) then student cancel `200` → order/payment cancelled, repeated cancel `200`, late signed success not processed, no content access;
- order history pagination (3 orders), status filter (`paid` → 1), student dashboard reflects verified paid enrollment; free course checkout `422`; free enrollment `201`, duplicate `409`, content access `200`.

Post-smoke DB verification matched expectations: orders `paid`/`failed`/`cancelled` with correct subtotal/discount/total/currency; payments `succeeded`/`failed`/`cancelled` with correct amounts; 5 stored events (invalid-signature/unsigned events absent, duplicates not duplicated, mismatches/late conflicts with processing errors); coupon redemptions: paid active, failed released `payment_failed`, cancelled released `order_cancelled`; enrollments only for the paid course and the free course.

Cleanup removed only marker-identified temporary records (`payment_events`, `coupon_redemptions`, `payments`, `order_items`, `orders`, `enrollments`, tokens, lessons/modules, courses, users, coupon). Final local MySQL counts: `users=0`, `categories=6`, `courses=0`, `course_modules=0`, `lessons=0`, `enrollments=0`, `coupons=0`, `orders=0`, `order_items=0`, `payments=0`, `payment_events=0`, `coupon_redemptions=0`, `personal_access_tokens=0`.

### Frontend checks

- `npm run lint`: exit 0 with only the same 4 pre-existing warnings in untouched files (`src/App.jsx` ×2, `src/main.jsx`, `src/Context/CourseProvider.jsx`). No new warnings/errors.
- `npm run build`: production build succeeded (`vite build`, 95 modules transformed vs. 93 before Phase 5).

---

## Limitations / out of scope

- Only the sandbox/test payment adapter exists. There is no live payment provider, SDK, hosted checkout page, webhook retry queue or real payment credentials. Enabling live payments requires implementing and configuring a real `PaymentProvider` adapter; until then paid checkout stays unavailable unless `PAYMENT_PROVIDER=sandbox` is explicitly set for testing.
- Sandbox orders only complete via correctly signed server-side webhook events; there is no client-side or fake completion path. The frontend intentionally shows the sandbox as pending until that happens.
- No coupon management API/UI, refunds, partial refunds, invoices, tax, multi-item carts, subscriptions or admin order management screens are included.
- Legacy localStorage data (including legacy checkout/demo data) is preserved untouched and not migrated; legacy paid browser-only courses cannot be purchased through the secure checkout flow.
- No users, courses, coupons, orders, payments or credentials are seeded; no commits, pushes or deployments were made.
