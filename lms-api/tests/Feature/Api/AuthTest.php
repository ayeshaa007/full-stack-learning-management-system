<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const USER_KEYS = ['id', 'name', 'email', 'role', 'isDemo', 'createdAt'];

    public function test_student_can_register_and_receives_safe_user_and_token(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => '  Ada Student  ',
            'email' => '  Ada.Student@Example.COM ',
            'password' => 'Secret123',
            'role' => 'student',
        ]);

        $response
            ->assertCreated()
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'user' => self::USER_KEYS,
                    'token',
                    'tokenType',
                ],
            ])
            ->assertJson([
                'success' => true,
                'message' => 'Registration successful.',
                'data' => [
                    'user' => [
                        'name' => 'Ada Student',
                        'email' => 'ada.student@example.com',
                        'role' => 'student',
                    ],
                    'tokenType' => 'Bearer',
                ],
            ])
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token')
            ->assertJsonMissingPath('data.user.email_verified_at');

        $this->assertSame(self::USER_KEYS, array_keys($response->json('data.user')));
        $this->assertIsString($response->json('data.token'));
        $this->assertNotSame('', $response->json('data.token'));

        $user = User::query()->where('email', 'ada.student@example.com')->firstOrFail();

        $this->assertSame('student', $user->role->value);
        $this->assertNotSame('Secret123', $user->password);
        $this->assertTrue(Hash::check('Secret123', $user->password));
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_instructor_can_register_when_public_role_is_instructor(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Ian Instructor',
            'email' => 'ian@example.com',
            'password' => 'Teach1234',
            'role' => 'instructor',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'instructor');

        $this->assertDatabaseHas('users', [
            'email' => 'ian@example.com',
            'role' => 'instructor',
        ]);
    }

    public function test_registration_defaults_to_student_when_role_is_omitted(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Default Student',
            'email' => 'default@example.com',
            'password' => 'Default123',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.user.role', 'student');

        $this->assertDatabaseHas('users', [
            'email' => 'default@example.com',
            'role' => 'student',
        ]);
    }

    public function test_admin_registration_is_rejected(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Sneaky Admin',
            'email' => 'sneaky@example.com',
            'password' => 'Secret123',
            'role' => 'admin',
        ]);

        $response
            ->assertStatus(422)
            ->assertJson([
                'success' => false,
                'data' => null,
            ]);

        $this->assertDatabaseMissing('users', ['email' => 'sneaky@example.com']);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_duplicate_email_is_rejected_after_normalization(): void
    {
        User::factory()->student()->create([
            'email' => 'duplicate@example.com',
            'password' => Hash::make('Secret123'),
        ]);

        $response = $this->postJson('/api/v1/register', [
            'name' => 'Another User',
            'email' => '  DUPLICATE@Example.com ',
            'password' => 'Secret123',
        ]);

        $response
            ->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'The email has already been taken.',
                'data' => null,
            ]);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_invalid_registration_data_returns_validation_envelope(): void
    {
        $cases = [
            'missing fields' => [],
            'invalid email' => [
                'name' => 'Bad Email',
                'email' => 'not-an-email',
                'password' => 'Secret123',
            ],
            'weak password' => [
                'name' => 'Weak Password',
                'email' => 'weak@example.com',
                'password' => 'short',
            ],
            'password without number' => [
                'name' => 'No Number',
                'email' => 'nonumber@example.com',
                'password' => 'OnlyLetters',
            ],
            'unknown role' => [
                'name' => 'Bad Role',
                'email' => 'badrole@example.com',
                'password' => 'Secret123',
                'role' => 'superadmin',
            ],
        ];

        foreach ($cases as $label => $payload) {
            $response = $this->postJson('/api/v1/register', $payload);

            $response
                ->assertStatus(422)
                ->assertJson([
                    'success' => false,
                    'data' => null,
                ]);

            $this->assertIsString($response->json('message'), $label);
            $this->assertNotSame('', $response->json('message'), $label);
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_user_can_login_with_normalized_email(): void
    {
        $user = User::factory()->student()->create([
            'name' => 'Login Student',
            'email' => 'login@example.com',
            'password' => Hash::make('Secret123'),
        ]);

        $response = $this->postJson('/api/v1/login', [
            'email' => '  LOGIN@Example.COM ',
            'password' => 'Secret123',
        ]);

        $response
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Login successful.',
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => 'Login Student',
                        'email' => 'login@example.com',
                        'role' => 'student',
                    ],
                    'tokenType' => 'Bearer',
                ],
            ])
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token');

        $this->assertSame(self::USER_KEYS, array_keys($response->json('data.user')));
        $this->assertIsString($response->json('data.token'));
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_wrong_password_or_unknown_email_returns_unauthorized(): void
    {
        User::factory()->student()->create([
            'email' => 'known@example.com',
            'password' => Hash::make('Secret123'),
        ]);

        $wrongPassword = $this->postJson('/api/v1/login', [
            'email' => 'known@example.com',
            'password' => 'Wrong1234',
        ]);

        $wrongPassword
            ->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Invalid email or password.',
                'data' => null,
            ]);

        $unknownEmail = $this->postJson('/api/v1/login', [
            'email' => 'missing@example.com',
            'password' => 'Secret123',
        ]);

        $unknownEmail
            ->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Invalid email or password.',
                'data' => null,
            ]);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->student()->create([
            'email' => 'logout@example.com',
            'password' => Hash::make('Secret123'),
        ]);

        $firstLogin = $this->postJson('/api/v1/login', [
            'email' => 'logout@example.com',
            'password' => 'Secret123',
        ])->assertOk();

        $secondLogin = $this->postJson('/api/v1/login', [
            'email' => 'logout@example.com',
            'password' => 'Secret123',
        ])->assertOk();

        $firstToken = $firstLogin->json('data.token');
        $secondToken = $secondLogin->json('data.token');

        $this->assertDatabaseCount('personal_access_tokens', 2);

        $this->withToken($firstToken)
            ->postJson('/api/v1/logout')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Logged out successfully.',
                'data' => null,
            ]);

        $this->assertDatabaseCount('personal_access_tokens', 1);

        // Simulate a fresh HTTP request so the in-process test guard is not cached.
        $this->app['auth']->forgetGuards();

        $this->withToken($firstToken)
            ->getJson('/api/v1/user')
            ->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated.',
                'data' => null,
            ]);

        $this->app['auth']->forgetGuards();

        $this->withToken($secondToken)
            ->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
        ]);
    }

    public function test_authenticated_user_can_retrieve_own_safe_profile(): void
    {
        $user = User::factory()->instructor()->create([
            'name' => 'Profile Instructor',
            'email' => 'profile@example.com',
            'password' => Hash::make('Secret123'),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/v1/user');

        $response
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'User retrieved successfully.',
                'data' => [
                    'id' => $user->id,
                    'name' => 'Profile Instructor',
                    'email' => 'profile@example.com',
                    'role' => 'instructor',
                ],
            ])
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token')
            ->assertJsonMissingPath('data.email_verified_at');

        $this->assertSame(self::USER_KEYS, array_keys($response->json('data')));
        $this->assertNotSame($token, $response->json('data.token') ?? null);
        $this->assertArrayNotHasKey('token', $response->json('data'));
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/user')
            ->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated.',
                'data' => null,
            ]);

        $this->postJson('/api/v1/logout')
            ->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated.',
                'data' => null,
            ]);
    }

    public function test_auth_endpoints_are_rate_limited(): void
    {
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->postJson('/api/v1/login', [
                'email' => 'nobody@example.com',
                'password' => 'Wrong1234',
            ])->assertStatus(401);
        }

        $this->postJson('/api/v1/login', [
            'email' => 'nobody@example.com',
            'password' => 'Wrong1234',
        ])
            ->assertStatus(429)
            ->assertJson([
                'success' => false,
                'message' => 'Too many requests. Please try again later.',
                'data' => null,
            ]);
    }
}
