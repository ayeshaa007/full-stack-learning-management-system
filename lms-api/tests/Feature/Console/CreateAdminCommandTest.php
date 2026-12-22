<?php

namespace Tests\Feature\Console;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_creates_an_admin_with_a_hashed_password(): void
    {
        $this->artisan('admin:create', [
            '--name' => 'Site Administrator',
            '--email' => '  ADMIN@Example.com ',
        ])
            ->expectsQuestion('Password (min 8 chars, letters and numbers)', 'Secret123')
            ->expectsQuestion('Confirm password', 'Secret123')
            ->expectsOutput('Administrator [admin@example.com] created.')
            ->assertSuccessful();

        $user = User::query()->where('email', 'admin@example.com')->firstOrFail();

        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertSame('Site Administrator', $user->name);
        $this->assertNotSame('Secret123', $user->password);
        $this->assertTrue(Hash::check('Secret123', $user->password));
    }

    public function test_command_rejects_weak_or_mismatched_passwords(): void
    {
        $this->artisan('admin:create', [
            '--name' => 'Weak Admin',
            '--email' => 'weak-admin@example.com',
        ])
            ->expectsQuestion('Password (min 8 chars, letters and numbers)', 'short')
            ->expectsQuestion('Confirm password', 'short')
            ->expectsOutput('The password field must be at least 8 characters.')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'weak-admin@example.com']);

        $this->artisan('admin:create', [
            '--name' => 'Mismatch Admin',
            '--email' => 'mismatch-admin@example.com',
        ])
            ->expectsQuestion('Password (min 8 chars, letters and numbers)', 'Secret123')
            ->expectsQuestion('Confirm password', 'Secret456')
            ->expectsOutput('Passwords do not match.')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'mismatch-admin@example.com']);
    }
}
