<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function tokenFor(User $user): string
    {
        return $user->createToken('test-token')->plainTextToken;
    }

    public function test_unauthenticated_user_cannot_access_admin_users_endpoint(): void
    {
        $this->getJson('/api/v1/admin/users')
            ->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated.',
                'data' => null,
            ]);
    }

    public function test_student_and_instructor_receive_forbidden_on_admin_endpoint(): void
    {
        $student = User::factory()->student()->create();
        $instructor = User::factory()->instructor()->create();

        foreach ([$student, $instructor] as $user) {
            $this->withToken($this->tokenFor($user))
                ->getJson('/api/v1/admin/users')
                ->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'You do not have permission to access this resource.',
                    'data' => null,
                ]);
        }
    }

    public function test_admin_can_list_users_with_safe_fields_only(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@example.com']);
        $student = User::factory()->student()->create(['email' => 'student@example.com']);

        $response = $this->withToken($this->tokenFor($admin))
            ->getJson('/api/v1/admin/users');

        $response
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Users retrieved successfully.',
            ])
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.pagination.total', 2);

        $items = collect($response->json('data.items'))->keyBy('email');
        $adminItem = $items->get($admin->email);
        $studentItem = $items->get($student->email);

        $this->assertNotNull($adminItem);
        $this->assertNotNull($studentItem);
        $this->assertSame(
            [
                'id',
                'name',
                'email',
                'role',
                'isDemo',
                'status',
                'isActive',
                'deactivatedAt',
                'academicIdentifier',
                'faculty',
                'department',
                'program',
                'facultyId',
                'departmentId',
                'programId',
                'createdAt',
                'updatedAt',
                'coursesCount',
                'enrollmentsCount',
                'ordersCount',
                'certificatesCount',
            ],
            array_keys($adminItem)
        );
        $this->assertArrayNotHasKey('password', $adminItem);
        $this->assertArrayNotHasKey('remember_token', $adminItem);
        $this->assertArrayNotHasKey('email_verified_at', $adminItem);

        $this->assertSame('admin', $adminItem['role']);
        $this->assertFalse($adminItem['isDemo']);
        $this->assertSame('active', $adminItem['status']);
        $this->assertSame('student', $studentItem['role']);
        $this->assertFalse($studentItem['isDemo']);
    }

    public function test_user_policy_grants_listing_only_to_admins(): void
    {
        $admin = User::factory()->admin()->make();
        $instructor = User::factory()->instructor()->make();
        $student = User::factory()->student()->make();

        $this->assertTrue(Gate::forUser($admin)->allows('viewAny', User::class));
        $this->assertFalse(Gate::forUser($instructor)->allows('viewAny', User::class));
        $this->assertFalse(Gate::forUser($student)->allows('viewAny', User::class));
    }
}
