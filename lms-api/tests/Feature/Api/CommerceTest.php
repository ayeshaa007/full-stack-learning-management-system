<?php

namespace Tests\Feature\Api;

use App\Enums\DiscountType;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CommerceTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'testing-sandbox-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'commerce.currency' => 'USD',
            'commerce.payment_provider' => 'sandbox',
            'commerce.providers.sandbox.webhook_secret' => self::WEBHOOK_SECRET,
            'commerce.providers.sandbox.webhook_tolerance' => 300,
        ]);
    }

    private function withUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test-token')->plainTextToken);
    }

    private function paidCourse(User $instructor, int $priceCents = 4999, array $attributes = []): Course
    {
        return Course::factory()->published()->for($instructor, 'instructor')->create(array_merge([
            'title' => 'Paid Course',
            'price_cents' => $priceCents,
            'level' => 'Intermediate',
            'start_date' => '2027-01-15',
        ], $attributes));
    }

    private function checkout(User $student, array $payload): TestResponse
    {
        return $this->withUser($student)->postJson('/api/v1/checkout', $payload);
    }

    private function eventPayload(
        string $eventId,
        string $type,
        Payment $payment,
        ?int $amountCents = null,
        ?string $currency = null,
        ?string $providerPaymentId = null,
    ): array {
        return [
            'id' => $eventId,
            'type' => $type,
            'data' => [
                'payment_id' => $providerPaymentId ?? $payment->provider_payment_id,
                'amount_cents' => $amountCents ?? (int) $payment->amount_cents,
                'currency' => $currency ?? (string) $payment->currency,
            ],
        ];
    }

    private function signPayload(string $body, int $timestamp, string $secret = self::WEBHOOK_SECRET): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    private function deliverRawWebhook(
        string $body,
        ?string $signature = null,
        ?string $timestamp = null,
        string $provider = 'sandbox',
    ): TestResponse {
        $server = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ];

        if ($signature !== null) {
            $server['HTTP_X_PAYMENT_SIGNATURE'] = $signature;
        }

        if ($timestamp !== null) {
            $server['HTTP_X_PAYMENT_TIMESTAMP'] = $timestamp;
        }

        return $this->call(
            'POST',
            '/api/v1/payments/webhooks/'.$provider,
            [],
            [],
            [],
            $server,
            $body,
        );
    }

    private function deliverWebhook(array $payload, ?int $timestamp = null, ?string $secret = self::WEBHOOK_SECRET): TestResponse
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $ts = $timestamp ?? now()->timestamp;
        $signature = $this->signPayload($body, $ts, $secret ?? self::WEBHOOK_SECRET);

        return $this->deliverRawWebhook($body, $signature, (string) $ts);
    }

    private function paymentFromCheckout(TestResponse $response): Payment
    {
        $paymentPublicId = $response->json('data.payments.0.id');
        $this->assertIsString($paymentPublicId);

        return Payment::query()->where('public_id', $paymentPublicId)->firstOrFail();
    }

    public function test_checkout_creates_pending_order_with_server_side_pricing_and_immutable_snapshots(): void
    {
        $instructor = User::factory()->instructor()->create(['name' => 'Instructor One']);
        $student = User::factory()->student()->create(['name' => 'Student Buyer', 'email' => 'buyer@example.test']);
        $otherStudent = User::factory()->student()->create();
        $course = $this->paidCourse($instructor, 4999, [
            'title' => 'Original Paid Title',
            'level' => 'Advanced',
            'start_date' => '2027-02-20',
        ]);
        $freeCourse = Course::factory()->published()->free()->for($instructor, 'instructor')->create();

        $response = $this->checkout($student, [
            'course_id' => $course->public_id,
            'idempotency_key' => 'checkout-key-1',
            // Client-side manipulation attempts must be ignored.
            'price_cents' => 1,
            'subtotal_cents' => 1,
            'discount_cents' => 4998,
            'total_cents' => 1,
            'currency' => 'EUR',
            'status' => 'paid',
            'user_id' => $otherStudent->id,
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Checkout initiated successfully.')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.subtotalCents', 4999)
            ->assertJsonPath('data.discountCents', 0)
            ->assertJsonPath('data.totalCents', 4999)
            ->assertJsonPath('data.couponCode', null)
            ->assertJsonPath('data.customerName', 'Student Buyer')
            ->assertJsonPath('data.customerEmail', 'buyer@example.test')
            ->assertJsonPath('data.items.0.courseId', $course->public_id)
            ->assertJsonPath('data.items.0.courseTitle', 'Original Paid Title')
            ->assertJsonPath('data.items.0.instructorName', 'Instructor One')
            ->assertJsonPath('data.items.0.courseLevel', 'Advanced')
            ->assertJsonPath('data.items.0.courseStartDate', '2027-02-20')
            ->assertJsonPath('data.items.0.unitPriceCents', 4999)
            ->assertJsonPath('data.items.0.quantity', 1)
            ->assertJsonPath('data.items.0.lineTotalCents', 4999)
            ->assertJsonPath('data.items.0.currency', 'USD')
            ->assertJsonPath('data.payments.0.provider', 'sandbox')
            ->assertJsonPath('data.payments.0.status', 'pending')
            ->assertJsonPath('data.payments.0.amountCents', 4999)
            ->assertJsonPath('data.payments.0.currency', 'USD');

        $orderId = $response->json('data.id');
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $orderId);
        $this->assertStringStartsWith('sbx_', (string) $response->json('data.payments.0.providerPaymentId'));

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('payment_events', 0);
        $this->assertDatabaseCount('enrollments', 0);

        $this->assertDatabaseHas('orders', [
            'public_id' => $orderId,
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'pending',
            'currency' => 'USD',
            'subtotal_cents' => 4999,
            'discount_cents' => 0,
            'total_cents' => 4999,
        ]);

        // The order snapshot must not change when the live course is edited.
        $course->update([
            'title' => 'Changed Title',
            'price_cents' => 9999,
            'level' => 'Beginner',
            'start_date' => '2028-03-01',
        ]);

        $this->withUser($student)->getJson('/api/v1/student/orders/'.$orderId)
            ->assertOk()
            ->assertJsonPath('data.items.0.courseTitle', 'Original Paid Title')
            ->assertJsonPath('data.items.0.unitPriceCents', 4999)
            ->assertJsonPath('data.items.0.lineTotalCents', 4999)
            ->assertJsonPath('data.items.0.courseLevel', 'Advanced')
            ->assertJsonPath('data.items.0.courseStartDate', '2027-02-20')
            ->assertJsonPath('data.totalCents', 4999)
            ->assertJsonPath('data.payments.0.amountCents', 4999);

        // Direct paid enrollment is still refused, and no access exists yet.
        $this->withUser($student)->postJson('/api/v1/courses/'.$course->public_id.'/enroll')
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null);

        $this->assertSame(0, Enrollment::query()->where('user_id', $student->id)->count());

        // Free courses keep using the free enrollment endpoint, not checkout.
        $this->withUser($student)->postJson('/api/v1/courses/'.$freeCourse->public_id.'/enroll')
            ->assertCreated();
        $this->assertDatabaseCount('enrollments', 1);

        $this->checkout($student, ['course_id' => $freeCourse->public_id])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null);

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_checkout_requires_authenticated_students_and_published_paid_courses(): void
    {
        $instructor = User::factory()->instructor()->create();
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();
        $draftCourse = Course::factory()->draft()->for($instructor, 'instructor')->create(['price_cents' => 4999]);

        $this->postJson('/api/v1/checkout', ['course_id' => $draftCourse->public_id])
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null);

        foreach ([$instructor, $admin] as $user) {
            $this->withUser($user)->postJson('/api/v1/checkout', ['course_id' => $draftCourse->public_id])
                ->assertStatus(403)
                ->assertJsonPath('success', false)
                ->assertJsonPath('data', null);
        }

        $this->withUser($student)->postJson('/api/v1/checkout', ['course_id' => $draftCourse->public_id])
            ->assertStatus(404)
            ->assertJsonPath('success', false);

        $this->withUser($student)->postJson('/api/v1/checkout', [
            'course_id' => (string) Str::ulid(),
        ])->assertStatus(422)->assertJsonPath('success', false);

        $this->withUser($student)->postJson('/api/v1/checkout', [])
            ->assertStatus(422);

        $this->withUser($student)->postJson('/api/v1/checkout', [
            'course_id' => $draftCourse->public_id,
            'idempotency_key' => 'bad key with spaces!',
        ])->assertStatus(422);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_duplicate_checkout_is_prevented_and_idempotency_key_replays_original_order(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = $this->paidCourse($instructor, 4999);
        $otherCourse = $this->paidCourse($instructor, 6999, ['title' => 'Other Paid Course']);

        $first = $this->checkout($student, [
            'course_id' => $course->public_id,
            'idempotency_key' => 'stable-key-1',
        ]);
        $first->assertCreated();
        $orderId = $first->json('data.id');

        $replay = $this->checkout($student, [
            'course_id' => $course->public_id,
            'idempotency_key' => 'stable-key-1',
        ]);
        $replay->assertOk()
            ->assertJsonPath('message', 'Checkout already processed.')
            ->assertJsonPath('data.id', $orderId);

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseCount('payments', 1);

        // Reusing the same idempotency key for a different request is rejected.
        $this->checkout($student, [
            'course_id' => $otherCourse->public_id,
            'idempotency_key' => 'stable-key-1',
        ])->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null);

        $this->assertDatabaseCount('orders', 1);

        // A second checkout for the same course while an order is pending is rejected.
        $this->checkout($student, ['course_id' => $course->public_id])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'You already have a pending order for this course. Complete or cancel it before starting another checkout.');

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_coupon_preview_and_checkout_apply_server_side_percentage_and_fixed_discounts(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = $this->paidCourse($instructor, 10000);
        $percentage = Coupon::factory()->percentage(25)->create(['code' => 'SAVE25', 'description' => '25 percent off']);
        $fixed = Coupon::factory()->fixed(1500)->create(['code' => 'FLAT1500']);

        // Preview is normalized server-side and does not reserve usage.
        $this->withUser($student)->postJson('/api/v1/student/coupons/validate', [
            'course_id' => $course->public_id,
            'coupon_code' => ' save25 ',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Coupon is valid.')
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.subtotalCents', 10000)
            ->assertJsonPath('data.discountCents', 2500)
            ->assertJsonPath('data.totalCents', 7500)
            ->assertJsonPath('data.coupon.code', 'SAVE25')
            ->assertJsonPath('data.coupon.description', '25 percent off');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('coupon_redemptions', 0);

        $this->withUser($student)->postJson('/api/v1/student/coupons/validate', [
            'course_id' => $course->public_id,
            'coupon_code' => 'FLAT1500',
        ])->assertOk()
            ->assertJsonPath('data.discountCents', 1500)
            ->assertJsonPath('data.totalCents', 8500);

        // Checkout ignores client-supplied totals and discounts.
        $response = $this->checkout($student, [
            'course_id' => $course->public_id,
            'coupon_code' => 'save25',
            'discount_cents' => 10000,
            'total_cents' => 0,
            'subtotal_cents' => 0,
            'coupon' => ['percent_off' => 100, 'amount_off_cents' => 99999],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.subtotalCents', 10000)
            ->assertJsonPath('data.discountCents', 2500)
            ->assertJsonPath('data.totalCents', 7500)
            ->assertJsonPath('data.couponCode', 'SAVE25')
            ->assertJsonPath('data.coupon.code', 'SAVE25')
            ->assertJsonPath('data.items.0.unitPriceCents', 10000)
            ->assertJsonPath('data.items.0.lineTotalCents', 10000)
            ->assertJsonPath('data.payments.0.amountCents', 7500);

        $order = Order::query()->where('public_id', $response->json('data.id'))->firstOrFail();
        $this->assertDatabaseHas('coupon_redemptions', [
            'coupon_id' => $percentage->id,
            'user_id' => $student->id,
            'order_id' => $order->id,
            'discount_cents' => 2500,
            'currency' => 'USD',
            'released_at' => null,
        ]);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'status' => 'pending',
            'amount_cents' => 7500,
            'currency' => 'USD',
        ]);

        // Fixed coupon works on a fresh student/course checkout.
        $studentTwo = User::factory()->student()->create();
        $this->checkout($studentTwo, [
            'course_id' => $course->public_id,
            'coupon_code' => 'FLAT1500',
        ])->assertCreated()
            ->assertJsonPath('data.subtotalCents', 10000)
            ->assertJsonPath('data.discountCents', 1500)
            ->assertJsonPath('data.totalCents', 8500)
            ->assertJsonPath('data.payments.0.amountCents', 8500);

        // Coupons that reduce the total to zero are rejected.
        Coupon::factory()->percentage(100)->create(['code' => 'FREE100']);
        $studentThree = User::factory()->student()->create();
        $this->checkout($studentThree, [
            'course_id' => $course->public_id,
            'coupon_code' => 'FREE100',
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null);

        Coupon::factory()->fixed(10000)->create(['code' => 'TOOMUCH']);
        $this->checkout($studentThree, [
            'course_id' => $course->public_id,
            'coupon_code' => 'TOOMUCH',
        ])->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame(0, Order::query()->where('user_id', $studentThree->id)->count());
        $this->assertSame(0, CouponRedemption::query()->where('user_id', $studentThree->id)->count());
        $this->assertSame(2, CouponRedemption::query()->whereNull('released_at')->count());
    }

    public function test_invalid_expired_inactive_future_currency_and_minimum_coupon_rules_roll_back(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = $this->paidCourse($instructor, 500);

        $cases = [
            ['code' => 'UNKNOWN', 'message' => 'Invalid coupon code.'],
        ];

        $make = function (array $attributes) {
            return Coupon::factory()->create($attributes);
        };

        $make(['code' => 'INACTIVE', 'is_active' => false]);
        $cases[] = ['code' => 'INACTIVE', 'message' => 'This coupon is no longer active.'];

        $make(['code' => 'EXPIRED', 'expires_at' => now()->subMinute()]);
        $cases[] = ['code' => 'EXPIRED', 'message' => 'This coupon has expired.'];

        $make(['code' => 'FUTURE', 'starts_at' => now()->addMinute()]);
        $cases[] = ['code' => 'FUTURE', 'message' => 'This coupon is not active yet.'];

        $make(['code' => 'EURO', 'currency' => 'EUR']);
        $cases[] = ['code' => 'EURO', 'message' => 'This coupon is not valid for this currency.'];

        $make(['code' => 'MINIMUM', 'min_order_cents' => 100000]);
        $cases[] = ['code' => 'MINIMUM', 'message' => 'This order does not meet the minimum purchase requirement for this coupon.'];

        foreach ($cases as $case) {
            $this->checkout($student, [
                'course_id' => $course->public_id,
                'coupon_code' => $case['code'],
                'idempotency_key' => 'retry-'.$case['code'],
            ])->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', $case['message'])
                ->assertJsonPath('data', null);
        }

        // Preview endpoint rejects the same invalid coupon.
        $this->withUser($student)->postJson('/api/v1/student/coupons/validate', [
            'course_id' => $course->public_id,
            'coupon_code' => 'EXPIRED',
        ])->assertStatus(422)->assertJsonPath('message', 'This coupon has expired.');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('coupon_redemptions', 0);

        // Failed coupon validation leaves no stored idempotency key behind.
        Coupon::factory()->percentage(10)->create(['code' => 'VALID10']);
        $this->checkout($student, [
            'course_id' => $course->public_id,
            'coupon_code' => 'VALID10',
            'idempotency_key' => 'retry-INACTIVE',
        ])->assertCreated()
            ->assertJsonPath('data.discountCents', 50)
            ->assertJsonPath('data.totalCents', 450);

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_coupon_usage_limits_per_user_and_global_are_enforced_and_released_on_cancellation(): void
    {
        $instructor = User::factory()->instructor()->create();
        $studentA = User::factory()->student()->create();
        $studentB = User::factory()->student()->create();
        $course = $this->paidCourse($instructor, 5000);
        Coupon::factory()->percentage(20)->create([
            'code' => 'ONCE',
            'usage_limit' => 1,
        ]);

        $first = $this->checkout($studentA, [
            'course_id' => $course->public_id,
            'coupon_code' => 'ONCE',
        ]);
        $first->assertCreated()->assertJsonPath('data.discountCents', 1000);

        // Global usage limit blocks a second student and rolls back everything.
        $this->checkout($studentB, [
            'course_id' => $course->public_id,
            'coupon_code' => 'ONCE',
            'idempotency_key' => 'student-b-key',
        ])->assertStatus(422)
            ->assertJsonPath('message', 'This coupon has reached its usage limit.');

        $this->assertSame(0, Order::query()->where('user_id', $studentB->id)->count());
        $this->assertSame(0, Payment::query()->where('user_id', $studentB->id)->count());
        $this->assertSame(0, CouponRedemption::query()->where('user_id', $studentB->id)->count());

        // Cancel A's order: payment is cancelled and the coupon usage is released.
        $this->withUser($studentA)
            ->postJson('/api/v1/student/orders/'.$first->json('data.id').'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.payments.0.status', 'cancelled');

        $this->assertDatabaseHas('coupon_redemptions', [
            'order_id' => Order::query()->where('public_id', $first->json('data.id'))->value('id'),
            'release_reason' => 'order_cancelled',
        ]);
        $this->assertNotNull(
            CouponRedemption::query()
                ->where('order_id', Order::query()->where('public_id', $first->json('data.id'))->value('id'))
                ->value('released_at')
        );

        // B can now retry with the same idempotency key that previously rolled back.
        $this->checkout($studentB, [
            'course_id' => $course->public_id,
            'coupon_code' => 'ONCE',
            'idempotency_key' => 'student-b-key',
        ])->assertCreated()->assertJsonPath('data.totalCents', 4000);

        // Per-user usage limit across different courses for the same student.
        $studentC = User::factory()->student()->create();
        $courseOne = $this->paidCourse($instructor, 3000, ['title' => 'Course One']);
        $courseTwo = $this->paidCourse($instructor, 3000, ['title' => 'Course Two']);
        Coupon::factory()->percentage(10)->create([
            'code' => 'ONEPERUSER',
            'usage_limit_per_user' => 1,
        ]);

        $cFirst = $this->checkout($studentC, [
            'course_id' => $courseOne->public_id,
            'coupon_code' => 'ONEPERUSER',
        ]);
        $cFirst->assertCreated();

        $this->checkout($studentC, [
            'course_id' => $courseTwo->public_id,
            'coupon_code' => 'ONEPERUSER',
        ])->assertStatus(422)
            ->assertJsonPath('message', 'You have reached the usage limit for this coupon.');

        $this->assertSame(0, Order::query()->where('user_id', $studentC->id)->where('course_id', $courseTwo->id)->count());

        // Releasing the first order allows the same student to use it again.
        $this->withUser($studentC)
            ->postJson('/api/v1/student/orders/'.$cFirst->json('data.id').'/cancel')
            ->assertOk();

        $this->checkout($studentC, [
            'course_id' => $courseTwo->public_id,
            'coupon_code' => 'ONEPERUSER',
        ])->assertCreated()->assertJsonPath('data.discountCents', 300);
    }

    public function test_students_only_see_own_orders_and_cancellation_rules_are_enforced(): void
    {
        $instructor = User::factory()->instructor()->create();
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();
        $otherStudent = User::factory()->student()->create();
        $course = $this->paidCourse($instructor, 4999, ['title' => 'Owned Course']);
        $otherCourse = $this->paidCourse($instructor, 2999, ['title' => 'Other Course']);

        // Guest and non-student access is blocked before creating data.
        $this->getJson('/api/v1/student/orders')->assertStatus(401);
        $this->postJson('/api/v1/student/coupons/validate', [])->assertStatus(401);

        $own = $this->checkout($student, ['course_id' => $course->public_id]);
        $own->assertCreated();
        $ownOrderId = $own->json('data.id');

        $other = $this->checkout($otherStudent, ['course_id' => $otherCourse->public_id]);
        $other->assertCreated();
        $otherOrderId = $other->json('data.id');

        foreach ([$instructor, $admin] as $user) {
            $this->withUser($user)->getJson('/api/v1/student/orders')->assertStatus(403);
            $this->withUser($user)->getJson('/api/v1/student/orders/'.$ownOrderId)->assertStatus(403);
            $this->withUser($user)->postJson('/api/v1/student/orders/'.$ownOrderId.'/cancel')->assertStatus(403);
            $this->withUser($user)->postJson('/api/v1/student/coupons/validate', [
                'course_id' => $course->public_id,
                'coupon_code' => 'ANY',
            ])->assertStatus(403);
            $this->withUser($user)->postJson('/api/v1/checkout', ['course_id' => $course->public_id])->assertStatus(403);
        }

        $list = $this->withUser($student)->getJson('/api/v1/student/orders?per_page=1');
        $list->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Orders retrieved successfully.')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $ownOrderId)
            ->assertJsonPath('data.items.0.items.0.courseTitle', 'Owned Course')
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.pagination.perPage', 1);

        $this->withUser($student)->getJson('/api/v1/student/orders?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data.items');

        $this->withUser($student)->getJson('/api/v1/student/orders?status=paid')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        $this->withUser($student)->getJson('/api/v1/student/orders?status=invalid')
            ->assertStatus(422);

        $this->withUser($student)->getJson('/api/v1/student/orders/'.$ownOrderId)
            ->assertOk()
            ->assertJsonPath('data.id', $ownOrderId)
            ->assertJsonPath('data.status', 'pending');

        $this->withUser($student)->getJson('/api/v1/student/orders/'.$otherOrderId)
            ->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null);

        $this->withUser($student)->getJson('/api/v1/student/orders/01ARZ3NDEKTSV4RRFFQ69G5FAV')
            ->assertStatus(404);

        $this->withUser($student)->postJson('/api/v1/student/orders/'.$otherOrderId.'/cancel')
            ->assertStatus(403);

        // Cancel own pending order and ensure repeat cancellation is safe.
        $this->withUser($student)->postJson('/api/v1/student/orders/'.$ownOrderId.'/cancel')
            ->assertOk()
            ->assertJsonPath('message', 'Order cancelled successfully.')
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.payments.0.status', 'cancelled');

        $this->withUser($student)->postJson('/api/v1/student/orders/'.$ownOrderId.'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseCount('enrollments', 0);

        // A pending order for the same course can be started again after cancellation.
        $this->checkout($student, ['course_id' => $course->public_id])->assertCreated();

        // Paid orders cannot be cancelled.
        $paidCheckout = $this->checkout($otherStudent, [
            'course_id' => $this->paidCourse($instructor, 1999)->public_id,
        ]);
        $paidCheckout->assertCreated();
        $paidPayment = $this->paymentFromCheckout($paidCheckout);
        $this->deliverWebhook($this->eventPayload('evt_paid_cancel_1', 'payment.succeeded', $paidPayment))
            ->assertOk();

        $this->withUser($otherStudent)
            ->postJson('/api/v1/student/orders/'.$paidCheckout->json('data.id').'/cancel')
            ->assertStatus(409)
            ->assertJsonPath('message', 'Paid orders cannot be cancelled.');

        // Failed orders cannot be cancelled either.
        $failedCheckout = $this->checkout($otherStudent, [
            'course_id' => $this->paidCourse($instructor, 1999)->public_id,
        ]);
        $failedCheckout->assertCreated();
        $failedPayment = $this->paymentFromCheckout($failedCheckout);
        $this->deliverWebhook($this->eventPayload('evt_failed_cancel_1', 'payment.failed', $failedPayment))
            ->assertOk();

        $this->withUser($otherStudent)
            ->postJson('/api/v1/student/orders/'.$failedCheckout->json('data.id').'/cancel')
            ->assertStatus(409)
            ->assertJsonPath('message', 'Failed orders cannot be cancelled.');
    }

    public function test_invalid_and_malformed_webhooks_are_rejected_before_storing_events(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = $this->paidCourse($instructor, 4999);
        $checkout = $this->checkout($student, ['course_id' => $course->public_id]);
        $checkout->assertCreated();
        $orderId = $checkout->json('data.id');
        $payment = $this->paymentFromCheckout($checkout);

        $payload = $this->eventPayload('evt_bad_sig_1', 'payment.succeeded', $payment);
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $now = now()->timestamp;

        // Missing headers.
        $this->deliverRawWebhook($body)
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Invalid webhook signature.');

        // Wrong signature.
        $this->deliverRawWebhook($body, 'sha256='.str_repeat('a', 64), (string) $now)
            ->assertStatus(401)
            ->assertJsonPath('message', 'Invalid webhook signature.');

        // Wrong secret.
        $signature = $this->signPayload($body, $now, 'wrong-secret');
        $this->deliverRawWebhook($body, $signature, (string) $now)
            ->assertStatus(401)
            ->assertJsonPath('message', 'Invalid webhook signature.');

        // Stale timestamp outside tolerance.
        $oldTimestamp = $now - 301;
        $oldSignature = $this->signPayload($body, $oldTimestamp);
        $this->deliverRawWebhook($body, $oldSignature, (string) $oldTimestamp)
            ->assertStatus(401)
            ->assertJsonPath('message', 'Invalid webhook signature.');

        // Non-numeric timestamp.
        $this->deliverRawWebhook($body, $this->signPayload($body, $now), 'not-a-timestamp')
            ->assertStatus(401);

        // Valid signature over malformed or unsupported payloads.
        foreach (['not-json', '{}', json_encode(['id' => 'evt_x', 'type' => 'payment.unknown', 'data' => []]), json_encode(['id' => 'evt_y', 'type' => 'payment.succeeded', 'data' => ['payment_id' => $payment->provider_payment_id, 'amount_cents' => 'free', 'currency' => 'USD']])] as $index => $invalidBody) {
            $ts = now()->timestamp;
            $signature = $this->signPayload($invalidBody, $ts);
            $this->deliverRawWebhook($invalidBody, $signature, (string) $ts)
                ->assertStatus(400)
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', 'Invalid webhook payload.');
        }

        $this->assertDatabaseCount('payment_events', 0);
        $this->assertDatabaseCount('enrollments', 0);
        $this->assertDatabaseHas('orders', ['public_id' => $orderId, 'status' => 'pending']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'pending']);
    }

    public function test_verified_webhook_success_enrolls_once_and_duplicate_delivery_is_idempotent(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = $this->paidCourse($instructor, 10000);
        Coupon::factory()->percentage(20)->create(['code' => 'SUCCESS20']);
        $checkout = $this->checkout($student, [
            'course_id' => $course->public_id,
            'coupon_code' => 'SUCCESS20',
        ]);
        $checkout->assertCreated()
            ->assertJsonPath('data.totalCents', 8000);
        $orderId = $checkout->json('data.id');
        $order = Order::query()->where('public_id', $orderId)->firstOrFail();
        $payment = $this->paymentFromCheckout($checkout);

        // Pending events keep the order pending and never enroll.
        $this->deliverWebhook($this->eventPayload('evt_pending_1', 'payment.pending', $payment))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.received', true)
            ->assertJsonPath('data.duplicate', false)
            ->assertJsonPath('data.processed', true);

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'pending']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'pending']);
        $this->assertDatabaseCount('enrollments', 0);
        $this->assertDatabaseCount('payment_events', 1);

        $success = $this->eventPayload('evt_success_1', 'payment.succeeded', $payment);

        $this->deliverWebhook($success)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Webhook received.')
            ->assertJsonPath('data.received', true)
            ->assertJsonPath('data.duplicate', false)
            ->assertJsonPath('data.processed', true);

        $order->refresh();
        $payment->refresh();
        $this->assertSame('paid', $order->status->value);
        $this->assertNotNull($order->paid_at);
        $this->assertNotNull($order->fulfilled_at);
        $this->assertSame('succeeded', $payment->status->value);
        $this->assertNotNull($payment->paid_at);

        $this->assertDatabaseCount('enrollments', 1);
        $enrollment = Enrollment::query()->where('user_id', $student->id)->where('course_id', $course->id)->firstOrFail();
        $this->assertSame('active', $enrollment->status->value);
        $this->assertSame(1, Enrollment::query()->where('user_id', $student->id)->where('course_id', $course->id)->count());
        $this->assertNotNull($enrollment->enrolled_at);

        $this->assertDatabaseHas('payment_events', [
            'provider' => 'sandbox',
            'provider_event_id' => 'evt_success_1',
            'event_type' => 'payment.succeeded',
            'payment_id' => $payment->id,
            'order_id' => $order->id,
            'signature_verified' => true,
            'processing_error' => null,
        ]);
        $this->assertNotNull(
            PaymentEvent::query()->where('provider_event_id', 'evt_success_1')->value('processed_at')
        );

        // The discount redemption stays consumed after successful payment.
        $this->assertDatabaseHas('coupon_redemptions', [
            'order_id' => $order->id,
            'discount_cents' => 2000,
            'released_at' => null,
        ]);

        // Replay of the identical event id is acknowledged without reprocessing.
        $this->deliverWebhook($success)
            ->assertOk()
            ->assertJsonPath('data.received', true)
            ->assertJsonPath('data.duplicate', true)
            ->assertJsonPath('data.processed', true);

        $this->assertDatabaseCount('payment_events', 2);
        $this->assertDatabaseCount('enrollments', 1);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);

        // A second success event with a new event id is also idempotent.
        $this->deliverWebhook($this->eventPayload('evt_success_2', 'payment.succeeded', $payment))
            ->assertOk()
            ->assertJsonPath('data.duplicate', false)
            ->assertJsonPath('data.processed', true);

        $this->assertDatabaseCount('enrollments', 1);
        $this->assertSame('paid', $order->fresh()->status->value);

        $orderView = $this->withUser($student)->getJson('/api/v1/student/orders/'.$orderId);
        $orderView->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.payments.0.status', 'succeeded')
            ->assertJsonPath('data.couponCode', 'SUCCESS20');

        // Verified payment grants course access.
        $this->withUser($student)->getJson('/api/v1/student/courses/'.$course->public_id.'/content')
            ->assertOk();
        $this->withUser($student)->getJson('/api/v1/student/enrollments')
            ->assertOk()
            ->assertJsonCount(1, 'data.items');
    }

    public function test_verified_failed_and_cancelled_webhooks_do_not_enroll_and_release_coupons(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = $this->paidCourse($instructor, 6000);
        Coupon::factory()->percentage(10)->create(['code' => 'RELEASE1', 'usage_limit' => 1]);
        Coupon::factory()->percentage(10)->create(['code' => 'RELEASE2', 'usage_limit' => 1]);

        // Failure path.
        $failedCheckout = $this->checkout($student, [
            'course_id' => $course->public_id,
            'coupon_code' => 'RELEASE1',
        ]);
        $failedCheckout->assertCreated();
        $failedOrder = Order::query()->where('public_id', $failedCheckout->json('data.id'))->firstOrFail();
        $failedPayment = $this->paymentFromCheckout($failedCheckout);

        $this->deliverWebhook($this->eventPayload('evt_fail_1', 'payment.failed', $failedPayment))
            ->assertOk()
            ->assertJsonPath('data.processed', true);

        $this->assertSame('failed', $failedOrder->fresh()->status->value);
        $this->assertNotNull($failedOrder->fresh()->failed_at);
        $this->assertSame('failed', $failedPayment->fresh()->status->value);
        $this->assertNotNull($failedPayment->fresh()->failed_at);
        $this->assertDatabaseCount('enrollments', 0);
        $this->assertDatabaseHas('coupon_redemptions', [
            'order_id' => $failedOrder->id,
            'release_reason' => 'payment_failed',
        ]);
        $this->assertNotNull(CouponRedemption::query()->where('order_id', $failedOrder->id)->value('released_at'));
        $this->assertDatabaseHas('payment_events', [
            'provider_event_id' => 'evt_fail_1',
            'event_type' => 'payment.failed',
            'signature_verified' => true,
        ]);

        // Late or conflicting success after failure must not grant access.
        $this->deliverWebhook($this->eventPayload('evt_fail_late_success', 'payment.succeeded', $failedPayment))
            ->assertOk()
            ->assertJsonPath('data.processed', false);
        $this->assertSame('failed', $failedOrder->fresh()->status->value);
        $this->assertSame('failed', $failedPayment->fresh()->status->value);
        $this->assertDatabaseCount('enrollments', 0);

        // Released coupon is usable by another student.
        $studentB = User::factory()->student()->create();
        $this->checkout($studentB, [
            'course_id' => $course->public_id,
            'coupon_code' => 'RELEASE1',
        ])->assertCreated();

        // Cancellation path.
        $studentC = User::factory()->student()->create();
        $cancelledCheckout = $this->checkout($studentC, [
            'course_id' => $course->public_id,
            'coupon_code' => 'RELEASE2',
        ]);
        $cancelledCheckout->assertCreated();
        $cancelledOrder = Order::query()->where('public_id', $cancelledCheckout->json('data.id'))->firstOrFail();
        $cancelledPayment = $this->paymentFromCheckout($cancelledCheckout);
        $cancelPayload = $this->eventPayload('evt_cancel_1', 'payment.cancelled', $cancelledPayment);

        $this->deliverWebhook($cancelPayload)
            ->assertOk()
            ->assertJsonPath('data.processed', true);

        $this->assertSame('cancelled', $cancelledOrder->fresh()->status->value);
        $this->assertNotNull($cancelledOrder->fresh()->cancelled_at);
        $this->assertSame('cancelled', $cancelledPayment->fresh()->status->value);
        $this->assertNotNull($cancelledPayment->fresh()->cancelled_at);
        $this->assertDatabaseHas('coupon_redemptions', [
            'order_id' => $cancelledOrder->id,
            'release_reason' => 'payment_cancelled',
        ]);
        $this->assertNotNull(CouponRedemption::query()->where('order_id', $cancelledOrder->id)->value('released_at'));

        // Duplicate cancellation event is idempotent.
        $this->deliverWebhook($cancelPayload)
            ->assertOk()
            ->assertJsonPath('data.duplicate', true)
            ->assertJsonPath('data.processed', true);

        // Success after cancellation must not grant access.
        $this->deliverWebhook($this->eventPayload('evt_cancel_late_success', 'payment.succeeded', $cancelledPayment))
            ->assertOk()
            ->assertJsonPath('data.processed', false);
        $this->assertSame('cancelled', $cancelledOrder->fresh()->status->value);
        $this->assertDatabaseCount('enrollments', 0);

        // Cancelled/failed orders no longer block a new checkout.
        $this->checkout($student, ['course_id' => $course->public_id])->assertCreated();
    }

    public function test_webhook_verification_mismatches_are_recorded_without_changing_payment_state(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = $this->paidCourse($instructor, 4999);
        $checkout = $this->checkout($student, ['course_id' => $course->public_id]);
        $checkout->assertCreated();
        $order = Order::query()->where('public_id', $checkout->json('data.id'))->firstOrFail();
        $payment = $this->paymentFromCheckout($checkout);

        // Amount mismatch.
        $this->deliverWebhook($this->eventPayload('evt_bad_amount', 'payment.succeeded', $payment, amountCents: 1))
            ->assertOk()
            ->assertJsonPath('data.received', true)
            ->assertJsonPath('data.duplicate', false)
            ->assertJsonPath('data.processed', false);

        // Duplicate id of a failed verification remains unprocessed.
        $this->deliverWebhook($this->eventPayload('evt_bad_amount', 'payment.succeeded', $payment, amountCents: 1))
            ->assertOk()
            ->assertJsonPath('data.duplicate', true)
            ->assertJsonPath('data.processed', false);

        // Currency mismatch.
        $this->deliverWebhook($this->eventPayload('evt_bad_currency', 'payment.succeeded', $payment, currency: 'EUR'))
            ->assertOk()
            ->assertJsonPath('data.processed', false);

        // Unknown payment reference.
        $this->deliverWebhook($this->eventPayload('evt_bad_ref', 'payment.succeeded', $payment, providerPaymentId: 'sbx_unknown'))
            ->assertOk()
            ->assertJsonPath('data.processed', false);

        $this->assertSame('pending', $order->fresh()->status->value);
        $this->assertSame('pending', $payment->fresh()->status->value);
        $this->assertDatabaseCount('enrollments', 0);

        $this->assertDatabaseHas('payment_events', [
            'provider_event_id' => 'evt_bad_amount',
            'processing_error' => 'Payment amount mismatch.',
        ]);
        $this->assertDatabaseHas('payment_events', [
            'provider_event_id' => 'evt_bad_currency',
            'processing_error' => 'Payment currency mismatch.',
        ]);
        $this->assertDatabaseHas('payment_events', [
            'provider_event_id' => 'evt_bad_ref',
            'processing_error' => 'Unknown payment reference.',
        ]);

        // A later correctly signed event still completes the payment normally.
        $this->deliverWebhook($this->eventPayload('evt_good_after_errors', 'payment.succeeded', $payment))
            ->assertOk()
            ->assertJsonPath('data.processed', true);

        $this->assertSame('paid', $order->fresh()->status->value);
        $this->assertSame('succeeded', $payment->fresh()->status->value);
        $this->assertDatabaseCount('enrollments', 1);
        $this->assertDatabaseCount('payment_events', 4);
    }

    public function test_checkout_fails_cleanly_when_payment_provider_is_not_configured(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = $this->paidCourse($instructor, 4999);

        config(['commerce.payment_provider' => '']);

        $this->checkout($student, ['course_id' => $course->public_id])
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Paid checkout is currently unavailable because no payment provider is configured.')
            ->assertJsonPath('data', null);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('coupon_redemptions', 0);

        config(['commerce.payment_provider' => 'sandbox']);
        config(['commerce.providers.sandbox.webhook_secret' => '']);

        $this->checkout($student, ['course_id' => $course->public_id])
            ->assertStatus(503)
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);

        config(['commerce.payment_provider' => 'unsupported']);
        $this->checkout($student, ['course_id' => $course->public_id])
            ->assertStatus(503);

        $this->assertDatabaseCount('orders', 0);
    }
}
