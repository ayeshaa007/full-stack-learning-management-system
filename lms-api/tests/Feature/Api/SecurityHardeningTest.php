<?php

namespace Tests\Feature\Api;

use App\Jobs\SendNotificationEmail;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use App\Notifications\EnrollmentConfirmedNotification;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function withUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test-token')->plainTextToken);
    }

    private function configureMail(): void
    {
        config([
            'notifications.email.enabled' => true,
            'notifications.email.queue' => false,
            'notifications.frontend_url' => 'https://lms.example.test',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.test',
            'mail.mailers.smtp.port' => 2525,
            'mail.from.address' => 'notifications@example.test',
        ]);
    }

    public function test_public_course_detail_omits_paid_lesson_content(): void
    {
        $course = Course::factory()->published()->create(['title' => 'Paid Course']);
        $module = CourseModule::factory()->for($course)->create(['title' => 'Module One', 'position' => 0]);
        $lesson = Lesson::factory()->for($module, 'module')->create([
            'title' => 'Secret Lesson',
            'content_type' => 'article',
            'content_url' => 'https://video.example.test/paid-video',
            'content_body' => 'PAID-CONTENT-BODY',
            'resource_url' => 'https://files.example.test/paid-resource.pdf',
            'position' => 0,
        ]);

        $response = $this->getJson('/api/v1/courses/'.$course->public_id);

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $course->public_id)
            ->assertJsonPath('data.modules.0.title', 'Module One')
            ->assertJsonPath('data.modules.0.lessons.0.id', $lesson->public_id)
            ->assertJsonPath('data.modules.0.lessons.0.title', 'Secret Lesson')
            ->assertJsonPath('data.modules.0.lessons.0.contentType', 'article')
            ->assertJsonMissingPath('data.modules.0.lessons.0.contentUrl')
            ->assertJsonMissingPath('data.modules.0.lessons.0.contentBody')
            ->assertJsonMissingPath('data.modules.0.lessons.0.resourceUrl');

        $this->assertStringNotContainsString('paid-video', (string) $response->getContent());
        $this->assertStringNotContainsString('PAID-CONTENT-BODY', (string) $response->getContent());
        $this->assertStringNotContainsString('paid-resource.pdf', (string) $response->getContent());
    }

    public function test_enrolled_student_course_content_includes_lesson_material(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = Course::factory()->published()->free()->for($instructor, 'instructor')->create();
        $module = CourseModule::factory()->for($course)->create();
        $lesson = Lesson::factory()->for($module, 'module')->create([
            'content_type' => 'article',
            'content_url' => 'https://video.example.test/enrolled-video',
            'content_body' => 'ENROLLED-CONTENT-BODY',
            'resource_url' => 'https://files.example.test/enrolled-resource.pdf',
        ]);
        Enrollment::factory()->for($student, 'user')->for($course, 'course')->create();

        $this->withUser($student)
            ->getJson('/api/v1/student/courses/'.$course->public_id.'/content')
            ->assertOk()
            ->assertJsonPath('data.course.modules.0.lessons.0.id', $lesson->public_id)
            ->assertJsonPath('data.course.modules.0.lessons.0.contentUrl', 'https://video.example.test/enrolled-video')
            ->assertJsonPath('data.course.modules.0.lessons.0.contentBody', 'ENROLLED-CONTENT-BODY')
            ->assertJsonPath('data.course.modules.0.lessons.0.resourceUrl', 'https://files.example.test/enrolled-resource.pdf');
    }

    public function test_instructor_course_view_keeps_lesson_material(): void
    {
        $instructor = User::factory()->instructor()->create();
        $course = Course::factory()->draft()->for($instructor, 'instructor')->create();
        $module = CourseModule::factory()->for($course)->create();
        $lesson = Lesson::factory()->for($module, 'module')->create([
            'content_type' => 'article',
            'content_url' => 'https://video.example.test/instructor-video',
            'content_body' => 'INSTRUCTOR-CONTENT-BODY',
            'resource_url' => 'https://files.example.test/instructor-resource.pdf',
        ]);

        $this->withUser($instructor)
            ->getJson('/api/v1/instructor/courses/'.$course->public_id)
            ->assertOk()
            ->assertJsonPath('data.modules.0.lessons.0.id', $lesson->public_id)
            ->assertJsonPath('data.modules.0.lessons.0.contentUrl', 'https://video.example.test/instructor-video')
            ->assertJsonPath('data.modules.0.lessons.0.contentBody', 'INSTRUCTOR-CONTENT-BODY')
            ->assertJsonPath('data.modules.0.lessons.0.resourceUrl', 'https://files.example.test/instructor-resource.pdf');
    }

    public function test_tokens_are_bounded_and_expired_tokens_are_rejected(): void
    {
        $this->assertSame(10080, config('sanctum.expiration'));

        $user = User::factory()->student()->create([
            'email' => 'expiry@example.com',
            'password' => Hash::make('Secret123'),
        ]);

        $login = $this->postJson('/api/v1/login', [
            'email' => 'expiry@example.com',
            'password' => 'Secret123',
        ])->assertOk();

        $token = $login->json('data.token');

        $this->withToken($token)->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->app['auth']->forgetGuards();
        DB::table('personal_access_tokens')
            ->where('tokenable_id', $user->id)
            ->update(['created_at' => now()->subMinutes(10081)->toDateTimeString()]);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/user')
            ->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated.',
                'data' => null,
            ]);
    }

    public function test_expired_tokens_are_pruned_while_active_tokens_remain(): void
    {
        $user = User::factory()->student()->create();
        $old = $user->createToken('old-token');
        $active = $user->createToken('active-token');

        DB::table('personal_access_tokens')
            ->where('id', $old->accessToken->id)
            ->update(['created_at' => now()->subDays(10)->toDateTimeString()]);

        $this->artisan('sanctum:prune-expired', ['--hours' => 24])->assertSuccessful();

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $old->accessToken->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $active->accessToken->id]);
    }

    public function test_public_catalog_routes_are_rate_limited_with_json_envelope(): void
    {
        config(['throttling.public_per_minute' => 2]);
        Category::factory()->create();

        $this->getJson('/api/v1/categories')->assertOk();
        $this->getJson('/api/v1/categories')->assertOk();

        $this->getJson('/api/v1/categories')
            ->assertStatus(429)
            ->assertJson([
                'success' => false,
                'message' => 'Too many requests. Please try again later.',
                'data' => null,
            ]);
    }

    public function test_authenticated_routes_are_rate_limited_per_user(): void
    {
        config(['throttling.authenticated_per_minute' => 2]);
        $first = User::factory()->student()->create();
        $second = User::factory()->student()->create();
        $firstToken = $first->createToken('first')->plainTextToken;
        $secondToken = $second->createToken('second')->plainTextToken;

        $this->withToken($firstToken)->getJson('/api/v1/user')->assertOk();
        $this->withToken($firstToken)->getJson('/api/v1/user')->assertOk();

        $this->withToken($firstToken)->getJson('/api/v1/user')
            ->assertStatus(429)
            ->assertJsonPath('success', false);

        $this->app['auth']->forgetGuards();
        $this->withToken($secondToken)->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('data.id', $second->id);
    }

    public function test_certificate_verification_is_rate_limited(): void
    {
        config(['throttling.certificate_per_minute' => 1]);

        $this->getJson('/api/v1/certificates/verify/not-a-real-code')->assertStatus(404);
        $this->getJson('/api/v1/certificates/verify/not-a-real-code')
            ->assertStatus(429)
            ->assertJsonPath('message', 'Too many requests. Please try again later.');
    }

    public function test_payment_webhooks_are_rate_limited(): void
    {
        config([
            'commerce.payment_provider' => 'sandbox',
            'commerce.providers.sandbox.webhook_secret' => 'testing-webhook-secret',
            'throttling.webhook_per_minute' => 1,
        ]);

        $server = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ];

        $this->call('POST', '/api/v1/payments/webhooks/sandbox', [], [], [], $server, '{}')
            ->assertStatus(401);
        $this->call('POST', '/api/v1/payments/webhooks/sandbox', [], [], [], $server, '{}')
            ->assertStatus(429);
    }

    public function test_database_queue_waits_for_transactions_to_commit(): void
    {
        $this->assertTrue((bool) config('queue.connections.database.after_commit'));
    }

    public function test_queued_email_job_has_retry_policy_and_rethrows_delivery_failures(): void
    {
        $this->configureMail();
        $student = User::factory()->student()->create();
        $job = new SendNotificationEmail(
            $student,
            new FailingMailEnrollmentNotification('course-1', 'Email Course', 'enrollment-fail-1'),
        );

        $this->assertSame(3, $job->tries);
        $this->assertSame([60, 300, 900], $job->backoff);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SMTP unavailable');
        $job->handle();
    }

    public function test_queued_email_dispatch_failure_does_not_block_in_app_notification(): void
    {
        $this->configureMail();
        config([
            'notifications.email.queue' => true,
            'queue.default' => 'sync',
        ]);
        $student = User::factory()->student()->create();

        $result = app(NotificationService::class)->notify(
            $student,
            new FailingMailEnrollmentNotification('course-1', 'Email Course', 'enrollment-fail-2'),
        );

        $this->assertTrue($result);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => $student->getMorphClass(),
            'notifiable_id' => $student->id,
        ]);
    }

    public function test_queued_email_is_discarded_when_transaction_rolls_back(): void
    {
        $this->configureMail();
        config([
            'notifications.email.queue' => true,
            'queue.default' => 'database',
        ]);
        $student = User::factory()->student()->create();

        try {
            DB::transaction(function () use ($student): void {
                app(NotificationService::class)->notify(
                    $student,
                    new EnrollmentConfirmedNotification('course-1', 'Email Course', 'enrollment-rollback'),
                );

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('rollback', $exception->getMessage());
        }

        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('jobs', 0);
    }
}

class FailingMailEnrollmentNotification extends EnrollmentConfirmedNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        throw new RuntimeException('SMTP unavailable');
    }
}
