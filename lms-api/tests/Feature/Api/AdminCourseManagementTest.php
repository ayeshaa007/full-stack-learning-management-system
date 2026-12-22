<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCourseManagementTest extends TestCase
{
    use RefreshDatabase;

    private function withUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test-token')->plainTextToken);
    }

    public function test_admin_can_list_all_courses_with_filters_pagination_and_counts(): void
    {
        $admin = User::factory()->admin()->create();
        $instructor = User::factory()->instructor()->create(['name' => 'Maya Instructor']);
        $otherInstructor = User::factory()->instructor()->create(['name' => 'Other Instructor']);
        $category = Category::factory()->create(['name' => 'Web Development']);
        $published = Course::factory()->published()->for($instructor, 'instructor')->for($category)->create([
            'title' => 'Published Web Course',
        ]);
        $draft = Course::factory()->draft()->for($otherInstructor, 'instructor')->for($category)->create([
            'title' => 'Draft Course',
        ]);
        $otherCategory = Category::factory()->create(['name' => 'Design']);
        $otherCourse = Course::factory()->published()->for($instructor, 'instructor')->for($otherCategory)->create([
            'title' => 'Design Course',
        ]);

        $response = $this->withUser($admin)->getJson('/api/v1/admin/courses');

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Courses retrieved successfully.')
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.pagination.total', 3);

        $items = collect($response->json('data.items'))->keyBy('title');
        $this->assertSame('published', $items['Published Web Course']['status']);
        $this->assertSame('Maya Instructor', $items['Published Web Course']['instructor']['name']);
        $this->assertSame('Web Development', $items['Published Web Course']['category']['name']);
        $this->assertSame(0, $items['Published Web Course']['enrollmentsCount']);
        $this->assertSame(0, $items['Published Web Course']['ordersCount']);
        $this->assertArrayHasKey('modulesCount', $items['Published Web Course']);
        $this->assertArrayHasKey('lessonsCount', $items['Published Web Course']);

        $this->withUser($admin)
            ->getJson('/api/v1/admin/courses?search=Maya')
            ->assertOk()
            ->assertJsonCount(2, 'data.items');

        $this->withUser($admin)
            ->getJson('/api/v1/admin/courses?status=draft')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', 'Draft Course');

        $this->withUser($admin)
            ->getJson('/api/v1/admin/courses?category_id='.$category->id)
            ->assertOk()
            ->assertJsonCount(2, 'data.items');

        $this->withUser($admin)
            ->getJson('/api/v1/admin/courses?instructor_id='.$otherInstructor->id)
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', 'Draft Course');

        $this->withUser($admin)
            ->getJson('/api/v1/admin/courses?per_page=1&page=2&sort=title_asc&status=published')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.pagination.currentPage', 2)
            ->assertJsonPath('data.pagination.total', 2);

        $this->withUser($admin)
            ->getJson('/api/v1/admin/courses?status=archived')
            ->assertStatus(422);

        $this->assertNotNull($published);
        $this->assertNotNull($draft);
        $this->assertNotNull($otherCourse);
    }

    public function test_admin_can_inspect_course_detail_and_moderate_content(): void
    {
        $admin = User::factory()->admin()->create();
        $instructor = User::factory()->instructor()->create();
        $category = Category::factory()->create();
        $otherCategory = Category::factory()->create();
        $course = Course::factory()->draft()->for($instructor, 'instructor')->for($category)->create();

        $this->withUser($admin)
            ->getJson('/api/v1/admin/courses/'.$course->public_id)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Course retrieved successfully.')
            ->assertJsonPath('data.id', $course->public_id)
            ->assertJsonPath('data.title', $course->title);

        $this->withUser($admin)
            ->patchJson('/api/v1/admin/courses/'.$course->public_id, [
                'title' => '  Moderated Title  ',
                'description' => 'Moderated description with appropriate content.',
                'category_id' => $otherCategory->id,
                'level' => 'Intermediate',
                'start_date' => '2027-03-01',
                'price_cents' => 2999,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Course updated successfully.')
            ->assertJsonPath('data.title', 'Moderated Title')
            ->assertJsonPath('data.description', 'Moderated description with appropriate content.')
            ->assertJsonPath('data.category.id', $otherCategory->id)
            ->assertJsonPath('data.level', 'Intermediate')
            ->assertJsonPath('data.startDate', '2027-03-01')
            ->assertJsonPath('data.priceCents', 2999);

        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'title' => 'Moderated Title',
            'category_id' => $otherCategory->id,
            'price_cents' => 2999,
        ]);

        $this->withUser($admin)
            ->patchJson('/api/v1/admin/courses/'.$course->public_id, [
                'thumbnail' => 'javascript:alert(1)',
            ])
            ->assertStatus(422);

        $this->withUser($admin)
            ->patchJson('/api/v1/admin/courses/'.$course->public_id, [
                'category_id' => 999999,
            ])
            ->assertStatus(422);
    }

    public function test_admin_can_publish_and_unpublish_only_publishable_courses(): void
    {
        $admin = User::factory()->admin()->create();
        $instructor = User::factory()->instructor()->create();
        $category = Category::factory()->create();
        $draft = Course::factory()->draft()->for($instructor, 'instructor')->for($category)->create([
            'title' => 'Complete Draft Course',
        ]);

        // A draft course without modules/lessons cannot be published.
        $this->withUser($admin)
            ->patchJson('/api/v1/admin/courses/'.$draft->public_id.'/status', ['status' => 'published'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertDatabaseHas('courses', [
            'id' => $draft->id,
            'status' => 'draft',
            'published_at' => null,
        ]);

        $ready = Course::factory()->draft()->for($instructor, 'instructor')->for($category)->create([
            'title' => 'Ready Draft Course',
            'description' => 'Ready to publish',
            'thumbnail' => 'https://example.com/thumb.jpg',
            'level' => 'Beginner',
            'start_date' => '2027-04-01',
        ]);
        $module = $ready->modules()->create(['title' => 'Module One', 'position' => 0]);
        $module->lessons()->create([
            'title' => 'Lesson One',
            'content_type' => 'video',
            'content_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'position' => 0,
        ]);

        $this->withUser($admin)
            ->patchJson('/api/v1/admin/courses/'.$ready->public_id.'/status', ['status' => 'published'])
            ->assertOk()
            ->assertJsonPath('message', 'Course status updated successfully.')
            ->assertJsonPath('data.status', 'published');
        $this->assertNotNull($ready->fresh()->published_at);

        $this->withUser($admin)
            ->patchJson('/api/v1/admin/courses/'.$ready->public_id.'/status', ['status' => 'draft'])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');
        $this->assertNull($ready->fresh()->published_at);

        $this->withUser($admin)
            ->patchJson('/api/v1/admin/courses/'.$ready->public_id.'/status', ['status' => 'archived'])
            ->assertStatus(422);

        // Admin moderation access does not grant access to the instructor management endpoint.
        $this->withUser($admin)
            ->getJson('/api/v1/instructor/courses')
            ->assertStatus(403);
    }
}
