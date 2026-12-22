<?php

namespace Tests\Feature\Api;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationApiTest extends TestCase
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
     * @param  array<string, mixed>  $data
     */
    private function makeNotification(User $user, array $data = [], ?\DateTimeInterface $readAt = null, ?\DateTimeInterface $createdAt = null): Notification
    {
        $created = $createdAt ?? now();

        return Notification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
            'data' => array_merge([
                'event' => 'test.event',
                'category' => 'test',
                'title' => 'Test notification',
                'message' => 'A persisted test notification.',
                'actionLabel' => 'Open dashboard',
                'actionUrl' => '/student',
                'metadata' => ['example' => 'value'],
            ], $data),
            'read_at' => $readAt,
            'created_at' => $created,
            'updated_at' => $created,
        ]);
    }

    public function test_notification_endpoints_require_an_authenticated_active_account(): void
    {
        $student = User::factory()->student()->create();
        $notification = $this->makeNotification($student);

        $endpoints = [
            ['GET', '/api/v1/notifications'],
            ['GET', '/api/v1/notifications/unread-count'],
            ['POST', '/api/v1/notifications/read-all'],
            ['POST', '/api/v1/notifications/'.$notification->id.'/read'],
            ['DELETE', '/api/v1/notifications/'.$notification->id],
        ];

        foreach ($endpoints as [$method, $url]) {
            $this->withGuest()->json($method, $url)
                ->assertStatus(401)
                ->assertJson([
                    'success' => false,
                    'message' => 'Unauthenticated.',
                    'data' => null,
                ]);
        }

        $inactive = User::factory()->student()->inactive()->create();
        $inactiveNotification = $this->makeNotification($inactive);

        $this->withUser($inactive)->getJson('/api/v1/notifications')
            ->assertStatus(403)
            ->assertJsonPath('message', 'Your account has been deactivated.');
        $this->withUser($inactive)->getJson('/api/v1/notifications/unread-count')->assertStatus(403);
        $this->withUser($inactive)->postJson('/api/v1/notifications/read-all')->assertStatus(403);
        $this->withUser($inactive)->postJson('/api/v1/notifications/'.$inactiveNotification->id.'/read')->assertStatus(403);
        $this->withUser($inactive)->deleteJson('/api/v1/notifications/'.$inactiveNotification->id)->assertStatus(403);

        $this->assertDatabaseHas('notifications', ['id' => $notification->id, 'read_at' => null]);
        $this->assertDatabaseHas('notifications', ['id' => $inactiveNotification->id, 'read_at' => null]);
    }

    public function test_every_active_role_can_only_list_its_own_notifications(): void
    {
        foreach (['student', 'instructor', 'admin'] as $role) {
            $user = User::factory()->{$role}()->create();
            $other = User::factory()->student()->create();
            $own = $this->makeNotification($user, ['title' => ucfirst($role).' own notification']);
            $this->makeNotification($other, ['title' => 'Somebody else notification']);

            $this->withUser($user)->getJson('/api/v1/notifications')
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('message', 'Notifications retrieved successfully.')
                ->assertJsonCount(1, 'data.items')
                ->assertJsonPath('data.items.0.id', $own->id)
                ->assertJsonPath('data.items.0.title', ucfirst($role).' own notification')
                ->assertJsonPath('data.unreadCount', 1);

            $this->withUser($user)->getJson('/api/v1/notifications/unread-count')
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.unreadCount', 1);
        }
    }

    public function test_listing_is_paginated_filtered_ordered_and_exposes_only_safe_fields(): void
    {
        $student = User::factory()->student()->create();
        $other = User::factory()->student()->create();
        $base = now()->subMinutes(10);

        $first = $this->makeNotification($student, [
            'title' => 'Oldest unread',
            'category' => 'enrollment',
            'event' => 'enrollment.confirmed',
            'actionUrl' => '/courseplayer?course=01ARZ3NDEKTSV4RRFFQ69G5FAV',
        ], null, $base);
        $second = $this->makeNotification($student, [
            'title' => 'Second read',
            'category' => 'payment',
            'event' => 'payment.succeeded',
            'metadata' => ['orderId' => 'ORD-1'],
        ], $base->copy()->addMinute(), $base->copy()->addMinute());
        $third = $this->makeNotification($student, [
            'title' => 'Third unread',
            'category' => 'certificate',
            'event' => 'certificate.issued',
            'actionUrl' => '/student?tab=certificates',
        ], null, $base->copy()->addMinutes(2));
        $fourth = $this->makeNotification($student, ['title' => 'Newest unread'], null, $base->copy()->addMinutes(3));
        $fifth = $this->makeNotification($student, ['title' => 'Fifth read'], $base->copy()->addMinutes(4), $base->copy()->addMinutes(4));
        $this->makeNotification($other, ['title' => 'Other user notification'], null, $base->copy()->addMinutes(5));

        $pageTwo = $this->withUser($student)->getJson('/api/v1/notifications?per_page=2&page=2');

        $pageTwo
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.pagination.currentPage', 2)
            ->assertJsonPath('data.pagination.lastPage', 3)
            ->assertJsonPath('data.pagination.perPage', 2)
            ->assertJsonPath('data.pagination.total', 5)
            ->assertJsonPath('data.unreadCount', 3)
            ->assertJsonPath('data.items.0.id', $third->id)
            ->assertJsonPath('data.items.0.read', false)
            ->assertJsonPath('data.items.0.readAt', null)
            ->assertJsonPath('data.items.0.event', 'certificate.issued')
            ->assertJsonPath('data.items.0.category', 'certificate')
            ->assertJsonPath('data.items.0.actionLabel', 'Open dashboard')
            ->assertJsonPath('data.items.0.actionUrl', '/student?tab=certificates')
            ->assertJsonPath('data.items.0.metadata', ['example' => 'value'])
            ->assertJsonPath('data.items.1.id', $second->id)
            ->assertJsonPath('data.items.1.read', true)
            ->assertJsonPath('data.items.1.metadata.orderId', 'ORD-1')
            ->assertJsonMissingPath('data.items.1.type')
            ->assertJsonMissingPath('data.items.1.notifiable_type')
            ->assertJsonMissingPath('data.items.1.notifiable_id');

        $this->assertNotNull($pageTwo->json('data.items.1.readAt'));

        $this->withUser($student)->getJson('/api/v1/notifications?filter=unread&per_page=2&page=1')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.pagination.total', 3)
            ->assertJsonPath('data.items.0.id', $fourth->id)
            ->assertJsonPath('data.items.1.id', $third->id)
            ->assertJsonPath('data.unreadCount', 3);

        $this->withUser($student)->getJson('/api/v1/notifications?filter=read')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.items.0.id', $fifth->id)
            ->assertJsonPath('data.items.1.id', $second->id);

        $this->withUser($student)->getJson('/api/v1/notifications?filter=all&per_page=5')
            ->assertOk()
            ->assertJsonCount(5, 'data.items')
            ->assertJsonPath('data.items.0.id', $fifth->id)
            ->assertJsonPath('data.items.4.id', $first->id);

        foreach (['filter=archived', 'per_page=0', 'per_page=51', 'page=0'] as $query) {
            $this->withUser($student)->getJson('/api/v1/notifications?'.$query)
                ->assertStatus(422)
                ->assertJsonPath('success', false);
        }
    }

    public function test_unsafe_or_external_action_urls_are_never_exposed(): void
    {
        $student = User::factory()->student()->create();

        $this->makeNotification($student, ['actionUrl' => 'https://evil.example/phish']);
        $this->makeNotification($student, ['actionUrl' => '//evil.example/phish']);
        $this->makeNotification($student, ['actionUrl' => 'javascript:alert(1)']);
        $safe = $this->makeNotification($student, ['actionUrl' => '/student?tab=orders']);

        $response = $this->withUser($student)->getJson('/api/v1/notifications')->assertOk()->json('data.items');
        $byId = collect($response)->keyBy('id');

        $this->assertSame('/student?tab=orders', $byId[$safe->id]['actionUrl']);
        $this->assertCount(4, $byId);
        $this->assertCount(1, $byId->filter(fn (array $item): bool => $item['actionUrl'] !== null));
    }

    public function test_users_can_mark_only_their_own_notifications_read_one_at_a_time_and_in_bulk(): void
    {
        $student = User::factory()->student()->create();
        $other = User::factory()->student()->create();
        $unreadA = $this->makeNotification($student, ['title' => 'Unread A']);
        $unreadB = $this->makeNotification($student, ['title' => 'Unread B']);
        $alreadyRead = $this->makeNotification($student, ['title' => 'Already read'], now()->subHour());
        $otherUnread = $this->makeNotification($other, ['title' => 'Other unread']);

        // Another account cannot read or alter this notification.
        $this->withUser($other)->postJson('/api/v1/notifications/'.$unreadA->id.'/read')
            ->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'You do not have permission to access this resource.');
        $this->assertNull($unreadA->fresh()->read_at);

        $firstRead = $this->withUser($student)->postJson('/api/v1/notifications/'.$unreadA->id.'/read');
        $firstRead
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Notification marked as read.')
            ->assertJsonPath('data.id', $unreadA->id)
            ->assertJsonPath('data.read', true);
        $readAt = $unreadA->fresh()->read_at;
        $this->assertNotNull($readAt);
        $this->assertNotNull($firstRead->json('data.readAt'));

        // Marking an already-read notification is idempotent and preserves read_at.
        $this->travel(5)->minutes();
        $this->withUser($student)->postJson('/api/v1/notifications/'.$unreadA->id.'/read')
            ->assertOk()
            ->assertJsonPath('data.read', true);
        $this->assertTrue($readAt->equalTo($unreadA->fresh()->read_at));

        $this->withUser($student)->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unreadCount', 1);

        $this->withUser($student)->postJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'All notifications marked as read.')
            ->assertJsonPath('data.updatedCount', 1)
            ->assertJsonPath('data.unreadCount', 0);

        $this->assertNotNull($unreadA->fresh()->read_at);
        $this->assertNotNull($unreadB->fresh()->read_at);
        $this->assertNotNull($alreadyRead->fresh()->read_at);
        $this->assertNull($otherUnread->fresh()->read_at);

        $this->withUser($student)->postJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.updatedCount', 0)
            ->assertJsonPath('data.unreadCount', 0);

        $this->withUser($student)->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unreadCount', 0);
        $this->withUser($other)->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unreadCount', 1);
    }

    public function test_users_can_delete_only_their_own_notifications_and_unknown_ids_return_not_found(): void
    {
        $student = User::factory()->student()->create();
        $other = User::factory()->student()->create();
        $own = $this->makeNotification($student, ['title' => 'Delete me']);
        $otherNotification = $this->makeNotification($other, ['title' => 'Keep me']);

        $this->withUser($student)->deleteJson('/api/v1/notifications/'.$otherNotification->id)
            ->assertStatus(403)
            ->assertJsonPath('success', false);
        $this->assertDatabaseHas('notifications', ['id' => $otherNotification->id]);

        $this->withUser($student)->deleteJson('/api/v1/notifications/'.$own->id)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Notification deleted successfully.')
            ->assertJsonPath('data', null);
        $this->assertDatabaseMissing('notifications', ['id' => $own->id]);

        $this->withUser($student)->deleteJson('/api/v1/notifications/'.$own->id)
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Resource not found.');

        $this->withUser($student)->postJson('/api/v1/notifications/'.Str::uuid().'/read')
            ->assertStatus(404)
            ->assertJsonPath('success', false);

        $this->withUser($student)->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(0, 'data.items')
            ->assertJsonPath('data.unreadCount', 0);
        $this->withUser($other)->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $otherNotification->id);
    }
}
