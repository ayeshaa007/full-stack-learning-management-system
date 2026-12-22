<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Course;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AdminAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function withUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test-token')->plainTextToken);
    }

    private function withGuest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders();
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function adminReadEndpoints(Course $course, Category $category, Order $order, User $user): array
    {
        return [
            ['GET', '/api/v1/admin/dashboard'],
            ['GET', '/api/v1/admin/users'],
            ['GET', '/api/v1/admin/users/'.$user->id],
            ['GET', '/api/v1/admin/courses'],
            ['GET', '/api/v1/admin/courses/'.$course->public_id],
            ['GET', '/api/v1/admin/categories'],
            ['GET', '/api/v1/admin/categories/'.$category->id],
            ['GET', '/api/v1/admin/orders'],
            ['GET', '/api/v1/admin/orders/'.$order->public_id],
        ];
    }

    public function test_guest_is_rejected_from_all_admin_endpoints(): void
    {
        $category = Category::factory()->create();
        $course = Course::factory()->for($category)->create();
        $order = Order::factory()->create();
        $student = User::factory()->student()->create();

        foreach ($this->adminReadEndpoints($course, $category, $order, $student) as [$method, $url]) {
            $this->withGuest()->json($method, $url)
                ->assertStatus(401)
                ->assertJson([
                    'success' => false,
                    'message' => 'Unauthenticated.',
                    'data' => null,
                ]);
        }
    }

    public function test_student_and_instructor_are_forbidden_from_all_admin_endpoints(): void
    {
        $category = Category::factory()->create();
        $course = Course::factory()->for($category)->create();
        $student = User::factory()->student()->create();
        $instructor = User::factory()->instructor()->create();
        $order = Order::factory()->for($student, 'user')->create(['course_id' => $course->id]);

        foreach ([$student, $instructor] as $actor) {
            foreach ($this->adminReadEndpoints($course, $category, $order, $student) as [$method, $url]) {
                $this->withUser($actor)->json($method, $url)
                    ->assertStatus(403)
                    ->assertJson([
                        'success' => false,
                        'message' => 'You do not have permission to access this resource.',
                        'data' => null,
                    ]);
            }

            $this->withUser($actor)
                ->postJson('/api/v1/admin/categories', ['name' => 'Nope'])
                ->assertStatus(403);
            $this->withUser($actor)
                ->patchJson('/api/v1/admin/users/'.$student->id.'/status', ['status' => 'inactive'])
                ->assertStatus(403);
            $this->withUser($actor)
                ->patchJson('/api/v1/admin/courses/'.$course->public_id.'/status', ['status' => 'published'])
                ->assertStatus(403);
            $this->withUser($actor)
                ->patchJson('/api/v1/admin/courses/'.$course->public_id, ['title' => 'Nope'])
                ->assertStatus(403);
        }
    }

    public function test_inactive_account_tokens_and_logins_are_blocked(): void
    {
        $user = User::factory()->student()->create([
            'email' => 'inactive@example.com',
            'password' => 'Secret123',
        ]);
        $token = $user->createToken('test-token')->plainTextToken;
        $user->forceFill([
            'is_active' => false,
            'deactivated_at' => now(),
        ])->save();

        $this->withToken($token)
            ->getJson('/api/v1/user')
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Your account has been deactivated.',
                'data' => null,
            ]);

        $this->withGuest()
            ->postJson('/api/v1/login', [
                'email' => 'inactive@example.com',
                'password' => 'Secret123',
            ])
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Your account has been deactivated.',
                'data' => null,
            ]);

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_admin_policy_methods_are_restricted_to_admins_while_instructor_ownership_rules_remain(): void
    {
        $admin = User::factory()->admin()->make(['id' => 1]);
        $instructor = User::factory()->instructor()->make(['id' => 10]);
        $otherInstructor = User::factory()->instructor()->make(['id' => 11]);
        $student = User::factory()->student()->make(['id' => 12]);
        $category = Category::factory()->make();
        $course = Course::factory()->make(['instructor_id' => $instructor->id]);
        $order = Order::factory()->make();

        $this->assertTrue(Gate::forUser($admin)->allows('viewAny', User::class));
        $this->assertTrue(Gate::forUser($admin)->allows('changeStatus', $student));
        $this->assertFalse(Gate::forUser($instructor)->allows('changeStatus', $student));

        $this->assertTrue(Gate::forUser($admin)->allows('adminViewAny', Course::class));
        $this->assertTrue(Gate::forUser($admin)->allows('moderate', $course));
        $this->assertTrue(Gate::forUser($admin)->allows('adminChangeStatus', $course));
        $this->assertFalse(Gate::forUser($instructor)->allows('moderate', $course));
        $this->assertFalse(Gate::forUser($instructor)->allows('adminChangeStatus', $course));
        $this->assertTrue(Gate::forUser($instructor)->allows('update', $course));
        $this->assertFalse(Gate::forUser($otherInstructor)->allows('update', $course));

        $this->assertTrue(Gate::forUser($admin)->allows('create', Category::class));
        $this->assertTrue(Gate::forUser($admin)->allows('delete', $category));
        $this->assertFalse(Gate::forUser($instructor)->allows('create', Category::class));
        $this->assertFalse(Gate::forUser($instructor)->allows('delete', $category));

        $this->assertTrue(Gate::forUser($admin)->allows('adminViewAny', Order::class));
        $this->assertTrue(Gate::forUser($admin)->allows('adminView', $order));
        $this->assertFalse(Gate::forUser($admin)->allows('modify', $order));
        $this->assertFalse(Gate::forUser($admin)->allows('delete', $order));
        $this->assertFalse(Gate::forUser($student)->allows('adminView', $order));
    }

    public function test_admin_cannot_use_student_financial_endpoints_to_modify_orders(): void
    {
        $admin = User::factory()->admin()->create();
        $order = Order::factory()->create();

        $this->withUser($admin)
            ->postJson('/api/v1/student/orders/'.$order->public_id.'/cancel')
            ->assertStatus(403);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'pending',
        ]);
    }
}
