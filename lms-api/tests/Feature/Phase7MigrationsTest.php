<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase7MigrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase_seven_adds_additive_account_status_columns_with_safe_defaults(): void
    {
        $this->assertTrue(Schema::hasColumns('users', ['is_active', 'deactivated_at']));

        $active = User::factory()->create();

        $this->assertDatabaseHas('users', [
            'id' => $active->id,
            'is_active' => true,
            'deactivated_at' => null,
        ]);
        $this->assertTrue($active->fresh()->isActive());

        $inactive = User::factory()->inactive()->create();

        $this->assertDatabaseHas('users', [
            'id' => $inactive->id,
            'is_active' => false,
        ]);
        $this->assertNotNull($inactive->fresh()->deactivated_at);
        $this->assertFalse($inactive->fresh()->isActive());
    }
}
