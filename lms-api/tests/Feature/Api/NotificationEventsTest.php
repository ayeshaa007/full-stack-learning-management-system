<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\CourseQuestion;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Notification as AppNotification;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\EnrollmentConfirmedNotification;
use App\Payments\Contracts\PaymentProvider;
use App\Payments\Exceptions\PaymentProviderException;
use App\Payments\PaymentProviderManager;
use App\Services\CertificateService;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\TestCase;

class NotificationEventsTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'testing-notification-webhook-secret';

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

    /**
     * @return list<AppNotification>
     */
    private function notificationsFor(User $user): array
    {
        return AppNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->all();
    }

    private function publishableDraft(User $instructor, string $title = 'Complete Draft Course', int $priceCents = 0, ?Category $category = null): Course
    {
        $category ??= Category::factory()->create();
        $course = Course::factory()->draft()->for($instructor, 'instructor')->for($category)->create([
            'title' => $title,
            'description' => 'A complete course description suitable for publication.',
            'thumbnail' => 'https://example.com/thumbnails/complete-course.jpg',
            'level' => 'Beginner',
            'start_date' => '2027-04-15',
            'price_cents' => $priceCents,
        ]);
        $module = CourseModule::factory()->for($course, 'course')->create([
            'title' => 'Getting Started',
            'position' => 0,
        ]);
        Lesson::factory()->for($module, 'module')->create([
            'title' => 'Welcome Lesson',
            'position' => 0,
        ]);

        return $course;
    }

    /**
     * @return array<string, mixed>
     */
    private function eventPayload(string $eventId, string $type, Payment $payment): array
    {
        return [
            'id' => $eventId,
            'type' => $type,
            'data' => [
                'payment_id' => $payment->provider_payment_id,
                'amount_cents' => (int) $payment->amount_cents,
                'currency' => (string) $payment->currency,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function deliverWebhook(array $payload): TestResponse
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $timestamp = now()->timestamp;
        $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, self::WEBHOOK_SECRET);

        return $this->call(
            'POST',
            '/api/v1/payments/webhooks/sandbox',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_PAYMENT_SIGNATURE' => $signature,
                'HTTP_X_PAYMENT_TIMESTAMP' => (string) $timestamp,
            ],
            $body,
        );
    }

    private function paidCourse(User $instructor, string $title = 'Checkout Notification Course'): Course
    {
        return Course::factory()->published()->for($instructor, 'instructor')->create([
            'title' => $title,
            'price_cents' => 4999,
            'level' => 'Intermediate',
            'start_date' => '2027-01-15',
        ]);
    }

    /**
     * @return array{response: TestResponse, order: Order, payment: Payment}
     */
    private function checkoutPaidCourse(User $student, Course $course): array
    {
        $response = $this->withUser($student)->postJson('/api/v1/checkout', [
            'course_id' => $course->public_id,
        ]);
        $response->assertCreated();

        $order = Order::query()->where('public_id', $response->json('data.id'))->firstOrFail();
        $payment = Payment::query()->where('order_id', $order->id)->firstOrFail();

        return ['response' => $response, 'order' => $order, 'payment' => $payment];
    }

    public function test_free_enrollment_creates_one_notification_for_the_student_and_duplicate_enrollment_is_blocked(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = Course::factory()->published()->free()->for($instructor, 'instructor')->create([
            'title' => 'Notification Enrollment Course',
        ]);

        $response = $this->withUser($student)->postJson('/api/v1/courses/'.$course->public_id.'/enroll');
        $response->assertCreated();

        $notifications = $this->notificationsFor($student);
        $this->assertCount(1, $notifications);
        $notification = $notifications[0];
        $this->assertTrue(Str::isUuid($notification->id));
        $this->assertSame('enrollment.confirmed', $notification->data['event']);
        $this->assertSame('enrollment', $notification->data['category']);
        $this->assertSame('Enrollment confirmed', $notification->data['title']);
        $this->assertStringContainsString('Notification Enrollment Course', $notification->data['message']);
        $this->assertSame('Open course', $notification->data['actionLabel']);
        $this->assertSame(
            '/courseplayer?course='.rawurlencode($course->public_id),
            $notification->data['actionUrl']
        );
        $this->assertSame($course->public_id, $notification->data['metadata']['courseId']);
        $this->assertSame($response->json('data.id'), $notification->data['metadata']['enrollmentId']);
        $this->assertNull($notification->read_at);
        $this->assertCount(0, $this->notificationsFor($instructor));

        $this->withUser($student)->postJson('/api/v1/courses/'.$course->public_id.'/enroll')
            ->assertStatus(409);
        $this->assertCount(1, $this->notificationsFor($student));
        $this->assertDatabaseCount('notifications', 1);

        $this->withUser($student)->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.unreadCount', 1)
            ->assertJsonPath('data.items.0.event', 'enrollment.confirmed')
            ->assertJsonPath('data.items.0.read', false);
    }

    public function test_questions_notify_the_course_instructor_and_instructor_answers_notify_the_student(): void
    {
        $instructor = User::factory()->instructor()->create(['name' => 'Instructor Guide']);
        $student = User::factory()->student()->create(['name' => 'Student Ask']);
        $course = Course::factory()->published()->free()->for($instructor, 'instructor')->create([
            'title' => 'Q&A Notification Course',
        ]);
        Enrollment::factory()->for($student, 'user')->for($course, 'course')->create();

        $questionResponse = $this->withUser($student)->postJson(
            '/api/v1/student/courses/'.$course->public_id.'/questions',
            [
                'title' => 'How does notification Q&A work?',
                'content' => 'I want to know when my question receives an answer.',
            ]
        );
        $questionResponse->assertCreated();
        $questionPublicId = $questionResponse->json('data.id');

        $instructorNotifications = $this->notificationsFor($instructor);
        $this->assertCount(1, $instructorNotifications);
        $questionNotification = $instructorNotifications[0];
        $this->assertSame('question.created', $questionNotification->data['event']);
        $this->assertSame('question', $questionNotification->data['category']);
        $this->assertSame('New question on your course', $questionNotification->data['title']);
        $this->assertSame('Review Q&A', $questionNotification->data['actionLabel']);
        $this->assertSame('/instructor?tab=qa', $questionNotification->data['actionUrl']);
        $this->assertSame($questionPublicId, $questionNotification->data['metadata']['questionId']);
        $this->assertSame($course->public_id, $questionNotification->data['metadata']['courseId']);
        $this->assertSame($student->name, $questionNotification->data['metadata']['studentName']);
        $this->assertCount(0, $this->notificationsFor($student));

        $question = CourseQuestion::query()->where('public_id', $questionPublicId)->firstOrFail();
        $answerResponse = $this->withUser($instructor)->postJson(
            '/api/v1/instructor/questions/'.$question->public_id.'/answers',
            ['content' => 'You receive an in-app and optional email notification.']
        );
        $answerResponse->assertCreated();

        $studentNotifications = $this->notificationsFor($student);
        $this->assertCount(1, $studentNotifications);
        $answerNotification = $studentNotifications[0];
        $this->assertSame('answer.created', $answerNotification->data['event']);
        $this->assertSame('answer', $answerNotification->data['category']);
        $this->assertSame('Instructor answered your question', $answerNotification->data['title']);
        $this->assertSame('View answer', $answerNotification->data['actionLabel']);
        $this->assertSame(
            '/courses/'.rawurlencode($course->public_id).'?tab=qa',
            $answerNotification->data['actionUrl']
        );
        $this->assertSame($answerResponse->json('data.id'), $answerNotification->data['metadata']['answerId']);
        $this->assertSame($questionPublicId, $answerNotification->data['metadata']['questionId']);
        $this->assertSame($course->public_id, $answerNotification->data['metadata']['courseId']);
        $this->assertSame($instructor->name, $answerNotification->data['metadata']['instructorName']);
        $this->assertCount(1, $this->notificationsFor($instructor));

        // Another student's question/answer activity never leaks across actors.
        $otherStudent = User::factory()->student()->create();
        $this->assertCount(0, $this->notificationsFor($otherStudent));
    }

    public function test_certificate_issuance_notifies_the_student_once_with_a_safe_destination(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = Course::factory()->published()->free()->for($instructor, 'instructor')->create([
            'title' => 'Certificate Notification Course',
        ]);
        $module = CourseModule::factory()->for($course, 'course')->create(['title' => 'Required Module', 'position' => 0]);
        $lessonOne = Lesson::factory()->for($module, 'module')->create(['title' => 'Lesson One', 'position' => 0]);
        $lessonTwo = Lesson::factory()->for($module, 'module')->create(['title' => 'Lesson Two', 'position' => 1]);
        $enrollment = Enrollment::factory()->for($student, 'user')->for($course, 'course')->create();

        $this->withUser($student)->postJson('/api/v1/student/lessons/'.$lessonOne->public_id.'/complete')
            ->assertOk();
        $this->assertCount(0, $this->notificationsFor($student));

        $this->withUser($student)->postJson('/api/v1/student/lessons/'.$lessonTwo->public_id.'/complete')
            ->assertOk();

        $certificate = Certificate::query()->where('user_id', $student->id)->firstOrFail();
        $notifications = $this->notificationsFor($student);
        $this->assertCount(1, $notifications);
        $notification = $notifications[0];
        $this->assertSame('certificate.issued', $notification->data['event']);
        $this->assertSame('certificate', $notification->data['category']);
        $this->assertSame('Certificate issued', $notification->data['title']);
        $this->assertSame('View certificates', $notification->data['actionLabel']);
        $this->assertSame('/student?tab=certificates', $notification->data['actionUrl']);
        $this->assertSame($certificate->public_id, $notification->data['metadata']['certificateId']);
        $this->assertSame($certificate->certificate_number, $notification->data['metadata']['certificateNumber']);
        $this->assertSame($course->public_id, $notification->data['metadata']['courseId']);

        // Explicitly re-running issuance is idempotent and never duplicates the notification.
        $certificateService = app(CertificateService::class);
        $this->assertNotNull($certificateService->issueIfEligible($enrollment));
        $this->assertNotNull($certificateService->issueIfEligible($enrollment));
        $this->assertCount(1, $this->notificationsFor($student));
        $this->assertDatabaseCount('certificates', 1);
    }

    public function test_instructor_publication_and_unpublication_notify_the_owner_without_duplicate_events(): void
    {
        $instructor = User::factory()->instructor()->create();
        $otherInstructor = User::factory()->instructor()->create();
        $course = $this->publishableDraft($instructor, 'Publishing Notification Course');

        $this->withUser($instructor)->putJson('/api/v1/instructor/courses/'.$course->public_id, [
            'status' => 'published',
        ])->assertOk()->assertJsonPath('data.status', 'published');

        $notifications = $this->notificationsFor($instructor);
        $this->assertCount(1, $notifications);
        $published = $notifications[0];
        $this->assertSame('course.published', $published->data['event']);
        $this->assertSame('course', $published->data['category']);
        $this->assertSame('Course published', $published->data['title']);
        $this->assertSame('Manage course', $published->data['actionLabel']);
        $this->assertSame(
            '/instructor/courses/'.rawurlencode($course->public_id).'/edit',
            $published->data['actionUrl']
        );
        $this->assertSame($course->public_id, $published->data['metadata']['courseId']);
        $this->assertCount(0, $this->notificationsFor($otherInstructor));

        // Saving the same published status again does not create another event.
        $this->withUser($instructor)->putJson('/api/v1/instructor/courses/'.$course->public_id, [
            'status' => 'published',
        ])->assertOk();
        $this->assertCount(1, $this->notificationsFor($instructor));

        $this->withUser($instructor)->putJson('/api/v1/instructor/courses/'.$course->public_id, [
            'status' => 'draft',
        ])->assertOk()->assertJsonPath('data.status', 'draft');

        $notifications = $this->notificationsFor($instructor);
        $this->assertCount(2, $notifications);
        $this->assertSame('course.unpublished', $notifications[1]->data['event']);
        $this->assertSame('Course unpublished', $notifications[1]->data['title']);
        $this->assertSame(
            '/instructor/courses/'.rawurlencode($course->public_id).'/edit',
            $notifications[1]->data['actionUrl']
        );

        // Republishing later is a new publication event (distinct from the first), but retries are not.
        $this->withUser($instructor)->putJson('/api/v1/instructor/courses/'.$course->public_id, [
            'status' => 'published',
        ])->assertOk();
        $this->withUser($instructor)->putJson('/api/v1/instructor/courses/'.$course->public_id, [
            'status' => 'published',
        ])->assertOk();

        $events = array_map(fn (AppNotification $item): string => $item->data['event'], $this->notificationsFor($instructor));
        $this->assertSame(
            ['course.published', 'course.unpublished', 'course.published'],
            $events
        );
    }

    public function test_failed_publication_validation_does_not_create_a_notification(): void
    {
        $instructor = User::factory()->instructor()->create();
        $category = Category::factory()->create();
        $incomplete = Course::factory()->draft()->for($instructor, 'instructor')->for($category)->create([
            'title' => 'Incomplete Draft',
        ]);

        $this->withUser($instructor)->putJson('/api/v1/instructor/courses/'.$incomplete->public_id, [
            'status' => 'published',
        ])->assertStatus(422);

        $this->assertSame('draft', $incomplete->fresh()->status->value);
        $this->assertCount(0, $this->notificationsFor($instructor));
    }

    public function test_admin_moderation_and_status_changes_notify_the_instructor_without_duplicate_events(): void
    {
        $admin = User::factory()->admin()->create();
        $instructor = User::factory()->instructor()->create();
        $category = Category::factory()->create();
        $course = $this->publishableDraft($instructor, 'Moderation Notification Course', 1000, $category);

        // Initial admin moderation on a draft changes actual fields.
        $this->withUser($admin)->patchJson('/api/v1/admin/courses/'.$course->public_id, [
            'title' => 'Moderated Notification Course',
            'description' => 'Content updated by platform moderation.',
        ])->assertOk();

        $notifications = $this->notificationsFor($instructor);
        $this->assertCount(1, $notifications);
        $moderated = $notifications[0];
        $this->assertSame('course.moderated', $moderated->data['event']);
        $this->assertSame('course', $moderated->data['category']);
        $this->assertSame('Course updated by moderation', $moderated->data['title']);
        $this->assertSame(
            '/instructor/courses/'.rawurlencode($course->public_id).'/edit',
            $moderated->data['actionUrl']
        );
        $this->assertSame(['title', 'description'], $moderated->data['metadata']['changedFields']);
        $this->assertSame('Moderated Notification Course', $moderated->data['metadata']['courseTitle']);
        $this->assertCount(0, $this->notificationsFor($admin));

        // Replaying the identical moderation payload changes nothing and notifies nothing.
        $this->withUser($admin)->patchJson('/api/v1/admin/courses/'.$course->public_id, [
            'title' => 'Moderated Notification Course',
            'description' => 'Content updated by platform moderation.',
        ])->assertOk();
        $this->assertCount(1, $this->notificationsFor($instructor));

        // A later actual change creates a new moderation notification.
        $this->withUser($admin)->patchJson('/api/v1/admin/courses/'.$course->public_id, [
            'price_cents' => 2999,
        ])->assertOk();
        $notifications = $this->notificationsFor($instructor);
        $this->assertCount(2, $notifications);
        $this->assertSame(['price_cents'], $notifications[1]->data['metadata']['changedFields']);

        // Admin publish / repeat publish / unpublish / repeat unpublish transitions.
        $this->withUser($admin)->patchJson('/api/v1/admin/courses/'.$course->public_id.'/status', [
            'status' => 'published',
        ])->assertOk();
        $this->withUser($admin)->patchJson('/api/v1/admin/courses/'.$course->public_id.'/status', [
            'status' => 'published',
        ])->assertOk();
        $this->withUser($admin)->patchJson('/api/v1/admin/courses/'.$course->public_id.'/status', [
            'status' => 'draft',
        ])->assertOk();
        $this->withUser($admin)->patchJson('/api/v1/admin/courses/'.$course->public_id.'/status', [
            'status' => 'draft',
        ])->assertOk();

        $events = array_map(fn (AppNotification $item): string => $item->data['event'], $this->notificationsFor($instructor));
        $this->assertSame(
            ['course.moderated', 'course.moderated', 'course.published', 'course.unpublished'],
            $events
        );
    }

    public function test_admin_account_status_changes_notify_only_actual_transitions(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();

        $this->withUser($admin)->patchJson('/api/v1/admin/users/'.$student->id.'/status', [
            'status' => 'inactive',
        ])->assertOk();

        $notifications = $this->notificationsFor($student);
        $this->assertCount(1, $notifications);
        $deactivated = $notifications[0];
        $this->assertSame('account.status_changed', $deactivated->data['event']);
        $this->assertSame('account', $deactivated->data['category']);
        $this->assertSame('Account deactivated', $deactivated->data['title']);
        $this->assertStringContainsString('deactivated', $deactivated->data['message']);
        $this->assertNull($deactivated->data['actionLabel']);
        $this->assertNull($deactivated->data['actionUrl']);
        $this->assertSame('inactive', $deactivated->data['metadata']['status']);

        // Repeating deactivation of an already inactive account changes nothing.
        $this->withUser($admin)->patchJson('/api/v1/admin/users/'.$student->id.'/status', [
            'status' => 'inactive',
        ])->assertOk();
        $this->assertCount(1, $this->notificationsFor($student));

        $this->withUser($admin)->patchJson('/api/v1/admin/users/'.$student->id.'/status', [
            'status' => 'active',
        ])->assertOk();

        $notifications = $this->notificationsFor($student);
        $this->assertCount(2, $notifications);
        $reactivated = $notifications[1];
        $this->assertSame('account.status_changed', $reactivated->data['event']);
        $this->assertSame('Account reactivated', $reactivated->data['title']);
        $this->assertSame('Open dashboard', $reactivated->data['actionLabel']);
        $this->assertSame('/student', $reactivated->data['actionUrl']);
        $this->assertSame('active', $reactivated->data['metadata']['status']);

        // Repeating activation of an already active account changes nothing.
        $this->withUser($admin)->patchJson('/api/v1/admin/users/'.$student->id.'/status', [
            'status' => 'active',
        ])->assertOk();
        $this->assertCount(2, $this->notificationsFor($student));
        $this->assertCount(0, $this->notificationsFor($admin));
    }

    public function test_notification_service_deduplicates_by_deterministic_uuid(): void
    {
        $student = User::factory()->student()->create();
        $service = app(NotificationService::class);

        $first = new EnrollmentConfirmedNotification('course-1', 'Course One', 'enrollment-1');
        $retry = new EnrollmentConfirmedNotification('course-1', 'Course One', 'enrollment-1');

        $this->assertTrue($service->notify($student, $first));
        $this->assertFalse($service->notify($student, $retry));

        $notifications = $this->notificationsFor($student);
        $this->assertCount(1, $notifications);
        $this->assertSame(
            NotificationService::notificationId('enrollment:confirmed:enrollment-1'),
            $notifications[0]->id
        );
        $this->assertSame($first->id, $notifications[0]->id);
        $this->assertSame($retry->id, $notifications[0]->id);
        $this->assertTrue(Str::isUuid($notifications[0]->id));

        // A different event for the same recipient is still stored separately.
        $this->assertTrue($service->notify($student, new EnrollmentConfirmedNotification('course-1', 'Course One', 'enrollment-2')));
        $this->assertCount(2, $this->notificationsFor($student));
    }

    public function test_successful_payment_webhook_notifies_payment_and_enrollment_once_across_retries(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = $this->paidCourse($instructor, 'Successful Payment Notification Course');
        ['order' => $order, 'payment' => $payment] = $this->checkoutPaidCourse($student, $course);

        $this->assertCount(0, $this->notificationsFor($student));

        $payload = $this->eventPayload('evt_notify_success_1', 'payment.succeeded', $payment);
        $this->deliverWebhook($payload)->assertOk()->assertJsonPath('data.processed', true);

        $notifications = $this->notificationsFor($student);
        $this->assertCount(2, $notifications);
        $byEvent = collect($notifications)->keyBy(fn (AppNotification $item): string => $item->data['event']);

        $this->assertTrue($byEvent->has('enrollment.confirmed'));
        $this->assertTrue($byEvent->has('payment.succeeded'));
        $enrollmentNotification = $byEvent['enrollment.confirmed'];
        $paymentNotification = $byEvent['payment.succeeded'];

        $this->assertSame(
            '/courseplayer?course='.rawurlencode($course->public_id),
            $enrollmentNotification->data['actionUrl']
        );
        $this->assertSame($paymentNotification->data['category'], 'payment');
        $this->assertSame($paymentNotification->data['title'], 'Payment successful');
        $this->assertSame($paymentNotification->data['actionLabel'], 'View order');
        $this->assertSame('/student?tab=orders', $paymentNotification->data['actionUrl']);
        $this->assertSame($order->public_id, $paymentNotification->data['metadata']['orderId']);
        $this->assertSame($order->order_reference, $paymentNotification->data['metadata']['orderReference']);
        $this->assertSame($payment->public_id, $paymentNotification->data['metadata']['paymentId']);
        $this->assertSame(4999, $paymentNotification->data['metadata']['amountCents']);
        $this->assertSame('USD', $paymentNotification->data['metadata']['currency']);
        $this->assertSame($course->title, $paymentNotification->data['metadata']['courseTitle']);

        // Replaying the identical webhook event is idempotent.
        $this->deliverWebhook($payload)
            ->assertOk()
            ->assertJsonPath('data.duplicate', true)
            ->assertJsonPath('data.processed', true);
        $this->assertCount(2, $this->notificationsFor($student));

        // A second success event with a fresh id for the already-paid payment adds nothing.
        $this->deliverWebhook($this->eventPayload('evt_notify_success_2', 'payment.succeeded', $payment))
            ->assertOk()
            ->assertJsonPath('data.duplicate', false)
            ->assertJsonPath('data.processed', true);
        $this->assertCount(2, $this->notificationsFor($student));
    }

    public function test_failed_and_cancelled_payment_webhooks_notify_once_and_never_enroll(): void
    {
        $instructor = User::factory()->instructor()->create();
        $failedStudent = User::factory()->student()->create();
        $cancelledStudent = User::factory()->student()->create();
        $failedCourse = $this->paidCourse($instructor, 'Failed Payment Notification Course');
        $cancelledCourse = $this->paidCourse($instructor, 'Cancelled Payment Notification Course');

        ['order' => $failedOrder, 'payment' => $failedPayment] = $this->checkoutPaidCourse($failedStudent, $failedCourse);
        $failPayload = $this->eventPayload('evt_notify_fail_1', 'payment.failed', $failedPayment);
        $this->deliverWebhook($failPayload)->assertOk()->assertJsonPath('data.processed', true);

        $failedNotifications = $this->notificationsFor($failedStudent);
        $this->assertCount(1, $failedNotifications);
        $failedNotification = $failedNotifications[0];
        $this->assertSame('payment.failed', $failedNotification->data['event']);
        $this->assertSame('payment', $failedNotification->data['category']);
        $this->assertSame('Payment failed', $failedNotification->data['title']);
        $this->assertStringContainsString($failedOrder->order_reference, $failedNotification->data['message']);
        $this->assertStringContainsString('The payment failed.', $failedNotification->data['message']);
        $this->assertSame('View order', $failedNotification->data['actionLabel']);
        $this->assertSame('/student?tab=orders', $failedNotification->data['actionUrl']);
        $this->assertSame($failedOrder->public_id, $failedNotification->data['metadata']['orderId']);
        $this->assertSame($failedPayment->public_id, $failedNotification->data['metadata']['paymentId']);

        $this->deliverWebhook($failPayload)->assertOk()->assertJsonPath('data.duplicate', true);
        $this->deliverWebhook($this->eventPayload('evt_notify_fail_2', 'payment.failed', $failedPayment))
            ->assertOk()
            ->assertJsonPath('data.processed', true);
        $this->assertCount(1, $this->notificationsFor($failedStudent));
        $this->assertDatabaseCount('enrollments', 0);

        ['order' => $cancelledOrder, 'payment' => $cancelledPayment] = $this->checkoutPaidCourse($cancelledStudent, $cancelledCourse);
        $cancelPayload = $this->eventPayload('evt_notify_cancel_1', 'payment.cancelled', $cancelledPayment);
        $this->deliverWebhook($cancelPayload)->assertOk()->assertJsonPath('data.processed', true);

        $cancelledNotifications = $this->notificationsFor($cancelledStudent);
        $this->assertCount(1, $cancelledNotifications);
        $cancelledNotification = $cancelledNotifications[0];
        $this->assertSame('payment.cancelled', $cancelledNotification->data['event']);
        $this->assertSame('Payment cancelled', $cancelledNotification->data['title']);
        $this->assertStringContainsString($cancelledOrder->order_reference, $cancelledNotification->data['message']);
        $this->assertSame('View order', $cancelledNotification->data['actionLabel']);
        $this->assertSame('/student?tab=orders', $cancelledNotification->data['actionUrl']);
        $this->assertSame($cancelledPayment->public_id, $cancelledNotification->data['metadata']['paymentId']);

        $this->deliverWebhook($cancelPayload)->assertOk()->assertJsonPath('data.duplicate', true);
        $this->deliverWebhook($this->eventPayload('evt_notify_cancel_2', 'payment.cancelled', $cancelledPayment))
            ->assertOk()
            ->assertJsonPath('data.processed', true);
        $this->assertCount(1, $this->notificationsFor($cancelledStudent));
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_order_cancellation_notifies_once_and_repeat_cancellation_is_idempotent(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $otherStudent = User::factory()->student()->create();
        $course = $this->paidCourse($instructor, 'Cancelled Order Notification Course');
        ['order' => $order] = $this->checkoutPaidCourse($student, $course);

        $this->withUser($student)->postJson('/api/v1/student/orders/'.$order->public_id.'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $notifications = $this->notificationsFor($student);
        $this->assertCount(1, $notifications);
        $notification = $notifications[0];
        $this->assertSame('order.cancelled', $notification->data['event']);
        $this->assertSame('order', $notification->data['category']);
        $this->assertSame('Order cancelled', $notification->data['title']);
        $this->assertStringContainsString($order->order_reference, $notification->data['message']);
        $this->assertSame('View orders', $notification->data['actionLabel']);
        $this->assertSame('/student?tab=orders', $notification->data['actionUrl']);
        $this->assertSame($order->public_id, $notification->data['metadata']['orderId']);
        $this->assertSame($order->order_reference, $notification->data['metadata']['orderReference']);
        $this->assertCount(0, $this->notificationsFor($otherStudent));

        $this->withUser($student)->postJson('/api/v1/student/orders/'.$order->public_id.'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
        $this->assertCount(1, $this->notificationsFor($student));
    }

    public function test_checkout_initiation_failure_notifies_the_student_of_a_failed_payment(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = $this->paidCourse($instructor, 'Initiation Failure Notification Course');

        $provider = Mockery::mock(PaymentProvider::class);
        $provider->shouldReceive('name')->andReturn('sandbox');
        $provider->shouldReceive('initiate')->andThrow(new PaymentProviderException('Provider offline.'));
        $manager = Mockery::mock(PaymentProviderManager::class);
        $manager->shouldReceive('driver')->andReturn($provider);
        $this->app->instance(PaymentProviderManager::class, $manager);

        $this->withUser($student)->postJson('/api/v1/checkout', [
            'course_id' => $course->public_id,
        ])
            ->assertStatus(502)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'The payment provider could not complete the request.');

        $order = Order::query()->firstOrFail();
        $payment = Payment::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame('failed', $order->status->value);
        $this->assertSame('failed', $payment->status->value);
        $this->assertDatabaseCount('enrollments', 0);

        $notifications = $this->notificationsFor($student);
        $this->assertCount(1, $notifications);
        $notification = $notifications[0];
        $this->assertSame('payment.failed', $notification->data['event']);
        $this->assertSame('Payment failed', $notification->data['title']);
        $this->assertStringContainsString('Payment provider could not initiate the payment.', $notification->data['message']);
        $this->assertSame($order->public_id, $notification->data['metadata']['orderId']);
        $this->assertSame($payment->public_id, $notification->data['metadata']['paymentId']);
    }
}
