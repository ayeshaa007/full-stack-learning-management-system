<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstructorAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_instructor_analytics_returns_real_students_and_revenue(): void
    {
        config(['commerce.currency' => 'USD']);

        $instructor = User::factory()->instructor()->create();
        $otherInstructor = User::factory()->instructor()->create();
        $studentOne = User::factory()->student()->create(['name' => 'Amina Student']);
        $studentTwo = User::factory()->student()->create(['name' => 'Bilal Student']);
        $category = Category::factory()->create();
        $course = Course::factory()->published()->for($instructor, 'instructor')->for($category)->create([
            'title' => 'Applied Web Engineering',
            'price_cents' => 4999,
        ]);
        $otherCourse = Course::factory()->published()->for($otherInstructor, 'instructor')->for($category)->create([
            'price_cents' => 9999,
        ]);

        Enrollment::factory()->for($studentOne, 'user')->for($course, 'course')->create();
        Enrollment::factory()->completed()->for($studentTwo, 'user')->for($course, 'course')->create();

        $paidOrder = Order::factory()->paid()->for($studentOne, 'user')->create([
            'course_id' => $course->id,
            'currency' => 'USD',
            'total_cents' => 4999,
        ]);
        Payment::factory()->for($paidOrder, 'order')->succeeded()->create([
            'user_id' => $studentOne->id,
            'currency' => 'USD',
            'amount_cents' => 4999,
        ]);
        $otherOrder = Order::factory()->paid()->for($studentOne, 'user')->create([
            'course_id' => $otherCourse->id,
            'currency' => 'USD',
            'total_cents' => 9999,
        ]);
        Payment::factory()->for($otherOrder, 'order')->succeeded()->create([
            'user_id' => $studentOne->id,
            'currency' => 'USD',
            'amount_cents' => 9999,
        ]);

        $token = $instructor->createToken('test-token')->plainTextToken;
        $response = $this->withToken($token)->getJson('/api/v1/instructor/analytics');

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Instructor analytics retrieved successfully.')
            ->assertJsonPath('data.stats.totalCourses', 1)
            ->assertJsonPath('data.stats.publishedCourses', 1)
            ->assertJsonPath('data.stats.totalEnrollments', 2)
            ->assertJsonPath('data.stats.uniqueStudents', 2)
            ->assertJsonPath('data.stats.completedEnrollments', 1)
            ->assertJsonPath('data.stats.totalRevenueCents', 4999)
            ->assertJsonPath('data.courses.0.title', 'Applied Web Engineering')
            ->assertJsonPath('data.courses.0.enrollmentsCount', 2)
            ->assertJsonPath('data.courses.0.completedEnrollments', 1)
            ->assertJsonPath('data.courses.0.revenueCents', 4999)
            ->assertJsonCount(2, 'data.students')
            ->assertJsonCount(2, 'data.recentStudents');
    }

    public function test_students_and_guests_cannot_access_instructor_analytics(): void
    {
        $this->getJson('/api/v1/instructor/analytics')->assertUnauthorized();

        $student = User::factory()->student()->create();
        $token = $student->createToken('test-token')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/instructor/analytics')
            ->assertForbidden();
    }
}
