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

class InstructorCourseTest extends TestCase
{
    use RefreshDatabase;

    private function withUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test-token')->plainTextToken);
    }

    /**
     * @return array<string, mixed>
     */
    private function validCoursePayload(Category $category, array $overrides = []): array
    {
        return array_merge([
            'title' => 'Laravel from Scratch',
            'description' => 'A complete Laravel course.',
            'thumbnail' => 'https://example.com/thumb.jpg',
            'category_id' => $category->id,
            'level' => 'Beginner',
            'start_date' => '2027-01-15',
            'price_cents' => 0,
            'status' => 'draft',
        ], $overrides);
    }

    public function test_instructor_can_create_a_draft_course_with_server_owned_fields(): void
    {
        $category = Category::factory()->create();
        $instructor = User::factory()->instructor()->create();
        $otherInstructor = User::factory()->instructor()->create();

        $response = $this->withUser($instructor)->postJson('/api/v1/instructor/courses', $this->validCoursePayload($category, [
            'title' => '  My New Course  ',
            'instructor_id' => $otherInstructor->id,
            'published_at' => now()->toISOString(),
            'public_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        ]));

        $response
            ->assertCreated()
            ->assertJson([
                'success' => true,
                'message' => 'Course created successfully.',
                'data' => [
                    'title' => 'My New Course',
                    'status' => 'draft',
                    'publishedAt' => null,
                    'priceCents' => 0,
                    'instructor' => [
                        'id' => $instructor->id,
                        'name' => $instructor->name,
                    ],
                ],
            ]);

        $this->assertDatabaseHas('courses', [
            'title' => 'My New Course',
            'instructor_id' => $instructor->id,
            'category_id' => $category->id,
            'status' => 'draft',
        ]);

        $created = Course::query()->where('title', 'My New Course')->firstOrFail();
        $this->assertNotSame('01ARZ3NDEKTSV4RRFFQ69G5FAV', $created->public_id);
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $created->public_id);
    }

    public function test_instructor_course_list_is_limited_to_own_courses_and_includes_drafts(): void
    {
        $instructor = User::factory()->instructor()->create();
        $other = User::factory()->instructor()->create();
        $ownDraft = Course::factory()->draft()->for($instructor, 'instructor')->create(['title' => 'My Draft']);
        $ownPublished = Course::factory()->published()->for($instructor, 'instructor')->create(['title' => 'My Published']);
        Course::factory()->published()->for($other, 'instructor')->create(['title' => 'Other Instructor Course']);

        $response = $this->withUser($instructor)->getJson('/api/v1/instructor/courses?per_page=50');

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Instructor courses retrieved successfully.')
            ->assertJsonCount(2, 'data.items');

        $ids = collect($response->json('data.items'))->pluck('id');
        $this->assertTrue($ids->contains($ownDraft->public_id));
        $this->assertTrue($ids->contains($ownPublished->public_id));

        $this->withUser($instructor)->getJson('/api/v1/instructor/courses?status=published')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', 'My Published');
    }

    public function test_instructor_can_view_update_and_delete_own_course(): void
    {
        $instructor = User::factory()->instructor()->create();
        $other = User::factory()->instructor()->create();
        $category = Category::factory()->create();
        $newCategory = Category::factory()->create();
        $course = Course::factory()->draft()->for($instructor, 'instructor')->create([
            'title' => 'Original Title',
            'description' => null,
        ]);
        $module = CourseModule::factory()->for($course)->create();
        Lesson::factory()->for($module, 'module')->create();

        $this->withUser($instructor)->getJson('/api/v1/instructor/courses/'.$course->public_id)
            ->assertOk()
            ->assertJsonPath('data.id', $course->public_id)
            ->assertJsonPath('data.modules.0.id', $module->public_id)
            ->assertJsonCount(1, 'data.modules.0.lessons');

        $update = $this->withUser($instructor)->putJson('/api/v1/instructor/courses/'.$course->public_id, [
            'title' => 'Updated Title',
            'description' => 'Updated description',
            'category_id' => $newCategory->id,
            'price_cents' => 4999,
            'instructor_id' => $other->id,
        ]);

        $update
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Course updated successfully.',
                'data' => [
                    'title' => 'Updated Title',
                    'description' => 'Updated description',
                    'priceCents' => 4999,
                    'category' => ['id' => $newCategory->id],
                ],
            ]);

        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'title' => 'Updated Title',
            'price_cents' => 4999,
            'category_id' => $newCategory->id,
            'instructor_id' => $instructor->id,
        ]);

        $this->withUser($instructor)->deleteJson('/api/v1/instructor/courses/'.$course->public_id)
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Course deleted successfully.',
                'data' => null,
            ]);

        $this->assertDatabaseMissing('courses', ['id' => $course->id]);
        $this->assertDatabaseMissing('course_modules', ['id' => $module->id]);
        $this->assertDatabaseCount('lessons', 0);
    }

    public function test_instructors_cannot_view_update_or_delete_another_instructors_course(): void
    {
        $owner = User::factory()->instructor()->create();
        $other = User::factory()->instructor()->create();
        $course = Course::factory()->draft()->for($owner, 'instructor')->create(['title' => 'Owned Course']);

        $this->withUser($other)->getJson('/api/v1/instructor/courses/'.$course->public_id)
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'You do not have permission to access this resource.',
                'data' => null,
            ]);

        $this->withUser($other)->putJson('/api/v1/instructor/courses/'.$course->public_id, [
            'title' => 'Hijacked',
        ])->assertStatus(403);

        $this->withUser($other)->deleteJson('/api/v1/instructor/courses/'.$course->public_id)
            ->assertStatus(403);

        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'title' => 'Owned Course',
            'instructor_id' => $owner->id,
        ]);
    }

    public function test_students_admins_and_guests_are_blocked_from_instructor_course_management(): void
    {
        $category = Category::factory()->create();
        $student = User::factory()->student()->create();
        $admin = User::factory()->admin()->create();
        $instructor = User::factory()->instructor()->create();
        $course = Course::factory()->draft()->for($instructor, 'instructor')->create();

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/instructor/courses')
            ->assertStatus(401)
            ->assertJson(['success' => false, 'message' => 'Unauthenticated.', 'data' => null]);

        // Even a non-JSON Accept header must receive the API 401 envelope.
        $this->get('/api/v1/instructor/courses', ['Accept' => 'text/html'])
            ->assertStatus(401)
            ->assertJson(['success' => false, 'message' => 'Unauthenticated.', 'data' => null]);

        $this->withUser($student)->getJson('/api/v1/instructor/courses')
            ->assertStatus(403)
            ->assertJson(['success' => false, 'data' => null]);

        $this->withUser($student)->postJson('/api/v1/instructor/courses', $this->validCoursePayload($category))
            ->assertStatus(403);
        $this->assertDatabaseCount('courses', 1);

        $this->withUser($admin)->getJson('/api/v1/instructor/courses')
            ->assertStatus(403);
        $this->withUser($admin)->putJson('/api/v1/instructor/courses/'.$course->public_id, ['title' => 'Nope'])
            ->assertStatus(403);
    }

    public function test_course_creation_and_update_validate_input(): void
    {
        $instructor = User::factory()->instructor()->create();

        $this->withUser($instructor)->postJson('/api/v1/instructor/courses', [])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);

        $this->withUser($instructor)->postJson('/api/v1/instructor/courses', [
            'title' => 'Bad Category',
            'category_id' => 999999,
            'price_cents' => -50,
            'level' => 'Expert',
            'start_date' => 'not-a-date',
            'thumbnail' => 'javascript:alert(1)',
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);

        $this->assertDatabaseCount('courses', 0);

        $category = Category::factory()->create();
        $course = Course::factory()->draft()->for($instructor, 'instructor')->create(['title' => 'Valid Title']);

        $this->withUser($instructor)->putJson('/api/v1/instructor/courses/'.$course->public_id, [
            'title' => '',
            'price_cents' => -1,
            'status' => 'archived',
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);

        $this->assertDatabaseHas('courses', ['id' => $course->id, 'title' => 'Valid Title']);
    }

    public function test_incomplete_courses_cannot_be_published(): void
    {
        $instructor = User::factory()->instructor()->create();
        $category = Category::factory()->create();

        // Direct publication on create without modules.
        $this->withUser($instructor)->postJson('/api/v1/instructor/courses', $this->validCoursePayload($category, [
            'status' => 'published',
            'modules' => [],
        ]))
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);

        $this->assertDatabaseCount('courses', 0);

        // Draft without modules cannot be published later.
        $course = Course::factory()->draft()->for($instructor, 'instructor')->create([
            'category_id' => $category->id,
            'description' => 'Description',
            'thumbnail' => 'https://example.com/a.jpg',
            'level' => 'Beginner',
            'start_date' => '2027-02-01',
        ]);

        $this->withUser($instructor)->putJson('/api/v1/instructor/courses/'.$course->public_id, [
            'status' => 'published',
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);

        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'status' => 'draft',
            'published_at' => null,
        ]);

        // Module without lessons still cannot be published.
        $module = CourseModule::factory()->for($course)->create();

        $this->withUser($instructor)->putJson('/api/v1/instructor/courses/'.$course->public_id, [
            'status' => 'published',
        ])
            ->assertStatus(422);

        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'status' => 'draft',
            'published_at' => null,
        ]);

        // Missing description/thumbnail/level/start date also blocks publication.
        Lesson::factory()->for($module, 'module')->create();
        $course->update(['description' => null]);

        $this->withUser($instructor)->putJson('/api/v1/instructor/courses/'.$course->public_id, [
            'status' => 'published',
        ])
            ->assertStatus(422);

        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'status' => 'draft',
            'published_at' => null,
        ]);

        $course->update(['description' => 'Complete description']);

        $publish = $this->withUser($instructor)->putJson('/api/v1/instructor/courses/'.$course->public_id, [
            'status' => 'published',
        ]);

        $publish
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->assertNotNull($publish->json('data.publishedAt'));
        $this->assertNotNull($course->fresh()->published_at);

        // Unpublishing clears the publication timestamp.
        $this->withUser($instructor)->putJson('/api/v1/instructor/courses/'.$course->public_id, [
            'status' => 'draft',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.publishedAt', null);

        $this->assertNull($course->fresh()->published_at);
    }

    public function test_published_course_cannot_be_updated_into_an_invalid_state(): void
    {
        $instructor = User::factory()->instructor()->create();
        $course = Course::factory()->published()->for($instructor, 'instructor')->create([
            'description' => 'Existing description',
        ]);
        $module = CourseModule::factory()->for($course)->create();
        Lesson::factory()->for($module, 'module')->create();

        $this->withUser($instructor)->putJson('/api/v1/instructor/courses/'.$course->public_id, [
            'description' => null,
        ])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);

        $this->assertSame('Existing description', $course->fresh()->description);
        $this->assertSame(CourseStatus::Published, $course->fresh()->status);
    }

    public function test_course_can_be_created_with_nested_modules_and_lessons_in_one_transaction(): void
    {
        $instructor = User::factory()->instructor()->create();
        $category = Category::factory()->create();

        $payload = $this->validCoursePayload($category, [
            'status' => 'published',
            'modules' => [
                [
                    'title' => 'Getting Started',
                    'duration' => '20 min',
                    'lessons' => [
                        [
                            'title' => 'Installation',
                            'description' => 'Install the tools',
                            'content_type' => 'video',
                            'content_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                            'duration' => '10 min',
                        ],
                        [
                            'title' => 'Reading',
                            'content_type' => 'article',
                            'content_body' => 'Read this lesson carefully.',
                        ],
                    ],
                ],
            ],
        ]);

        $response = $this->withUser($instructor)->postJson('/api/v1/instructor/courses', $payload);

        $response
            ->assertCreated()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.modulesCount', 1)
            ->assertJsonPath('data.lessonsCount', 2)
            ->assertJsonPath('data.modules.0.title', 'Getting Started')
            ->assertJsonPath('data.modules.0.lessons.0.title', 'Installation')
            ->assertJsonPath('data.modules.0.lessons.1.title', 'Reading');

        $this->assertDatabaseCount('courses', 1);
        $this->assertDatabaseCount('course_modules', 1);
        $this->assertDatabaseCount('lessons', 2);
        $this->assertNotNull($response->json('data.publishedAt'));

        // A failure inside the transaction leaves no partial records behind.
        $badPayload = $this->validCoursePayload($category, [
            'status' => 'published',
            'modules' => [
                [
                    'title' => 'Will Roll Back',
                    'lessons' => [
                        [
                            'title' => 'Broken Video',
                            'content_type' => 'video',
                            'content_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                        ],
                    ],
                ],
                [
                    'title' => 'Empty Module',
                    'lessons' => [],
                ],
            ],
        ]);

        $this->withUser($instructor)->postJson('/api/v1/instructor/courses', $badPayload)
            ->assertStatus(422);

        $this->assertDatabaseCount('courses', 1);
        $this->assertDatabaseCount('course_modules', 1);
        $this->assertDatabaseCount('lessons', 2);
        $this->assertDatabaseMissing('courses', ['title' => 'Laravel from Scratch', 'status' => 'draft']);
    }
}
