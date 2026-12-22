<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 11 release-validation journeys.
 *
 * Each test drives the real HTTP API through isolated SQLite test data:
 * public/auth boundaries, instructor publishing, free enrollment and learning,
 * reviews/Q&A/certificates/notifications, paid sandbox checkout/webhooks,
 * admin operations, account deactivation, and token expiry.
 */
class ReleaseJourneyTest extends TestCase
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

        return $this->withToken($user->createToken('release-journey-token')->plainTextToken);
    }

    private function withGuest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders();
    }

    private function withBearer(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  list<array<string, mixed>>  $lessons
     * @return array{courseId: string, moduleId: string, lessonIds: list<string>}
     */
    private function createPublishedCourseViaApi(
        User $instructor,
        Category $category,
        array $overrides = [],
        array $lessons = [],
    ): array {
        $base = array_merge([
            'title' => 'Journey Course',
            'description' => 'Journey course description.',
            'thumbnail' => 'https://example.com/thumb.jpg',
            'category_id' => $category->id,
            'level' => 'Beginner',
            'start_date' => now()->addDays(10)->toDateString(),
            'price_cents' => 0,
            'status' => 'draft',
        ], $overrides);

        $created = $this->withUser($instructor)
            ->postJson('/api/v1/instructor/courses', $base)
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft');

        $courseId = $created->json('data.id');

        // Draft courses never leak into the public detail endpoint.
        $this->withGuest()->getJson('/api/v1/courses/'.$courseId)->assertStatus(404);

        $module = $this->withUser($instructor)
            ->postJson('/api/v1/instructor/courses/'.$courseId.'/modules', [
                'title' => 'Module One',
                'description' => 'Core lessons',
                'duration' => '20 min',
            ])
            ->assertCreated();

        $moduleId = $module->json('data.id');

        if ($lessons === []) {
            $lessons = [[
                'title' => 'Lesson One',
                'content_type' => 'article',
                'content_body' => 'Journey lesson body',
            ]];
        }

        $lessonIds = [];
        foreach ($lessons as $index => $lesson) {
            $payload = array_merge([
                'title' => 'Lesson '.($index + 1),
                'content_type' => 'article',
                'content_body' => 'Journey body '.($index + 1),
                'duration' => '5 min',
            ], $lesson);

            $createdLesson = $this->withUser($instructor)
                ->postJson('/api/v1/instructor/courses/'.$courseId.'/modules/'.$moduleId.'/lessons', $payload)
                ->assertCreated();

            $lessonIds[] = $createdLesson->json('data.id');
        }

        $this->withUser($instructor)
            ->putJson('/api/v1/instructor/courses/'.$courseId, [
                'status' => 'published',
                'title' => $base['title'],
                'description' => $base['description'],
                'thumbnail' => $base['thumbnail'],
                'category_id' => $base['category_id'],
                'level' => $base['level'],
                'start_date' => $base['start_date'],
                'price_cents' => $base['price_cents'],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        return [
            'courseId' => $courseId,
            'moduleId' => $moduleId,
            'lessonIds' => $lessonIds,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function deliverWebhook(array $payload, ?string $secret = self::WEBHOOK_SECRET): TestResponse
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $timestamp = now()->timestamp;
        $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret ?? self::WEBHOOK_SECRET);

        return $this->withGuest()->call(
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

    /**
     * @return array<string, mixed>
     */
    private function paymentEventPayload(string $eventId, string $type, string $providerPaymentId, int $amountCents): array
    {
        return [
            'id' => $eventId,
            'type' => $type,
            'data' => [
                'payment_id' => $providerPaymentId,
                'amount_cents' => $amountCents,
                'currency' => 'USD',
            ],
        ];
    }

    public function test_public_health_registration_login_role_guards_and_logout_journey(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.api_version', 'v1');

        $student = $this->postJson('/api/v1/register', [
            'name' => 'Release Student',
            'email' => 'release.student@example.test',
            'password' => 'Release123',
            'role' => 'student',
        ])->assertCreated()
            ->assertJsonPath('data.user.role', 'student')
            ->assertJsonPath('data.tokenType', 'Bearer');

        $studentToken = $student->json('data.token');
        $this->assertIsString($studentToken);

        $this->withBearer($studentToken)
            ->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('data.email', 'release.student@example.test')
            ->assertJsonPath('data.role', 'student')
            ->assertJsonMissingPath('data.password');

        // Public registration can never create an administrator.
        $this->withGuest()->postJson('/api/v1/register', [
            'name' => 'Would Be Admin',
            'email' => 'not.admin@example.test',
            'password' => 'Release123',
            'role' => 'admin',
        ])->assertStatus(422)->assertJsonPath('success', false);

        $instructor = $this->withGuest()->postJson('/api/v1/register', [
            'name' => 'Release Instructor',
            'email' => 'release.instructor@example.test',
            'password' => 'Release123',
            'role' => 'instructor',
        ])->assertCreated()->assertJsonPath('data.user.role', 'instructor');
        $instructorToken = $instructor->json('data.token');

        $this->withGuest()->getJson('/api/v1/student/dashboard')
            ->assertStatus(401)
            ->assertJson(['success' => false, 'message' => 'Unauthenticated.', 'data' => null]);
        $this->withGuest()->getJson('/api/v1/admin/dashboard')->assertStatus(401);

        $this->withBearer($studentToken)->getJson('/api/v1/instructor/courses')
            ->assertStatus(403)
            ->assertJsonPath('success', false);
        $this->withBearer($studentToken)->getJson('/api/v1/admin/dashboard')
            ->assertStatus(403)
            ->assertJsonPath('success', false);
        $this->withBearer($instructorToken)->getJson('/api/v1/student/dashboard')
            ->assertStatus(403)
            ->assertJsonPath('success', false);
        $this->withBearer($instructorToken)->postJson('/api/v1/checkout', [])
            ->assertStatus(403)
            ->assertJsonPath('success', false);

        // Logout revokes only the current bearer token.
        $this->withBearer($studentToken)->postJson('/api/v1/logout')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', null);

        $this->withGuest()->withToken($studentToken)->getJson('/api/v1/user')
            ->assertStatus(401)
            ->assertJson(['success' => false, 'message' => 'Unauthenticated.', 'data' => null]);

        // The instructor's separate session remains valid.
        $this->withGuest()->withToken($instructorToken)->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('data.role', 'instructor');
    }

    public function test_instructor_publishes_free_course_and_student_completes_full_learning_journey(): void
    {
        $category = Category::factory()->create([
            'name' => 'Release Web',
            'slug' => 'release-web',
            'icon' => 'R',
        ]);
        $instructor = User::factory()->instructor()->create(['name' => 'Release Instructor']);
        $otherInstructor = User::factory()->instructor()->create(['name' => 'Other Instructor']);
        $student = User::factory()->student()->create([
            'name' => 'Release Student',
            'email' => 'free.student@example.test',
        ]);
        $otherStudent = User::factory()->student()->create(['name' => 'Other Student']);

        $related = Course::factory()->published()->free()
            ->for($instructor, 'instructor')
            ->for($category)
            ->create([
                'title' => 'Related Web Course',
                'description' => 'Another published web course for discovery checks.',
                'level' => 'Beginner',
            ]);

        $draft = Course::factory()->draft()->free()
            ->for($instructor, 'instructor')
            ->for($category)
            ->create(['title' => 'Hidden Draft Release Course']);

        $created = $this->createPublishedCourseViaApi(
            $instructor,
            $category,
            [
                'title' => 'Free Release Course',
                'description' => 'Complete free release validation course.',
                'level' => 'Beginner',
                'price_cents' => 0,
            ],
            [
                [
                    'title' => 'Welcome Lesson',
                    'content_type' => 'article',
                    'content_body' => 'FREE-BODY-ONE',
                ],
                [
                    'title' => 'Second Lesson',
                    'content_type' => 'article',
                    'content_body' => 'FREE-BODY-TWO',
                ],
            ],
        );

        $courseId = $created['courseId'];
        $lessonOne = $created['lessonIds'][0];
        $lessonTwo = $created['lessonIds'][1];

        // Public discovery: categories, catalog search/filters, suggestions and related courses.
        $categories = $this->withGuest()->getJson('/api/v1/categories')->assertOk()->json('data');
        $releaseCategory = collect($categories)->firstWhere('slug', 'release-web');
        $this->assertNotNull($releaseCategory);
        $this->assertSame(2, $releaseCategory['coursesCount']);

        $catalog = $this->withGuest()
            ->getJson('/api/v1/courses?category=release-web&level=Beginner&price_type=free&sort=title_asc')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2);
        $catalogIds = collect($catalog->json('data.items'))->pluck('id')->all();
        $this->assertContains($courseId, $catalogIds);
        $this->assertContains($related->public_id, $catalogIds);
        $this->assertNotContains($draft->public_id, $catalogIds);
        $this->assertStringNotContainsString('Hidden Draft Release Course', $catalog->getContent());

        $search = $this->withGuest()->getJson('/api/v1/courses?search=Free%20Release')->assertOk();
        $this->assertSame($courseId, collect($search->json('data.items'))->first()['id'] ?? null);

        $suggestions = $this->withGuest()
            ->getJson('/api/v1/search/suggestions?q=Free%20Release&limit=5')
            ->assertOk()
            ->json('data.suggestions');
        $this->assertTrue(collect($suggestions)->contains(
            fn (array $item): bool => $item['type'] === 'course' && $item['courseId'] === $courseId
        ));

        $relatedResponse = $this->withGuest()
            ->getJson('/api/v1/courses/'.$courseId.'/related?limit=6')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $related->public_id);
        $this->assertContains('sameCategory', $relatedResponse->json('data.items.0.matchReasons'));

        // Public detail hides paid lesson material while exposing curriculum metadata.
        $detail = $this->withGuest()->getJson('/api/v1/courses/'.$courseId)
            ->assertOk()
            ->assertJsonPath('data.modules.0.lessons.0.id', $lessonOne)
            ->assertJsonMissingPath('data.modules.0.lessons.0.contentBody')
            ->assertJsonMissingPath('data.modules.0.lessons.0.contentUrl')
            ->assertJsonMissingPath('data.modules.0.lessons.0.resourceUrl');
        $this->assertStringNotContainsString('FREE-BODY-ONE', $detail->getContent());

        // Enrollment authorization and duplicate protection.
        $this->withGuest()->postJson('/api/v1/courses/'.$courseId.'/enroll')->assertStatus(401);
        $this->withUser($instructor)->postJson('/api/v1/courses/'.$courseId.'/enroll')->assertStatus(403);

        $enrollment = $this->withUser($student)
            ->postJson('/api/v1/courses/'.$courseId.'/enroll')
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.progress.completedLessons', 0)
            ->assertJsonPath('data.progress.totalLessons', 2);
        $enrollmentId = $enrollment->json('data.id');

        $this->withUser($student)->postJson('/api/v1/courses/'.$courseId.'/enroll')
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        // Non-enrolled students cannot read content, notes or post reviews/questions.
        $this->withUser($otherStudent)->getJson('/api/v1/student/courses/'.$courseId.'/content')
            ->assertStatus(403);
        $this->withUser($otherStudent)->getJson('/api/v1/student/lessons/'.$lessonOne.'/notes')
            ->assertStatus(403);

        // Enrolled content exposes lesson material and progress.
        $content = $this->withUser($student)
            ->getJson('/api/v1/student/courses/'.$courseId.'/content')
            ->assertOk()
            ->assertJsonPath('data.course.modules.0.lessons.0.contentBody', 'FREE-BODY-ONE')
            ->assertJsonPath('data.course.modules.0.lessons.1.contentBody', 'FREE-BODY-TWO')
            ->assertJsonPath('data.progress.completedLessons', 0);
        $this->assertSame($enrollmentId, $content->json('data.enrollment.id'));

        // Personal notes and discussions.
        $note = $this->withUser($student)
            ->postJson('/api/v1/student/lessons/'.$lessonOne.'/notes', [
                'content' => 'Remember the API envelope.',
                'user_id' => $otherStudent->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.content', 'Remember the API envelope.')
            ->assertJsonPath('data.lessonId', $lessonOne);

        $this->withUser($student)->getJson('/api/v1/student/lessons/'.$lessonOne.'/notes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $note->json('data.id'));
        $this->withUser($otherStudent)->getJson('/api/v1/student/lessons/'.$lessonOne.'/notes')
            ->assertStatus(403);

        $discussion = $this->withUser($student)
            ->postJson('/api/v1/student/courses/'.$courseId.'/discussions', [
                'content' => 'Welcome thread',
                'lesson_id' => $lessonOne,
            ])
            ->assertCreated()
            ->assertJsonPath('data.content', 'Welcome thread')
            ->assertJsonPath('data.lessonId', $lessonOne)
            ->assertJsonPath('data.canEdit', true);

        $this->withUser($otherStudent)
            ->putJson('/api/v1/student/discussions/'.$discussion->json('data.id'), ['content' => 'Hijack'])
            ->assertStatus(403);

        // Server-side progress and completion.
        $this->withUser($student)->postJson('/api/v1/student/lessons/'.$lessonOne.'/complete')
            ->assertOk()
            ->assertJsonPath('data.progress.completedLessons', 1)
            ->assertJsonPath('data.progress.progressPercent', 50);

        $this->withUser($student)->getJson('/api/v1/student/courses/'.$courseId.'/progress')
            ->assertOk()
            ->assertJsonPath('data.completedLessons', 1)
            ->assertJsonPath('data.totalLessons', 2);

        $this->withUser($student)->postJson('/api/v1/student/lessons/'.$lessonTwo.'/complete')
            ->assertOk()
            ->assertJsonPath('data.progress.completedLessons', 2)
            ->assertJsonPath('data.progress.progressPercent', 100)
            ->assertJsonPath('data.progress.status', 'completed');

        // Dashboard statistics and personalized recommendations from own activity.
        $this->withUser($student)->getJson('/api/v1/student/dashboard')
            ->assertOk()
            ->assertJsonPath('data.stats.totalEnrollments', 1)
            ->assertJsonPath('data.stats.completedEnrollments', 1)
            ->assertJsonPath('data.enrollments.0.progress.status', 'completed');

        $recommendations = $this->withUser($student)
            ->getJson('/api/v1/student/recommendations?limit=5')
            ->assertOk()
            ->assertJsonPath('data.personalized', true)
            ->assertJsonPath('data.strategy', 'activity_based')
            ->assertJsonPath('data.signals.enrolledCourses', 1)
            ->assertJsonPath('data.signals.completedLessons', 2);
        $recommendedIds = collect($recommendations->json('data.items'))->pluck('id')->all();
        $this->assertContains($related->public_id, $recommendedIds);
        $this->assertNotContains($courseId, $recommendedIds);

        $this->withUser($otherStudent)->getJson('/api/v1/student/recommendations?limit=2')
            ->assertOk()
            ->assertJsonPath('data.personalized', false)
            ->assertJsonPath('data.strategy', 'popular');

        // Reviews: enrolled student only, public summary uses server aggregates.
        $this->withUser($otherStudent)
            ->postJson('/api/v1/student/courses/'.$courseId.'/reviews', [
                'rating' => 1,
                'content' => 'Not enrolled',
            ])
            ->assertStatus(403);

        $review = $this->withUser($student)
            ->postJson('/api/v1/student/courses/'.$courseId.'/reviews', [
                'rating' => 5,
                'content' => 'Clear and practical.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.courseId', $courseId)
            ->assertJsonPath('data.canEdit', true);
        $reviewId = $review->json('data.id');

        $this->withGuest()->getJson('/api/v1/courses/'.$courseId.'/reviews')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.summary.averageRating', 5)
            ->assertJsonPath('data.summary.reviewsCount', 1)
            ->assertJsonMissingPath('data.items.0.author.email');

        $this->withGuest()->getJson('/api/v1/courses/'.$courseId)
            ->assertOk()
            ->assertJsonPath('data.ratingAverage', 5)
            ->assertJsonPath('data.reviewsCount', 1);

        $this->withUser($student)->putJson('/api/v1/student/reviews/'.$reviewId, [
            'rating' => 4,
            'content' => 'Updated after completing all lessons.',
        ])->assertOk()->assertJsonPath('data.rating', 4);

        // Q&A: enrolled student asks, only owning instructor answers.
        $question = $this->withUser($student)
            ->postJson('/api/v1/student/courses/'.$courseId.'/questions', [
                'title' => 'How do lessons unlock?',
                'content' => 'Are all lessons available immediately?',
            ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'How do lessons unlock?')
            ->assertJsonPath('data.canEdit', true);
        $questionId = $question->json('data.id');

        $this->withUser($otherInstructor)
            ->postJson('/api/v1/instructor/questions/'.$questionId.'/answers', [
                'content' => 'Not my course',
            ])
            ->assertStatus(403);

        $this->withUser($instructor)
            ->postJson('/api/v1/instructor/questions/'.$questionId.'/answers', [
                'content' => 'All lessons are available immediately after enrollment.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.questionId', $questionId)
            ->assertJsonPath('data.author.name', 'Release Instructor');

        $this->withUser($instructor)->getJson('/api/v1/instructor/questions?course='.$courseId)
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $questionId)
            ->assertJsonPath('data.items.0.answers.0.content', 'All lessons are available immediately after enrollment.');

        $this->withGuest()->getJson('/api/v1/courses/'.$courseId.'/questions')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $questionId)
            ->assertJsonPath('data.items.0.answers.0.author.name', 'Release Instructor')
            ->assertJsonMissingPath('data.items.0.author.email')
            ->assertJsonMissingPath('data.items.0.answers.0.author.email');

        // Completion-verified certificate, PDF download and public verification.
        $certificates = $this->withUser($student)->getJson('/api/v1/student/certificates')
            ->assertOk()
            ->assertJsonCount(1, 'data');
        $certificate = $certificates->json('data.0');
        $this->assertSame('Release Student', $certificate['studentName']);
        $this->assertSame('Free Release Course', $certificate['courseTitle']);
        $this->assertSame('Release Instructor', $certificate['instructorName']);
        $this->assertStringStartsWith('CERT-', $certificate['certificateNumber']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{48}$/', $certificate['verificationCode']);

        $download = $this->withUser($student)
            ->get('/api/v1/student/certificates/'.$certificate['id'].'/download')
            ->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $download->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', (string) $download->getContent());
        $this->withUser($otherStudent)
            ->get('/api/v1/student/certificates/'.$certificate['id'].'/download')
            ->assertStatus(403);

        $verification = $this->withGuest()
            ->getJson('/api/v1/certificates/verify/'.$certificate['verificationCode'])
            ->assertOk()
            ->assertJsonPath('data.verified', true)
            ->assertJsonPath('data.studentName', 'Release Student')
            ->assertJsonPath('data.courseTitle', 'Free Release Course')
            ->assertJsonMissingPath('data.id')
            ->assertJsonMissingPath('data.studentEmail');
        $this->assertStringNotContainsString('free.student@example.test', $verification->getContent());

        $this->withGuest()->getJson('/api/v1/certificates/verify/not-a-real-code')
            ->assertStatus(404)
            ->assertJsonPath('success', false);

        // Notifications are generated for enrollment, answer and certificate.
        $notifications = $this->withUser($student)
            ->getJson('/api/v1/notifications?per_page=50')
            ->assertOk();
        $studentEvents = collect($notifications->json('data.items'))->pluck('event')->all();
        $this->assertContains('enrollment.confirmed', $studentEvents);
        $this->assertContains('answer.created', $studentEvents);
        $this->assertContains('certificate.issued', $studentEvents);
        $this->assertGreaterThanOrEqual(3, $notifications->json('data.unreadCount'));
        foreach ($notifications->json('data.items') as $item) {
            $this->assertTrue($item['actionUrl'] === null || str_starts_with((string) $item['actionUrl'], '/'));
        }

        $notificationId = $notifications->json('data.items.0.id');
        $this->withUser($otherStudent)
            ->postJson('/api/v1/notifications/'.$notificationId.'/read')
            ->assertStatus(403);
        $this->withUser($otherStudent)
            ->deleteJson('/api/v1/notifications/'.$notificationId)
            ->assertStatus(403);

        $this->withUser($student)->postJson('/api/v1/notifications/'.$notificationId.'/read')
            ->assertOk();
        $this->withUser($student)->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unreadCount', $notifications->json('data.unreadCount') - 1);

        $this->withUser($student)->postJson('/api/v1/notifications/read-all')->assertOk();
        $this->withUser($student)->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unreadCount', 0);
        $this->withUser($student)->deleteJson('/api/v1/notifications/'.$notificationId)->assertOk();

        // Instructor received the new-question notification.
        $instructorEvents = collect(
            $this->withUser($instructor)->getJson('/api/v1/notifications?per_page=50')->assertOk()->json('data.items')
        )->pluck('event')->all();
        $this->assertContains('question.created', $instructorEvents);
    }

    public function test_paid_sandbox_checkout_coupon_webhook_and_order_journey(): void
    {
        $category = Category::factory()->create(['name' => 'Release Commerce', 'slug' => 'release-commerce']);
        $instructor = User::factory()->instructor()->create(['name' => 'Commerce Instructor']);
        $student = User::factory()->student()->create([
            'name' => 'Commerce Student',
            'email' => 'commerce.student@example.test',
        ]);
        $otherStudent = User::factory()->student()->create();

        $created = $this->createPublishedCourseViaApi(
            $instructor,
            $category,
            [
                'title' => 'Paid Release Course',
                'description' => 'Complete paid release validation course.',
                'price_cents' => 5000,
            ],
            [[
                'title' => 'Paid Lesson',
                'content_type' => 'article',
                'content_body' => 'PAID-BODY-SECRET',
            ]],
        );
        $courseId = $created['courseId'];
        $lessonId = $created['lessonIds'][0];

        Coupon::factory()->percentage(20)->create([
            'code' => 'RELEASE20',
            'description' => '20 percent release discount',
        ]);

        // Public paid course metadata is visible but lesson content is redacted.
        $detail = $this->withGuest()->getJson('/api/v1/courses/'.$courseId)
            ->assertOk()
            ->assertJsonPath('data.priceCents', 5000)
            ->assertJsonMissingPath('data.modules.0.lessons.0.contentBody');
        $this->assertStringNotContainsString('PAID-BODY-SECRET', $detail->getContent());

        // Direct free enrollment is refused for paid courses and grants no access.
        $this->withUser($student)->postJson('/api/v1/courses/'.$courseId.'/enroll')
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->withUser($student)->getJson('/api/v1/student/courses/'.$courseId.'/content')
            ->assertStatus(403);

        // Non-students cannot use commerce endpoints.
        $this->withUser($instructor)->postJson('/api/v1/student/coupons/validate', [
            'course_id' => $courseId,
            'coupon_code' => 'RELEASE20',
        ])->assertStatus(403);

        // Coupon preview is server-calculated and does not reserve usage.
        $this->withUser($student)->postJson('/api/v1/student/coupons/validate', [
            'course_id' => $courseId,
            'coupon_code' => ' release20 ',
        ])->assertOk()
            ->assertJsonPath('data.subtotalCents', 5000)
            ->assertJsonPath('data.discountCents', 1000)
            ->assertJsonPath('data.totalCents', 4000)
            ->assertJsonPath('data.coupon.code', 'RELEASE20');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('coupon_redemptions', 0);

        $checkout = $this->withUser($student)->postJson('/api/v1/checkout', [
            'course_id' => $courseId,
            'coupon_code' => 'release20',
            'idempotency_key' => 'release-checkout-key-1',
            // Client-side manipulation must be ignored.
            'subtotal_cents' => 1,
            'discount_cents' => 5000,
            'total_cents' => 1,
            'currency' => 'EUR',
            'status' => 'paid',
        ]);

        $checkout->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.subtotalCents', 5000)
            ->assertJsonPath('data.discountCents', 1000)
            ->assertJsonPath('data.totalCents', 4000)
            ->assertJsonPath('data.couponCode', 'RELEASE20')
            ->assertJsonPath('data.items.0.courseId', $courseId)
            ->assertJsonPath('data.payments.0.provider', 'sandbox')
            ->assertJsonPath('data.payments.0.status', 'pending')
            ->assertJsonPath('data.payments.0.amountCents', 4000)
            ->assertJsonPath('data.payments.0.checkoutUrl', null);

        $orderId = $checkout->json('data.id');
        $providerPaymentId = $checkout->json('data.payments.0.providerPaymentId');
        $this->assertStringStartsWith('sbx_', (string) $providerPaymentId);

        // Idempotent replay returns the same pending order without extra rows.
        $this->withUser($student)->postJson('/api/v1/checkout', [
            'course_id' => $courseId,
            'coupon_code' => 'release20',
            'idempotency_key' => 'release-checkout-key-1',
        ])->assertOk()
            ->assertJsonPath('data.id', $orderId)
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('enrollments', 0);

        $this->withUser($student)->getJson('/api/v1/student/orders?status=pending')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $orderId);
        $this->withUser($otherStudent)->getJson('/api/v1/student/orders/'.$orderId)
            ->assertStatus(403);
        $this->withUser($otherStudent)->postJson('/api/v1/student/orders/'.$orderId.'/cancel')
            ->assertStatus(403);

        // Pending payment grants no course access.
        $this->withUser($student)->getJson('/api/v1/student/courses/'.$courseId.'/content')
            ->assertStatus(403);

        // Invalid signature is rejected before storing an event or changing state.
        $successPayload = $this->paymentEventPayload(
            'evt_release_paid_1',
            'payment.succeeded',
            (string) $providerPaymentId,
            4000,
        );
        $this->deliverWebhook($successPayload, 'wrong-secret')
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Invalid webhook signature.');
        $this->assertDatabaseCount('payment_events', 0);
        $this->assertDatabaseHas('orders', ['public_id' => $orderId, 'status' => 'pending']);
        $this->assertDatabaseCount('enrollments', 0);

        // Verified signed success webhook pays the order and enrolls once.
        $this->deliverWebhook($successPayload)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.received', true)
            ->assertJsonPath('data.duplicate', false)
            ->assertJsonPath('data.processed', true);

        $this->assertDatabaseHas('orders', ['public_id' => $orderId, 'status' => 'paid']);
        $this->assertDatabaseHas('payments', [
            'provider_payment_id' => $providerPaymentId,
            'status' => 'succeeded',
            'amount_cents' => 4000,
        ]);
        $this->assertDatabaseCount('enrollments', 1);

        $order = $this->withUser($student)->getJson('/api/v1/student/orders/'.$orderId)
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.totalCents', 4000)
            ->assertJsonPath('data.payments.0.status', 'succeeded');
        $this->assertNotNull($order->json('data.paidAt'));

        $content = $this->withUser($student)->getJson('/api/v1/student/courses/'.$courseId.'/content')
            ->assertOk()
            ->assertJsonPath('data.course.modules.0.lessons.0.id', $lessonId)
            ->assertJsonPath('data.course.modules.0.lessons.0.contentBody', 'PAID-BODY-SECRET');
        $this->assertSame('active', $content->json('data.enrollment.status'));

        // Replaying the identical webhook is acknowledged without duplicating enrollment.
        $this->deliverWebhook($successPayload)
            ->assertOk()
            ->assertJsonPath('data.received', true)
            ->assertJsonPath('data.duplicate', true)
            ->assertJsonPath('data.processed', true);
        $this->assertDatabaseCount('enrollments', 1);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);

        // A paid order can no longer be cancelled.
        $this->withUser($student)->postJson('/api/v1/student/orders/'.$orderId.'/cancel')
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $events = collect(
            $this->withUser($student)->getJson('/api/v1/notifications?per_page=50')->assertOk()->json('data.items')
        )->pluck('event')->all();
        $this->assertContains('payment.succeeded', $events);
    }

    public function test_admin_operations_account_deactivation_and_read_only_finance_journey(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Release Admin']);
        $instructor = User::factory()->instructor()->create(['name' => 'Managed Instructor']);
        $student = User::factory()->student()->create([
            'name' => 'Managed Student',
            'email' => 'managed.student@example.test',
            'password' => 'Managed123',
        ]);
        $category = Category::factory()->create([
            'name' => 'Managed Category',
            'slug' => 'managed-category',
        ]);

        $course = Course::factory()->draft()
            ->for($instructor, 'instructor')
            ->for($category)
            ->create([
                'title' => 'Managed Draft Course',
                'description' => 'Complete draft for admin publishing.',
                'thumbnail' => 'https://example.com/managed.jpg',
                'level' => 'Beginner',
                'start_date' => now()->addDays(14)->toDateString(),
                'price_cents' => 0,
            ]);
        $module = CourseModule::factory()->for($course, 'course')->create(['title' => 'Managed Module']);
        Lesson::factory()->for($module, 'module')->create([
            'title' => 'Managed Lesson',
            'content_type' => 'article',
            'content_body' => 'MANAGED-BODY',
        ]);

        $order = Order::factory()->for($student, 'user')->create([
            'course_id' => $course->id,
            'customer_name' => $student->name,
            'customer_email' => $student->email,
        ]);

        // Role boundaries on admin endpoints.
        $this->withUser($student)->getJson('/api/v1/admin/dashboard')->assertStatus(403);
        $this->withUser($instructor)->getJson('/api/v1/admin/users')->assertStatus(403);
        $this->withGuest()->getJson('/api/v1/admin/orders')->assertStatus(401);

        // Dashboard statistics come from persisted records.
        $this->withUser($admin)->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.users.byRole.student', 1)
            ->assertJsonPath('data.users.byRole.instructor', 1)
            ->assertJsonPath('data.users.byRole.admin', 1)
            ->assertJsonPath('data.courses.byStatus.draft', 1)
            ->assertJsonPath('data.orders.total', 1)
            ->assertJsonPath('data.revenue.currency', 'USD')
            ->assertJsonPath('data.revenue.verifiedCents', 0);

        // User inspection, search, self-protection and deactivation with token revocation.
        $this->withUser($admin)->getJson('/api/v1/admin/users?search=Managed%20Student')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.email', 'managed.student@example.test')
            ->assertJsonPath('data.items.0.status', 'active');

        $studentToken = $student->createToken('managed-session')->plainTextToken;
        $this->withBearer($studentToken)->getJson('/api/v1/user')->assertOk();

        $this->withUser($admin)->patchJson('/api/v1/admin/users/'.$admin->id.'/status', [
            'status' => 'inactive',
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'You cannot deactivate your own account.');

        $this->withUser($admin)->patchJson('/api/v1/admin/users/'.$student->id.'/status', [
            'status' => 'inactive',
        ])->assertOk()
            ->assertJsonPath('data.status', 'inactive')
            ->assertJsonPath('data.isActive', false);

        $this->assertDatabaseHas('users', ['id' => $student->id, 'is_active' => false]);
        $this->assertNotNull($student->fresh()->deactivated_at);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $student->id,
            'tokenable_type' => User::class,
        ]);

        $this->withGuest()->withToken($studentToken)->getJson('/api/v1/user')
            ->assertStatus(401)
            ->assertJson(['success' => false, 'message' => 'Unauthenticated.', 'data' => null]);

        $this->withGuest()->postJson('/api/v1/login', [
            'email' => 'managed.student@example.test',
            'password' => 'Managed123',
        ])->assertStatus(403)
            ->assertJsonPath('message', 'Your account has been deactivated.');

        $this->withUser($admin)->patchJson('/api/v1/admin/users/'.$student->id.'/status', [
            'status' => 'active',
        ])->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.isActive', true);

        $this->withGuest()->postJson('/api/v1/login', [
            'email' => 'managed.student@example.test',
            'password' => 'Managed123',
        ])->assertOk();

        // Admin course management: publish draft, moderate content, unpublish.
        $this->withUser($admin)->getJson('/api/v1/admin/courses?status=draft')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $course->public_id);

        $this->withUser($admin)->getJson('/api/v1/admin/courses/'.$course->public_id)
            ->assertOk()
            ->assertJsonPath('data.modules.0.title', 'Managed Module')
            ->assertJsonPath('data.modules.0.lessons.0.title', 'Managed Lesson');

        $this->withUser($admin)->patchJson('/api/v1/admin/courses/'.$course->public_id.'/status', [
            'status' => 'published',
        ])->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->withGuest()->getJson('/api/v1/courses/'.$course->public_id)
            ->assertOk()
            ->assertJsonPath('data.title', 'Managed Draft Course');

        $this->withUser($admin)->patchJson('/api/v1/admin/courses/'.$course->public_id, [
            'title' => 'Managed Published Course',
            'description' => 'Moderated by admin.',
        ])->assertOk()
            ->assertJsonPath('data.title', 'Managed Published Course');

        $this->withUser($admin)->patchJson('/api/v1/admin/courses/'.$course->public_id.'/status', [
            'status' => 'draft',
        ])->assertOk()
            ->assertJsonPath('data.status', 'draft');

        $this->withGuest()->getJson('/api/v1/courses/'.$course->public_id)->assertStatus(404);

        $instructorEvents = collect(
            $this->withUser($instructor)->getJson('/api/v1/notifications?per_page=50')->assertOk()->json('data.items')
        )->pluck('event')->all();
        $this->assertContains('course.published', $instructorEvents);
        $this->assertContains('course.moderated', $instructorEvents);
        $this->assertContains('course.unpublished', $instructorEvents);

        // Category CRUD and dependency-protected deletion.
        $createdCategory = $this->withUser($admin)->postJson('/api/v1/admin/categories', [
            'name' => 'Release Ops',
            'icon' => 'ops',
        ])->assertCreated()
            ->assertJsonPath('data.slug', 'release-ops')
            ->assertJsonPath('data.coursesCount', 0);
        $newCategoryId = $createdCategory->json('data.id');

        $this->withUser($admin)->putJson('/api/v1/admin/categories/'.$newCategoryId, [
            'name' => 'Release Operations',
            'icon' => 'gear',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Release Operations')
            ->assertJsonPath('data.icon', 'gear');

        // In-use category cannot be deleted while the course references it.
        $this->withUser($admin)->deleteJson('/api/v1/admin/categories/'.$category->id)
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->withUser($admin)->deleteJson('/api/v1/admin/categories/'.$newCategoryId)
            ->assertOk()
            ->assertJsonPath('success', true);

        // Admin finance is read-only: list/search/detail only, policy denies mutation.
        $orders = $this->withUser($admin)->getJson('/api/v1/admin/orders?search='.urlencode($order->order_reference))
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $order->public_id);

        $this->withUser($admin)->getJson('/api/v1/admin/orders/'.$order->public_id)
            ->assertOk()
            ->assertJsonPath('data.id', $order->public_id);
        $this->assertSame($order->order_reference, $orders->json('data.items.0.reference'));
        $this->assertFalse(Gate::forUser($admin)->allows('modify', $order));
        $this->assertFalse(Gate::forUser($admin)->allows('delete', $order));
        $this->withUser($admin)->postJson('/api/v1/student/orders/'.$order->public_id.'/cancel')
            ->assertStatus(403);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'pending']);
    }

    public function test_expired_bearer_token_is_rejected_with_standard_error_envelope(): void
    {
        config(['sanctum.expiration' => 60]);

        $user = User::factory()->student()->create([
            'email' => 'expiring.student@example.test',
            'password' => \Illuminate\Support\Facades\Hash::make('Release123'),
        ]);

        $login = $this->postJson('/api/v1/login', [
            'email' => 'expiring.student@example.test',
            'password' => 'Release123',
        ])->assertOk();
        $token = $login->json('data.token');

        $this->withBearer($token)->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        // Move the stored token beyond the configured 60-minute lifetime.
        DB::table('personal_access_tokens')
            ->where('tokenable_id', $user->id)
            ->update(['created_at' => now()->subMinutes(61)->toDateTimeString()]);

        $this->withGuest()->withToken($token)->getJson('/api/v1/user')
            ->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated.',
                'data' => null,
            ]);

        $this->assertDatabaseCount('enrollments', 0);
    }
}
