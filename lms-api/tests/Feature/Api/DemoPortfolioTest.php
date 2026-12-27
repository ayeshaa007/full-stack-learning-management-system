<?php

namespace Tests\Feature\Api;

use App\Enums\CourseStatus;
use App\Enums\LessonContentType;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseAnswer;
use App\Models\CourseModule;
use App\Models\CourseQuestion;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Program;
use App\Models\User;
use Database\Seeders\DemoPortfolioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoPortfolioTest extends TestCase
{
    use RefreshDatabase;

    private function withUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test-token')->plainTextToken);
    }

    private function demoUser(string $email): User
    {
        return User::query()->where('email', $email)->firstOrFail();
    }

    public function test_demo_portfolio_seeder_is_idempotent_and_preserves_existing_records(): void
    {
        $realStudent = User::factory()->student()->create([
            'name' => 'Real Student',
            'email' => 'real.student@example.com',
            'password' => 'RealStudent123',
        ]);
        $realInstructor = User::factory()->instructor()->create([
            'name' => 'Real Instructor',
            'email' => 'real.instructor@example.com',
            'password' => 'RealTeacher123',
        ]);
        $customCategory = Category::factory()->create([
            'name' => 'Custom Web Category',
            'slug' => 'web-development',
            'icon' => 'W',
        ]);
        $realCourse = Course::factory()->published()->for($customCategory)->for($realInstructor, 'instructor')->create([
            'title' => 'Existing Real Course',
            'price_cents' => 7900,
        ]);

        $this->seed(DemoPortfolioSeeder::class);

        $this->assertSame('Real Student', $realStudent->fresh()->name);
        $this->assertTrue(Hash::check('RealStudent123', $realStudent->fresh()->password));
        $this->assertFalse($realStudent->fresh()->isDemoAccount());
        $this->assertSame('Real Instructor', $realInstructor->fresh()->name);
        $this->assertSame('Custom Web Category', $customCategory->fresh()->name);
        $this->assertSame('W', $customCategory->fresh()->icon);
        $this->assertSame('Existing Real Course', $realCourse->fresh()->title);
        $this->assertSame(7900, $realCourse->fresh()->price_cents);

        $student = $this->demoUser(User::DEMO_STUDENT_EMAIL);
        $teacher = $this->demoUser(User::DEMO_TEACHER_EMAIL);
        $admin = $this->demoUser(User::DEMO_ADMIN_EMAIL);

        $this->assertTrue($student->isDemoAccount());
        $this->assertTrue($student->isStudent());
        $this->assertTrue($student->isActive());
        $this->assertNotNull($student->email_verified_at);
        $this->assertTrue(Hash::check('demostu1234', $student->password));

        $this->assertTrue($teacher->isDemoAccount());
        $this->assertTrue($teacher->isInstructor());
        $this->assertTrue($teacher->isActive());
        $this->assertTrue(Hash::check('demotea1234', $teacher->password));

        $this->assertTrue($admin->isDemoAccount());
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->isDemoAdmin());
        $this->assertTrue($admin->isActive());
        $this->assertTrue(Hash::check('demoadm1234', $admin->password));

        $this->assertSame('computing-engineering', $student->faculty?->slug);
        $this->assertSame('computer-science', $student->department?->slug);
        $this->assertSame('bsc-computer-science', $student->program?->slug);
        $this->assertSame('DEMO-STU-2026-001', $student->academic_identifier);

        $this->assertSame('computing-engineering', $teacher->faculty?->slug);
        $this->assertSame('software-engineering', $teacher->department?->slug);
        $this->assertNull($teacher->program_id);
        $this->assertSame('DEMO-INS-2026-001', $teacher->academic_identifier);

        $this->assertNull($admin->faculty_id);
        $this->assertNull($admin->department_id);
        $this->assertNull($admin->program_id);

        $this->assertSame(6, Category::query()->count());
        $this->assertSame('Custom Web Category', Category::query()->where('slug', 'web-development')->value('name'));

        $this->assertDatabaseCount('institutions', 1);
        $this->assertDatabaseCount('faculties', 3);
        $this->assertDatabaseCount('departments', 4);
        $this->assertDatabaseCount('programs', 5);
        $this->assertDatabaseCount('academic_sessions', 1);
        $this->assertDatabaseCount('semesters', 2);

        $demoCourses = Course::query()->where('instructor_id', $teacher->id)->orderBy('id')->get();
        $this->assertCount(9, $demoCourses);
        $this->assertSame(18, CourseModule::query()->whereIn('course_id', $demoCourses->pluck('id'))->count());
        $this->assertSame(36, Lesson::query()->whereIn('course_module_id', CourseModule::query()->whereIn('course_id', $demoCourses->pluck('id'))->pluck('id'))->count());

        $this->assertSame(3, Enrollment::query()->where('user_id', $student->id)->count());
        $this->assertSame(6, LessonCompletion::query()->count());
        $this->assertSame(2, CourseReview::query()->where('user_id', $student->id)->count());
        $this->assertSame(2, CourseQuestion::query()->where('user_id', $student->id)->count());
        $this->assertSame(2, CourseAnswer::query()->where('user_id', $teacher->id)->count());
        $this->assertSame(0, Order::query()->whereIn('user_id', User::demoAccountIds())->count());
        $this->assertSame(0, Payment::query()->whereIn('user_id', User::demoAccountIds())->count());
        $this->assertSame(0, Certificate::query()->whereIn('user_id', User::demoAccountIds())->count());

        foreach ($demoCourses as $course) {
            $fresh = $course->fresh([
                'category',
                'faculty',
                'department',
                'program',
                'semester.academicSession',
                'modules.lessons',
            ]);

            $this->assertSame(CourseStatus::Published, $fresh->status);
            $this->assertNotNull($fresh->published_at);
            $this->assertSame(0, $fresh->price_cents);
            $this->assertFalse((bool) $fresh->requires_enrollment_approval);
            $this->assertNotNull($fresh->category_id);
            $this->assertNotNull($fresh->faculty_id);
            $this->assertNotNull($fresh->department_id);
            $this->assertNotNull($fresh->program_id);
            $this->assertNotNull($fresh->semester_id);
            $this->assertSame($fresh->program->department_id, $fresh->department_id);
            $this->assertSame($fresh->department->faculty_id, $fresh->faculty_id);
            $this->assertNotNull($fresh->course_code);
            $this->assertNotEmpty($fresh->title);
            $this->assertNotEmpty($fresh->description);
            $this->assertMatchesRegularExpression('#^/images/courses/[a-z0-9-]+\.jpg$#', $fresh->thumbnail);
            $this->assertFileExists(public_path(ltrim($fresh->thumbnail, '/')));

            $this->assertCount(2, $fresh->modules);
            foreach ($fresh->modules as $module) {
                $this->assertNotEmpty($module->title);
                $this->assertCount(2, $module->lessons);

                foreach ($module->lessons as $lesson) {
                    $this->assertNotEmpty($lesson->title);
                    $this->assertInstanceOf(LessonContentType::class, $lesson->content_type);
                    if ($lesson->content_type === LessonContentType::Video) {
                        $this->assertNotEmpty($lesson->content_url);
                    } else {
                        $this->assertSame(LessonContentType::Article, $lesson->content_type);
                        $this->assertNotEmpty($lesson->content_body);
                    }
                }
            }
        }

        $this->assertSame(9, $demoCourses->pluck('thumbnail')->unique()->count());

        $enrollments = Enrollment::query()->where('user_id', $student->id)->get();
        $this->assertCount(3, $enrollments);
        foreach ($enrollments as $enrollment) {
            $this->assertSame('approved', $enrollment->approval_status);
            $this->assertSame('active', $enrollment->status->value);
        }

        $this->assertSame(3, LessonCompletion::query()->where('enrollment_id', $enrollments->firstWhere('course_id', $demoCourses->firstWhere('course_code', 'DEMO-WEB-101')->id)->id)->count());

        $snapshot = [
            'users' => User::query()->count(),
            'categories' => Category::query()->count(),
            'courses' => Course::query()->count(),
            'modules' => CourseModule::query()->count(),
            'lessons' => Lesson::query()->count(),
            'enrollments' => Enrollment::query()->count(),
            'completions' => LessonCompletion::query()->count(),
            'reviews' => CourseReview::query()->count(),
            'questions' => CourseQuestion::query()->count(),
            'answers' => CourseAnswer::query()->count(),
            'orders' => Order::query()->count(),
            'payments' => Payment::query()->count(),
        ];

        $this->seed(DemoPortfolioSeeder::class);

        foreach ($snapshot as $table => $count) {
            $modelCount = match ($table) {
                'users' => User::query()->count(),
                'categories' => Category::query()->count(),
                'courses' => Course::query()->count(),
                'modules' => CourseModule::query()->count(),
                'lessons' => Lesson::query()->count(),
                'enrollments' => Enrollment::query()->count(),
                'completions' => LessonCompletion::query()->count(),
                'reviews' => CourseReview::query()->count(),
                'questions' => CourseQuestion::query()->count(),
                'answers' => CourseAnswer::query()->count(),
                'orders' => Order::query()->count(),
                'payments' => Payment::query()->count(),
            };

            $this->assertSame($count, $modelCount, "Re-seeding changed the {$table} count.");
        }

        $this->assertSame('Custom Web Category', $customCategory->fresh()->name);
        $this->assertSame('Real Student', $realStudent->fresh()->name);
        $this->assertSame(5, User::query()->count());
        $this->assertSame(10, Course::query()->count());
    }

    public function test_demo_accounts_can_log_in_and_courses_are_discoverable_with_valid_thumbnails(): void
    {
        $this->seed(DemoPortfolioSeeder::class);

        foreach ([
            [User::DEMO_STUDENT_EMAIL, 'demostu1234', 'student'],
            [User::DEMO_TEACHER_EMAIL, 'demotea1234', 'instructor'],
            [User::DEMO_ADMIN_EMAIL, 'demoadm1234', 'admin'],
        ] as [$email, $password, $role]) {
            $this->flushHeaders();
            $this->app['auth']->forgetGuards();

            $response = $this->postJson('/api/v1/login', [
                'email' => $email,
                'password' => $password,
            ]);

            $response
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.user.email', $email)
                ->assertJsonPath('data.user.role', $role)
                ->assertJsonPath('data.user.isDemo', true);

            $this->assertNotEmpty($response->json('data.token'));
        }

        $catalog = $this->getJson('/api/v1/courses?per_page=20');
        $catalog
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.pagination.total', 9);

        $items = collect($catalog->json('data.items'));
        $this->assertCount(9, $items);
        foreach ($items as $item) {
            $this->assertStringStartsWith(url('/images/courses/'), $item['thumbnail']);
            $this->assertStringEndsWith('.jpg', $item['thumbnail']);
            $this->assertSame(0, $item['priceCents']);
            $this->assertSame('published', $item['status']);
        }

        $webCourse = Course::query()->where('course_code', 'DEMO-WEB-101')->firstOrFail();
        $detail = $this->getJson('/api/v1/courses/'.$webCourse->public_id);
        $detail
            ->assertOk()
            ->assertJsonPath('data.title', 'Modern Web Development Foundations')
            ->assertJsonPath('data.thumbnail', url('/images/courses/modern-web-development-foundations.jpg'))
            ->assertJsonPath('data.instructor.name', 'Demo Instructor')
            ->assertJsonPath('data.category.slug', 'web-development')
            ->assertJsonPath('data.program.code', 'BSC-SE')
            ->assertJsonCount(2, 'data.modules')
            ->assertJsonCount(2, 'data.modules.0.lessons')
            ->assertJsonPath('data.modulesCount', 2)
            ->assertJsonPath('data.lessonsCount', 4);

        $imagePath = public_path(ltrim($webCourse->thumbnail, '/'));
        $this->assertFileExists($imagePath);
        $this->assertSame('image/jpeg', mime_content_type($imagePath));

        $student = $this->demoUser(User::DEMO_STUDENT_EMAIL);
        $this->withUser($student)
            ->getJson('/api/v1/student/enrollments')
            ->assertOk()
            ->assertJsonCount(3, 'data.items');

        $this->withUser($student)
            ->getJson('/api/v1/student/courses/'.$webCourse->public_id.'/content')
            ->assertOk()
            ->assertJsonPath('data.progress.completedLessons', 3)
            ->assertJsonPath('data.course.modules.0.lessons.0.contentUrl', 'https://www.youtube.com/watch?v=UB1O30fR-EE');

        $teacher = $this->demoUser(User::DEMO_TEACHER_EMAIL);
        $this->withUser($teacher)
            ->getJson('/api/v1/instructor/courses?per_page=20')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 9);

        $admin = $this->demoUser(User::DEMO_ADMIN_EMAIL);
        $this->withUser($admin)
            ->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.users.total', 3)
            ->assertJsonPath('data.courses.total', 9)
            ->assertJsonPath('data.enrollments.total', 3);
    }

    public function test_demo_admin_is_scoped_and_read_only_while_real_admin_keeps_full_access(): void
    {
        $this->seed(DemoPortfolioSeeder::class);

        $demoAdmin = $this->demoUser(User::DEMO_ADMIN_EMAIL);
        $demoStudent = $this->demoUser(User::DEMO_STUDENT_EMAIL);
        $demoTeacher = $this->demoUser(User::DEMO_TEACHER_EMAIL);

        $realAdmin = User::factory()->admin()->create(['email' => 'real.admin@example.com']);
        $realStudent = User::factory()->student()->create(['email' => 'real.person@example.com']);
        $realInstructor = User::factory()->instructor()->create(['email' => 'real.teacher@example.com']);
        $realCourse = Course::factory()->published()->for($realInstructor, 'instructor')->create([
            'title' => 'Real Instructor Course',
            'category_id' => Category::query()->where('slug', 'web-development')->value('id'),
        ]);
        $program = Program::query()->where('slug', 'bsc-computer-science')->firstOrFail();
        $realCourse->forceFill([
            'program_id' => $program->id,
            'department_id' => $program->department_id,
            'faculty_id' => $program->department->faculty_id,
        ])->save();
        $realOrder = Order::factory()->for($realStudent, 'user')->create(['course_id' => $realCourse->id]);

        $demoCourse = Course::query()->where('course_code', 'DEMO-WEB-101')->firstOrFail();
        $category = Category::query()->where('slug', 'web-development')->firstOrFail();

        $this->withUser($demoAdmin)
            ->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.users.total', 3)
            ->assertJsonPath('data.users.byRole.student', 1)
            ->assertJsonPath('data.users.byRole.instructor', 1)
            ->assertJsonPath('data.users.byRole.admin', 1)
            ->assertJsonPath('data.courses.total', 9)
            ->assertJsonPath('data.enrollments.total', 3)
            ->assertJsonPath('data.orders.total', 0)
            ->assertJsonPath('data.payments.total', 0)
            ->assertJsonPath('data.revenue.verifiedCents', 0);

        $users = $this->withUser($demoAdmin)->getJson('/api/v1/admin/users?per_page=50')->assertOk();
        $this->assertCount(3, $users->json('data.items'));
        $this->assertEqualsCanonicalizing(
            User::demoEmails(),
            collect($users->json('data.items'))->pluck('email')->all(),
        );

        $this->withUser($demoAdmin)->getJson('/api/v1/admin/users/'.$demoStudent->id)->assertOk();
        $this->withUser($demoAdmin)->getJson('/api/v1/admin/users/'.$realStudent->id)->assertStatus(403);
        $this->withUser($demoAdmin)
            ->patchJson('/api/v1/admin/users/'.$demoStudent->id.'/status', ['status' => 'inactive'])
            ->assertStatus(403);
        $this->withUser($demoAdmin)
            ->patchJson('/api/v1/admin/users/'.$realStudent->id.'/status', ['status' => 'inactive'])
            ->assertStatus(403);

        $courses = $this->withUser($demoAdmin)->getJson('/api/v1/admin/courses?per_page=50')->assertOk();
        $this->assertCount(9, $courses->json('data.items'));
        $this->assertNotContains($realCourse->public_id, collect($courses->json('data.items'))->pluck('id')->all());
        $this->withUser($demoAdmin)->getJson('/api/v1/admin/courses/'.$demoCourse->public_id)->assertOk();
        $this->withUser($demoAdmin)->getJson('/api/v1/admin/courses/'.$realCourse->public_id)->assertStatus(403);
        $this->withUser($demoAdmin)
            ->patchJson('/api/v1/admin/courses/'.$demoCourse->public_id.'/status', ['status' => 'draft'])
            ->assertStatus(403);
        $this->withUser($demoAdmin)
            ->patchJson('/api/v1/admin/courses/'.$demoCourse->public_id, ['title' => 'Tampered'])
            ->assertStatus(403);
        $this->withUser($demoAdmin)
            ->patchJson('/api/v1/admin/courses/'.$realCourse->public_id, ['title' => 'Tampered'])
            ->assertStatus(403);

        $categories = $this->withUser($demoAdmin)->getJson('/api/v1/admin/categories?per_page=50')->assertOk();
        $webCategory = collect($categories->json('data.items'))->firstWhere('slug', 'web-development');
        $this->assertSame(2, $webCategory['coursesCount']);
        $this->assertSame(2, $webCategory['publishedCoursesCount']);

        $this->withUser($demoAdmin)
            ->postJson('/api/v1/admin/categories', ['name' => 'Not Allowed'])
            ->assertStatus(403);
        $this->withUser($demoAdmin)
            ->putJson('/api/v1/admin/categories/'.$category->id, ['name' => 'Not Allowed'])
            ->assertStatus(403);
        $this->withUser($demoAdmin)
            ->deleteJson('/api/v1/admin/categories/'.$category->id)
            ->assertStatus(403);

        $this->withUser($demoAdmin)->getJson('/api/v1/admin/orders')->assertStatus(403);
        $this->withUser($demoAdmin)->getJson('/api/v1/admin/orders/'.$realOrder->public_id)->assertStatus(403);
        $this->withUser($demoAdmin)->getJson('/api/v1/admin/enrollments')->assertStatus(403);
        $this->withUser($demoAdmin)->getJson('/api/v1/admin/permissions')->assertStatus(403);
        $this->withUser($demoAdmin)->getJson('/api/v1/admin/analytics/overview')->assertStatus(403);
        $this->withUser($demoAdmin)->getJson('/api/v1/admin/activity-logs')->assertStatus(403);
        $this->withUser($demoAdmin)->getJson('/api/v1/admin/calendar-events')->assertStatus(403);

        $this->withUser($demoAdmin)->getJson('/api/v1/admin/academic/faculties')->assertOk();
        $programs = $this->withUser($demoAdmin)->getJson('/api/v1/admin/academic/programs')->assertOk();
        $csProgram = collect($programs->json('data.items'))->firstWhere('slug', 'bsc-computer-science');
        $this->assertSame(2, $csProgram['coursesCount']);

        $this->withUser($demoAdmin)
            ->postJson('/api/v1/admin/academic/faculties', ['name' => 'Blocked Faculty', 'code' => 'BLK', 'slug' => 'blocked'])
            ->assertStatus(403);
        $this->withUser($demoAdmin)
            ->patchJson('/api/v1/admin/users/'.$demoStudent->id.'/academic', [
                'academic_identifier' => 'CHANGED',
            ])
            ->assertStatus(403);
        $this->withUser($demoAdmin)
            ->postJson('/api/v1/admin/courses/'.$demoCourse->public_id.'/allocate', [
                'program_id' => $program->public_id,
            ])
            ->assertStatus(403);

        $this->withUser($demoAdmin)
            ->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.courses.total', 9);
        $this->assertSame(3, User::query()->whereIn('email', User::demoEmails())->count());
        $this->assertTrue($demoStudent->fresh()->isActive());
        $this->assertTrue($demoTeacher->fresh()->isActive());
        $this->assertSame('Real Instructor Course', $realCourse->fresh()->title);

        $this->withUser($realAdmin)
            ->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.users.total', 6)
            ->assertJsonPath('data.courses.total', 10)
            ->assertJsonPath('data.orders.total', 1);

        $allUsers = $this->withUser($realAdmin)->getJson('/api/v1/admin/users?per_page=50')->assertOk();
        $this->assertCount(6, $allUsers->json('data.items'));
        $this->withUser($realAdmin)->getJson('/api/v1/admin/users/'.$realStudent->id)->assertOk();
        $this->withUser($realAdmin)->getJson('/api/v1/admin/orders')->assertOk();
        $this->withUser($realAdmin)->getJson('/api/v1/admin/enrollments')->assertOk();

        $realPrograms = $this->withUser($realAdmin)->getJson('/api/v1/admin/academic/programs')->assertOk();
        $realCsProgram = collect($realPrograms->json('data.items'))->firstWhere('slug', 'bsc-computer-science');
        $this->assertSame(3, $realCsProgram['coursesCount']);

        $this->withUser($realAdmin)
            ->postJson('/api/v1/admin/categories', ['name' => 'Real Category'])
            ->assertCreated();
    }
}
