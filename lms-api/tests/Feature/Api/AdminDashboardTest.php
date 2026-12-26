<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseQuestion;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function withUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test-token')->plainTextToken);
    }

    public function test_dashboard_returns_real_persisted_statistics_and_recent_activity(): void
    {
        config(['commerce.currency' => 'USD']);
        $this->freezeTime();

        $admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
        $instructor = User::factory()->instructor()->create(['name' => 'Ian Instructor']);
        $student = User::factory()->student()->create(['name' => 'Sam Student']);
        $inactiveStudent = User::factory()->student()->inactive()->create(['name' => 'Inactive Student']);

        $category = Category::factory()->create(['name' => 'Engineering']);
        $published = Course::factory()->published()->for($instructor, 'instructor')->for($category)->create([
            'title' => 'Published Course',
            'price_cents' => 4999,
        ]);
        $draft = Course::factory()->draft()->for($instructor, 'instructor')->for($category)->create([
            'title' => 'Draft Course',
        ]);

        Enrollment::factory()->for($student, 'user')->for($published, 'course')->create();
        Enrollment::factory()->completed()->for($inactiveStudent, 'user')->for($published, 'course')->create();

        $paidOrder = Order::factory()->paid()->for($student, 'user')->create([
            'course_id' => $published->id,
            'currency' => 'USD',
            'total_cents' => 4999,
        ]);
        $pendingOrder = Order::factory()->for($student, 'user')->create([
            'course_id' => $published->id,
        ]);
        Order::factory()->failed()->for($student, 'user')->create([
            'course_id' => $published->id,
        ]);

        $usdPayment = Payment::factory()->for($paidOrder, 'order')->succeeded()->create([
            'user_id' => $student->id,
            'currency' => 'USD',
            'amount_cents' => 4999,
        ]);
        $usdPayment->forceFill(['created_at' => now()->addMinute()])->save();
        $eurOrder = Order::factory()->paid()->for($student, 'user')->create([
            'course_id' => $published->id,
            'currency' => 'EUR',
            'total_cents' => 1000,
        ]);
        Payment::factory()->for($eurOrder, 'order')->succeeded()->create([
            'user_id' => $student->id,
            'currency' => 'EUR',
            'amount_cents' => 1000,
        ]);
        Payment::factory()->for($pendingOrder, 'order')->create([
            'user_id' => $student->id,
            'currency' => 'USD',
            'amount_cents' => 1000,
        ]);
        Payment::factory()->for($pendingOrder, 'order')->failed()->create([
            'user_id' => $student->id,
            'currency' => 'USD',
            'amount_cents' => 9999,
        ]);

        $review = CourseReview::factory()->create([
            'course_id' => $published->id,
            'user_id' => $student->id,
            'rating' => 5,
        ]);
        $review->forceFill(['created_at' => now()->addMinutes(2)])->save();

        $question = CourseQuestion::factory()->create([
            'course_id' => $published->id,
            'user_id' => $student->id,
        ]);
        $question->forceFill(['created_at' => now()->addMinutes(3)])->save();

        $response = $this->withUser($admin)->getJson('/api/v1/admin/dashboard');

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Admin dashboard retrieved successfully.')
            ->assertJsonPath('data.users.total', 4)
            ->assertJsonPath('data.users.active', 3)
            ->assertJsonPath('data.users.inactive', 1)
            ->assertJsonPath('data.users.byRole.admin', 1)
            ->assertJsonPath('data.users.byRole.instructor', 1)
            ->assertJsonPath('data.users.byRole.student', 2)
            ->assertJsonPath('data.courses.total', 2)
            ->assertJsonPath('data.courses.byStatus.published', 1)
            ->assertJsonPath('data.courses.byStatus.draft', 1)
            ->assertJsonPath('data.enrollments.total', 2)
            ->assertJsonPath('data.enrollments.byStatus.active', 1)
            ->assertJsonPath('data.enrollments.byStatus.completed', 1)
            ->assertJsonPath('data.orders.total', 4)
            ->assertJsonPath('data.orders.byStatus.paid', 2)
            ->assertJsonPath('data.orders.byStatus.pending', 1)
            ->assertJsonPath('data.orders.byStatus.failed', 1)
            ->assertJsonPath('data.orders.byStatus.cancelled', 0)
            ->assertJsonPath('data.payments.total', 4)
            ->assertJsonPath('data.payments.byStatus.succeeded', 2)
            ->assertJsonPath('data.payments.byStatus.pending', 1)
            ->assertJsonPath('data.payments.byStatus.failed', 1)
            ->assertJsonPath('data.payments.byStatus.cancelled', 0)
            ->assertJsonPath('data.revenue.currency', 'USD')
            ->assertJsonPath('data.revenue.verifiedCents', 4999)
            ->assertJsonPath('data.revenue.verifiedPaymentsCount', 1);

        $byCurrency = collect($response->json('data.revenue.byCurrency'))->keyBy('currency');
        $this->assertSame(4999, $byCurrency['USD']['verifiedCents']);
        $this->assertSame(1, $byCurrency['USD']['paymentsCount']);
        $this->assertSame(1000, $byCurrency['EUR']['verifiedCents']);
        $this->assertSame(1, $byCurrency['EUR']['paymentsCount']);

        $activityTypes = collect($response->json('data.recentActivity'))->pluck('type');
        $this->assertTrue($activityTypes->contains('review_created'));
        $this->assertTrue($activityTypes->contains('question_created'));
        $this->assertTrue($activityTypes->contains('payment_recorded'));
        $this->assertTrue($activityTypes->contains('enrollment_created'));
        $this->assertTrue($activityTypes->contains('course_created'));
        $this->assertTrue($activityTypes->contains('user_registered'));
        $this->assertLessThanOrEqual(12, count($response->json('data.recentActivity')));
        $this->assertNotNull($draft->id);
    }
}
