<?php

namespace Tests\Feature\Api;

use App\Enums\CourseStatus;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_categories_endpoint_lists_categories_with_published_course_counts(): void
    {
        $web = Category::factory()->create(['name' => 'Web Development', 'slug' => 'web-development', 'icon' => 'W']);
        $design = Category::factory()->create(['name' => 'Graphic Designing', 'slug' => 'graphic-designing', 'icon' => 'G']);
        $instructor = User::factory()->instructor()->create();
        Course::factory()->published()->for($web)->for($instructor, 'instructor')->create();
        Course::factory()->published()->for($web)->for($instructor, 'instructor')->create();
        Course::factory()->draft()->for($web)->for($instructor, 'instructor')->create();

        $response = $this->getJson('/api/v1/categories');

        $response
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Categories retrieved successfully.',
            ])
            ->assertJsonCount(2, 'data');

        $items = collect($response->json('data'))->keyBy('slug');
        $this->assertSame(2, $items['web-development']['coursesCount']);
        $this->assertSame(0, $items['graphic-designing']['coursesCount']);
        $this->assertSame(['id', 'name', 'slug', 'icon', 'coursesCount'], array_keys($items['web-development']));
        $this->assertSame($web->id, $items['web-development']['id']);
        $this->assertSame($design->id, $items['graphic-designing']['id']);
    }

    public function test_public_course_list_only_returns_published_courses(): void
    {
        $category = Category::factory()->create();
        $instructor = User::factory()->instructor()->create(['name' => 'Ada Instructor']);
        $published = Course::factory()->published()->for($category)->for($instructor, 'instructor')->create([
            'title' => 'Published Course',
        ]);
        $draft = Course::factory()->draft()->for($category)->for($instructor, 'instructor')->create([
            'title' => 'Draft Secret Course',
        ]);
        CourseModule::factory()->for($published)->create(['title' => 'Module One']);
        CourseModule::factory()->for($draft)->create(['title' => 'Private Draft Module']);

        $response = $this->getJson('/api/v1/courses');

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Courses retrieved successfully.')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $published->public_id)
            ->assertJsonPath('data.items.0.title', 'Published Course')
            ->assertJsonPath('data.items.0.status', 'published')
            ->assertJsonPath('data.items.0.instructor.name', 'Ada Instructor')
            ->assertJsonPath('data.items.0.category.slug', $category->slug)
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.pagination.currentPage', 1)
            ->assertJsonPath('data.pagination.lastPage', 1);

        $this->assertStringNotContainsString('Draft Secret Course', $response->getContent());
        $this->assertStringNotContainsString($draft->public_id, $response->getContent());
        $this->assertStringNotContainsString('Private Draft Module', $response->getContent());
        $this->assertArrayNotHasKey('instructor_id', $response->json('data.items.0'));
    }

    public function test_draft_course_detail_is_not_exposed_publicly(): void
    {
        $draft = Course::factory()->draft()->create(['title' => 'Hidden Draft']);

        $this->getJson('/api/v1/courses/'.$draft->public_id)
            ->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Resource not found.',
                'data' => null,
            ]);
    }

    public function test_published_course_detail_returns_ordered_modules_and_lessons_with_ulids(): void
    {
        $course = Course::factory()->published()->create(['title' => 'Full Course']);
        $moduleTwo = CourseModule::factory()->for($course)->create(['title' => 'Second Module', 'position' => 1]);
        $moduleOne = CourseModule::factory()->for($course)->create(['title' => 'First Module', 'position' => 0]);
        $lessonTwo = Lesson::factory()->for($moduleOne, 'module')->create(['title' => 'Lesson B', 'position' => 1]);
        $lessonOne = Lesson::factory()->for($moduleOne, 'module')->create(['title' => 'Lesson A', 'position' => 0]);

        $response = $this->getJson('/api/v1/courses/'.$course->public_id);

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $course->public_id)
            ->assertJsonPath('data.title', 'Full Course')
            ->assertJsonPath('data.modules.0.title', 'First Module')
            ->assertJsonPath('data.modules.1.title', 'Second Module')
            ->assertJsonPath('data.modules.0.lessons.0.title', 'Lesson A')
            ->assertJsonPath('data.modules.0.lessons.1.title', 'Lesson B')
            ->assertJsonPath('data.modules.0.lessons.0.id', $lessonOne->public_id);

        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $course->public_id);
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $moduleOne->public_id);
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $lessonOne->public_id);
        $this->assertNotSame($moduleOne->id, $moduleOne->public_id);
        $this->assertNotSame($lessonOne->id, $lessonOne->public_id);
        $this->assertSame($moduleTwo->public_id, $response->json('data.modules.1.id'));
        $this->assertSame($lessonTwo->public_id, $response->json('data.modules.0.lessons.1.id'));
    }

    public function test_public_catalog_supports_search_category_price_filter_sort_and_pagination(): void
    {
        $web = Category::factory()->create(['name' => 'Web Development', 'slug' => 'web-development']);
        $db = Category::factory()->create(['name' => 'Database', 'slug' => 'database']);
        $instructor = User::factory()->instructor()->create();

        $alpha = Course::factory()->published()->for($web)->for($instructor, 'instructor')->create([
            'title' => 'Alpha Laravel Bootcamp',
            'price_cents' => 0,
            'published_at' => now()->subDays(3),
        ]);
        $beta = Course::factory()->published()->for($web)->for($instructor, 'instructor')->create([
            'title' => 'Beta Laravel Advanced',
            'price_cents' => 2500,
            'published_at' => now()->subDays(1),
        ]);
        $gamma = Course::factory()->published()->for($db)->for($instructor, 'instructor')->create([
            'title' => 'Gamma SQL',
            'price_cents' => 5000,
            'published_at' => now()->subDays(2),
        ]);
        Course::factory()->draft()->for($web)->for($instructor, 'instructor')->create(['title' => 'Laravel Draft']);

        // Search by title.
        $this->getJson('/api/v1/courses?search=Laravel')
            ->assertOk()
            ->assertJsonCount(2, 'data.items');

        // Filter by category slug.
        $this->getJson('/api/v1/courses?category=web-development')
            ->assertOk()
            ->assertJsonCount(2, 'data.items');

        // Multiple categories.
        $this->getJson('/api/v1/courses?categories[]=database')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $gamma->public_id);

        // Price range (free courses only).
        $this->getJson('/api/v1/courses?min_price=0&max_price=0')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $alpha->public_id);

        // Price range (paid only).
        $this->getJson('/api/v1/courses?min_price=1&max_price=3000')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $beta->public_id);

        // Sort by price ascending.
        $this->getJson('/api/v1/courses?sort=price_asc')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $alpha->public_id)
            ->assertJsonPath('data.items.1.id', $beta->public_id)
            ->assertJsonPath('data.items.2.id', $gamma->public_id);

        // Sort by title descending.
        $this->getJson('/api/v1/courses?sort=title_desc')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $gamma->public_id)
            ->assertJsonPath('data.items.1.id', $beta->public_id)
            ->assertJsonPath('data.items.2.id', $alpha->public_id);

        // Default latest sort.
        $this->getJson('/api/v1/courses?sort=latest')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $beta->public_id);

        // Pagination.
        $this->getJson('/api/v1/courses?per_page=1&page=2&sort=price_asc')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $beta->public_id)
            ->assertJsonPath('data.pagination.currentPage', 2)
            ->assertJsonPath('data.pagination.lastPage', 3)
            ->assertJsonPath('data.pagination.perPage', 1)
            ->assertJsonPath('data.pagination.total', 3);
    }

    public function test_catalog_rejects_invalid_filter_parameters(): void
    {
        $this->getJson('/api/v1/courses?sort=insecure_column')
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);

        $this->getJson('/api/v1/courses?category=missing-category')
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);

        $this->getJson('/api/v1/courses?min_price=500&max_price=100')
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);

        $this->getJson('/api/v1/courses?per_page=999')
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);
    }
}
