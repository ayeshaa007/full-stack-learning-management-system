<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    private function withUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test-token')->plainTextToken);
    }

    public function test_admin_can_create_view_update_and_delete_unused_categories(): void
    {
        $admin = User::factory()->admin()->create();

        $created = $this->withUser($admin)->postJson('/api/v1/admin/categories', [
            'name' => '  Data Science  ',
            'icon' => '  chart  ',
        ]);

        $created
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Category created successfully.')
            ->assertJsonPath('data.name', 'Data Science')
            ->assertJsonPath('data.slug', 'data-science')
            ->assertJsonPath('data.icon', 'chart')
            ->assertJsonPath('data.coursesCount', 0)
            ->assertJsonPath('data.publishedCoursesCount', 0);

        $categoryId = $created->json('data.id');
        $this->assertIsInt($categoryId);
        $this->assertDatabaseHas('categories', [
            'id' => $categoryId,
            'name' => 'Data Science',
            'slug' => 'data-science',
            'icon' => 'chart',
        ]);

        $this->withUser($admin)
            ->postJson('/api/v1/admin/categories', ['name' => 'Data Science'])
            ->assertStatus(422);
        $this->withUser($admin)
            ->postJson('/api/v1/admin/categories', ['name' => 'Explicit Slug', 'slug' => 'design-tools'])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'design-tools');
        $this->withUser($admin)
            ->postJson('/api/v1/admin/categories', ['name' => 'Another', 'slug' => 'design-tools'])
            ->assertStatus(422);
        $this->withUser($admin)
            ->postJson('/api/v1/admin/categories', ['name' => 'Bad Slug', 'slug' => 'Not A Slug!'])
            ->assertStatus(422);

        $this->withUser($admin)
            ->getJson('/api/v1/admin/categories/'.$categoryId)
            ->assertOk()
            ->assertJsonPath('message', 'Category retrieved successfully.')
            ->assertJsonPath('data.name', 'Data Science');

        $this->withUser($admin)
            ->putJson('/api/v1/admin/categories/'.$categoryId, [
                'name' => 'Applied Data Science',
                'slug' => 'applied-data',
                'icon' => null,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Category updated successfully.')
            ->assertJsonPath('data.name', 'Applied Data Science')
            ->assertJsonPath('data.slug', 'applied-data')
            ->assertJsonPath('data.icon', null);

        $this->assertDatabaseHas('categories', [
            'id' => $categoryId,
            'name' => 'Applied Data Science',
            'slug' => 'applied-data',
            'icon' => null,
        ]);

        $this->withUser($admin)
            ->putJson('/api/v1/admin/categories/'.$categoryId, ['slug' => 'design-tools'])
            ->assertStatus(422);

        $this->withUser($admin)
            ->deleteJson('/api/v1/admin/categories/'.$categoryId)
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Category deleted successfully.',
                'data' => null,
            ]);
        $this->assertDatabaseMissing('categories', ['id' => $categoryId]);
    }

    public function test_admin_can_list_and_filter_categories_with_dependency_counts(): void
    {
        $admin = User::factory()->admin()->create();
        $instructor = User::factory()->instructor()->create();
        $used = Category::factory()->create(['name' => 'Used Category']);
        $empty = Category::factory()->create(['name' => 'Empty Category']);
        Course::factory()->published()->for($instructor, 'instructor')->for($used)->create();
        Course::factory()->draft()->for($instructor, 'instructor')->for($used)->create();

        $response = $this->withUser($admin)->getJson('/api/v1/admin/categories?per_page=1&page=1');

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Categories retrieved successfully.')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.pagination.lastPage', 2);

        $this->withUser($admin)
            ->getJson('/api/v1/admin/categories?search=Used')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.name', 'Used Category')
            ->assertJsonPath('data.items.0.coursesCount', 2)
            ->assertJsonPath('data.items.0.publishedCoursesCount', 1);

        $this->withUser($admin)
            ->getJson('/api/v1/admin/categories/'.$empty->id)
            ->assertOk()
            ->assertJsonPath('data.coursesCount', 0);
    }

    public function test_admin_cannot_delete_category_that_still_has_courses(): void
    {
        $admin = User::factory()->admin()->create();
        $instructor = User::factory()->instructor()->create();
        $category = Category::factory()->create();
        $course = Course::factory()->draft()->for($instructor, 'instructor')->for($category)->create();

        $this->withUser($admin)
            ->deleteJson('/api/v1/admin/categories/'.$category->id)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'This category cannot be deleted while courses are assigned to it.');

        $this->assertDatabaseHas('categories', ['id' => $category->id]);
        $this->assertDatabaseHas('courses', ['id' => $course->id, 'category_id' => $category->id]);

        $this->withUser($admin)
            ->deleteJson('/api/v1/admin/categories/999999')
            ->assertStatus(404);
    }
}
