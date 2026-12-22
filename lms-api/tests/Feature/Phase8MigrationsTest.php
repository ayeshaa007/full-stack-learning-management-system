<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase8MigrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase_eight_adds_the_standard_notifications_table_and_read_listing_index(): void
    {
        $this->assertTrue(Schema::hasTable('notifications'));
        $this->assertTrue(Schema::hasColumns('notifications', [
            'id',
            'type',
            'notifiable_type',
            'notifiable_id',
            'data',
            'read_at',
            'created_at',
            'updated_at',
        ]));
        $this->assertTrue($this->hasIndex('notifications', [
            'notifiable_type',
            'notifiable_id',
            'read_at',
            'created_at',
        ]));

        $user = User::factory()->student()->create();
        $id = (string) Str::uuid();

        $notification = Notification::query()->create([
            'id' => $id,
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
            'data' => [
                'event' => 'test.event',
                'category' => 'test',
                'title' => 'Test title',
                'message' => 'Test message',
                'actionLabel' => null,
                'actionUrl' => null,
                'metadata' => [],
            ],
            'read_at' => null,
        ]);

        $this->assertSame($id, $notification->id);
        $this->assertTrue(Str::isUuid($notification->id));
        $this->assertNull($notification->read_at);
        $this->assertDatabaseHas('notifications', [
            'id' => $id,
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'read_at' => null,
        ]);
        $this->assertSame(1, $user->unreadNotifications()->count());
    }

    /**
     * @param  list<string>  $columns
     */
    private function hasIndex(string $table, array $columns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (array_values($index['columns'] ?? []) === $columns) {
                return true;
            }
        }

        return false;
    }
}
