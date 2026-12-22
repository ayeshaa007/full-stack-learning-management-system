<?php

namespace Tests\Feature\Api;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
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

    public function test_admin_can_search_filter_sort_and_paginate_users(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Person', 'email' => 'admin@example.com']);
        $instructor = User::factory()->instructor()->create(['name' => 'Grace Instructor', 'email' => 'grace@example.com']);
        $alice = User::factory()->student()->create(['name' => 'Alice Student', 'email' => 'alice@example.com']);
        $bob = User::factory()->student()->create(['name' => 'Bob Student', 'email' => 'bob@example.com']);
        $inactive = User::factory()->student()->inactive()->create(['name' => 'Charlie Inactive', 'email' => 'charlie@example.com']);

        $this->withUser($admin)
            ->getJson('/api/v1/admin/users?search=Alice')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.email', 'alice@example.com');

        $this->withUser($admin)
            ->getJson('/api/v1/admin/users?role=instructor')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.email', 'grace@example.com');

        $this->withUser($admin)
            ->getJson('/api/v1/admin/users?status=inactive')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.email', $inactive->email)
            ->assertJsonPath('data.items.0.isActive', false);

        $this->withUser($admin)
            ->getJson('/api/v1/admin/users?role=student&search=example.com&per_page=1&page=2&sort=name_desc')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.pagination.total', 3)
            ->assertJsonPath('data.pagination.perPage', 1)
            ->assertJsonPath('data.pagination.currentPage', 2)
            ->assertJsonPath('data.pagination.lastPage', 3)
            ->assertJsonPath('data.items.0.email', 'bob@example.com');

        $this->withUser($admin)
            ->getJson('/api/v1/admin/users?role=owner&status=blocked&per_page=500')
            ->assertStatus(422);

        $this->assertNotNull($instructor);
        $this->assertNotNull($alice);
    }

    public function test_admin_can_view_safe_user_details_with_usage_counts(): void
    {
        $admin = User::factory()->admin()->create();
        $instructor = User::factory()->instructor()->create(['name' => 'Instructor Detail']);
        $course = Course::factory()->published()->for($instructor, 'instructor')->create();
        $student = User::factory()->student()->create(['name' => 'Student Detail']);
        Enrollment::factory()->for($student, 'user')->for($course, 'course')->create();

        $response = $this->withUser($admin)->getJson('/api/v1/admin/users/'.$instructor->id);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'User retrieved successfully.')
            ->assertJsonPath('data.id', $instructor->id)
            ->assertJsonPath('data.name', 'Instructor Detail')
            ->assertJsonPath('data.role', 'instructor')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.coursesCount', 1)
            ->assertJsonPath('data.enrollmentsCount', 0)
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token')
            ->assertJsonMissingPath('data.email_verified_at');

        $this->withUser($admin)
            ->getJson('/api/v1/admin/users/'.$student->id)
            ->assertOk()
            ->assertJsonPath('data.enrollmentsCount', 1)
            ->assertJsonPath('data.coursesCount', 0);
    }

    public function test_admin_can_deactivate_and_reactivate_another_account_and_sessions_are_revoked(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create([
            'email' => 'toggle@example.com',
            'password' => 'Secret123',
        ]);
        $studentToken = $student->createToken('test-token')->plainTextToken;

        $this->withToken($studentToken)->getJson('/api/v1/user')->assertOk();

        $this->withUser($admin)
            ->patchJson('/api/v1/admin/users/'.$student->id.'/status', ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'User status updated successfully.')
            ->assertJsonPath('data.status', 'inactive')
            ->assertJsonPath('data.isActive', false);

        $this->assertDatabaseHas('users', [
            'id' => $student->id,
            'is_active' => false,
        ]);
        $this->assertNotNull($student->fresh()->deactivated_at);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $student->id,
            'tokenable_type' => User::class,
        ]);

        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->withToken($studentToken)
            ->getJson('/api/v1/user')
            ->assertStatus(401);

        $this->withGuest()->postJson('/api/v1/login', [
            'email' => 'toggle@example.com',
            'password' => 'Secret123',
        ])->assertStatus(403)
            ->assertJsonPath('message', 'Your account has been deactivated.');

        $this->withUser($admin)
            ->patchJson('/api/v1/admin/users/'.$student->id.'/status', ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.isActive', true)
            ->assertJsonPath('data.deactivatedAt', null);

        $this->assertNull($student->fresh()->deactivated_at);

        $this->withGuest()->postJson('/api/v1/login', [
            'email' => 'toggle@example.com',
            'password' => 'Secret123',
        ])->assertOk();
    }

    public function test_admin_cannot_deactivate_own_account_and_validation_is_enforced(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();

        $this->withUser($admin)
            ->patchJson('/api/v1/admin/users/'.$admin->id.'/status', ['status' => 'inactive'])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'You cannot deactivate your own account.');
        $this->assertTrue($admin->fresh()->isActive());

        $this->withUser($admin)
            ->patchJson('/api/v1/admin/users/'.$otherAdmin->id.'/status', ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.isActive', false);
        $this->assertTrue($admin->fresh()->isActive());

        $this->withUser($admin)
            ->patchJson('/api/v1/admin/users/'.$otherAdmin->id.'/status', ['status' => 'suspended'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('users', [
            'id' => $otherAdmin->id,
            'is_active' => false,
        ]);
    }

    public function test_admin_can_list_empty_state_and_user_not_found_returns_envelope(): void
    {
        $admin = User::factory()->admin()->create();

        $this->withUser($admin)
            ->getJson('/api/v1/admin/users?search=nobody-matches')
            ->assertOk()
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.pagination.total', 0);

        $this->withUser($admin)
            ->getJson('/api/v1/admin/users/999999')
            ->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Resource not found.',
                'data' => null,
            ]);
    }
}
