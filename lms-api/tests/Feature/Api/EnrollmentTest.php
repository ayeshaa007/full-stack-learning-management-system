<?php

namespace Tests\Feature\Api;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentTest extends TestCase
{
    use RefreshDatabase;

    private function withUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test-token')->plainTextToken);
    }

    public function test_student_can_enroll_in_a_published_free_course_and_duplicates_are_prevented(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $otherStudent = User::factory()->student()->create();
        $course = Course::factory()->published()->free()->for($instructor, 'instructor')->create();
        $draftCourse = Course::factory()->draft()->free()->for($instructor, 'instructor')->create();

        $response = $this->withUser($student)->postJson('/api/v1/courses/'.$course->public_id.'/enroll', [
            'user_id' => $otherStudent->id,
            'course_id' => 999,
            'status' => 'completed',
            'progressPercent' => 100,
            'completed_at' => now()->toISOString(),
            'public_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        ]);

        $response
            ->assertCreated()
            ->assertJson([
                'success' => true,
                'message' => 'Enrolled in course successfully.',
                'data' => [
                    'status' => 'active',
                    'completedAt' => null,
                    'course' => [
                        'id' => $course->public_id,
                        'title' => $course->title,
                    ],
                    'progress' => [
                        'completedLessons' => 0,
                        'progressPercent' => 0,
                    ],
                ],
            ]);

        $enrollmentId = $response->json('data.id');
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $enrollmentId);
        $this->assertNotSame('01ARZ3NDEKTSV4RRFFQ69G5FAV', $enrollmentId);

        $this->assertDatabaseHas('enrollments', [
            'public_id' => $enrollmentId,
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'active',
            'completed_at' => null,
        ]);
        $this->assertDatabaseCount('enrollments', 1);

        // Duplicate enrollment is rejected without creating a second record.
        $this->withUser($student)->postJson('/api/v1/courses/'.$course->public_id.'/enroll')
            ->assertStatus(409)
            ->assertJson([
                'success' => false,
                'message' => 'You are already enrolled in this course.',
                'data' => null,
            ]);
        $this->assertDatabaseCount('enrollments', 1);

        // Draft courses cannot be enrolled in.
        $this->withUser($student)->postJson('/api/v1/courses/'.$draftCourse->public_id.'/enroll')
            ->assertStatus(404)
            ->assertJson(['success' => false, 'data' => null]);
        $this->assertDatabaseCount('enrollments', 1);
    }

    public function test_only_students_can_enroll_and_paid_courses_are_not_enrollable_yet(): void
    {
        $instructor = User::factory()->instructor()->create();
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();
        $paidCourse = Course::factory()->published()->for($instructor, 'instructor')->create([
            'price_cents' => 4999,
        ]);

        // Guest receives the standard 401 envelope.
        $this->postJson('/api/v1/courses/'.$paidCourse->public_id.'/enroll')
            ->assertStatus(401)
            ->assertJson(['success' => false, 'message' => 'Unauthenticated.', 'data' => null]);

        foreach ([$instructor, $admin] as $user) {
            $this->withUser($user)->postJson('/api/v1/courses/'.$paidCourse->public_id.'/enroll')
                ->assertStatus(403)
                ->assertJson(['success' => false, 'data' => null]);
        }

        $this->withUser($student)->postJson('/api/v1/courses/'.$paidCourse->public_id.'/enroll')
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);
        $this->assertStringContainsString(
            'Paid course enrollment is not available yet.',
            (string) $this->withUser($student)
                ->postJson('/api/v1/courses/'.$paidCourse->public_id.'/enroll')
                ->json('message')
        );

        $this->withUser($student)->postJson('/api/v1/courses/01ARZ3NDEKTSV4RRFFQ69G5FAV/enroll')
            ->assertStatus(404);

        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_student_lists_views_and_dashboards_only_own_enrollments(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $otherStudent = User::factory()->student()->create();
        $courseOne = Course::factory()->published()->free()->for($instructor, 'instructor')->create(['title' => 'First Course']);
        $courseTwo = Course::factory()->published()->free()->for($instructor, 'instructor')->create(['title' => 'Second Course']);
        $otherCourse = Course::factory()->published()->free()->for($instructor, 'instructor')->create(['title' => 'Other Course']);

        $this->withUser($student)->postJson('/api/v1/courses/'.$courseOne->public_id.'/enroll')->assertCreated();
        $this->withUser($student)->postJson('/api/v1/courses/'.$courseTwo->public_id.'/enroll')->assertCreated();

        $otherEnrollment = Enrollment::factory()
            ->for($otherStudent, 'user')
            ->for($otherCourse, 'course')
            ->create();

        $list = $this->withUser($student)->getJson('/api/v1/student/enrollments?per_page=1');

        $list->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Enrollments retrieved successfully.')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.pagination.perPage', 1)
            ->assertJsonPath('data.items.0.course.title', 'Second Course');

        $filtered = $this->withUser($student)
            ->getJson('/api/v1/student/enrollments?course='.$courseOne->public_id.'&status=active');
        $filtered->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.course.id', $courseOne->public_id)
            ->assertJsonPath('data.items.0.progress.status', 'active');

        $this->withUser($student)->getJson('/api/v1/student/enrollments?status=invalid')
            ->assertStatus(422);
        $this->withUser($student)->getJson('/api/v1/student/enrollments?course=not-a-course')
            ->assertStatus(422);

        $ownEnrollment = Enrollment::query()->where('user_id', $student->id)->where('course_id', $courseOne->id)->firstOrFail();

        $this->withUser($student)->getJson('/api/v1/student/enrollments/'.$ownEnrollment->public_id)
            ->assertOk()
            ->assertJsonPath('data.id', $ownEnrollment->public_id)
            ->assertJsonPath('data.course.title', 'First Course');

        $this->withUser($student)->getJson('/api/v1/student/enrollments/'.$otherEnrollment->public_id)
            ->assertStatus(403)
            ->assertJson(['success' => false, 'data' => null]);
        $this->withUser($student)->getJson('/api/v1/student/enrollments/01ARZ3NDEKTSV4RRFFQ69G5FAV')
            ->assertStatus(404);

        $dashboard = $this->withUser($student)->getJson('/api/v1/student/dashboard');
        $dashboard->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Student dashboard retrieved successfully.')
            ->assertJsonPath('data.stats.totalEnrollments', 2)
            ->assertJsonPath('data.stats.activeEnrollments', 2)
            ->assertJsonPath('data.stats.completedEnrollments', 0)
            ->assertJsonCount(2, 'data.enrollments');

        $ids = collect($dashboard->json('data.enrollments'))->pluck('id');
        $this->assertTrue($ids->contains($ownEnrollment->public_id));
        $this->assertFalse($ids->contains($otherEnrollment->public_id));

        $otherDashboard = $this->withUser($otherStudent)->getJson('/api/v1/student/dashboard');
        $otherDashboard->assertOk()
            ->assertJsonPath('data.stats.totalEnrollments', 1)
            ->assertJsonCount(1, 'data.enrollments')
            ->assertJsonPath('data.enrollments.0.id', $otherEnrollment->public_id);
    }

    public function test_non_students_and_guests_are_blocked_from_student_enrollment_endpoints(): void
    {
        $instructor = User::factory()->instructor()->create();
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();
        $course = Course::factory()->published()->free()->for($instructor, 'instructor')->create();
        $enrollment = Enrollment::factory()->for($student, 'user')->for($course, 'course')->create();

        $this->getJson('/api/v1/student/enrollments')->assertStatus(401);
        $this->getJson('/api/v1/student/dashboard')->assertStatus(401);

        foreach ([$instructor, $admin] as $user) {
            $this->withUser($user)->getJson('/api/v1/student/enrollments')->assertStatus(403);
            $this->withUser($user)->getJson('/api/v1/student/dashboard')->assertStatus(403);
            $this->withUser($user)->getJson('/api/v1/student/enrollments/'.$enrollment->public_id)->assertStatus(403);
            $this->withUser($user)->getJson('/api/v1/student/courses/'.$course->public_id.'/content')->assertStatus(403);
            $this->withUser($user)->getJson('/api/v1/student/courses/'.$course->public_id.'/progress')->assertStatus(403);
        }

        $this->withUser($student)->getJson('/api/v1/student/enrollments')
            ->assertOk()
            ->assertJsonPath('data.items.0.status', EnrollmentStatus::Active->value);
    }
}
