<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstructorContentTest extends TestCase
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
    private function lessonPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Lesson One',
            'description' => 'Lesson description',
            'content_type' => 'video',
            'content_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'duration' => '10 min',
        ], $overrides);
    }

    public function test_instructor_can_create_update_reorder_and_delete_modules(): void
    {
        $instructor = User::factory()->instructor()->create();
        $course = Course::factory()->draft()->for($instructor, 'instructor')->create();

        $first = $this->withUser($instructor)->postJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules',
            ['title' => '  First Module  ', 'duration' => '15 min', 'position' => 99, 'course_id' => 999]
        );

        $first
            ->assertCreated()
            ->assertJson([
                'success' => true,
                'message' => 'Module created successfully.',
                'data' => [
                    'title' => 'First Module',
                    'duration' => '15 min',
                    'position' => 0,
                ],
            ]);

        $firstId = $first->json('data.id');
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $firstId);
        $this->assertDatabaseHas('course_modules', [
            'public_id' => $firstId,
            'course_id' => $course->id,
            'position' => 0,
        ]);

        $second = $this->withUser($instructor)->postJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules',
            ['title' => 'Second Module']
        )->assertCreated()->assertJsonPath('data.position', 1);
        $secondId = $second->json('data.id');

        $this->withUser($instructor)->putJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$firstId,
            ['title' => 'Updated First Module', 'description' => 'Updated']
        )
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated First Module')
            ->assertJsonPath('data.description', 'Updated');

        // Module must belong to the course in the nested URL.
        $otherCourse = Course::factory()->draft()->for($instructor, 'instructor')->create();
        $this->withUser($instructor)->putJson(
            '/api/v1/instructor/courses/'.$otherCourse->public_id.'/modules/'.$firstId,
            ['title' => 'Wrong Course']
        )->assertStatus(404);

        // Reorder requires every module exactly once.
        $this->withUser($instructor)->postJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/reorder',
            ['ids' => [$firstId]]
        )->assertStatus(422);

        $reordered = $this->withUser($instructor)->postJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/reorder',
            ['ids' => [$secondId, $firstId]]
        );

        $reordered
            ->assertOk()
            ->assertJsonPath('data.0.id', $secondId)
            ->assertJsonPath('data.0.position', 0)
            ->assertJsonPath('data.1.id', $firstId)
            ->assertJsonPath('data.1.position', 1);

        $this->assertDatabaseHas('course_modules', ['public_id' => $secondId, 'position' => 0]);
        $this->assertDatabaseHas('course_modules', ['public_id' => $firstId, 'position' => 1]);

        $this->withUser($instructor)->deleteJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$secondId
        )
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Module deleted successfully.',
                'data' => null,
            ]);

        $this->assertDatabaseMissing('course_modules', ['public_id' => $secondId]);
        $this->assertDatabaseHas('course_modules', ['public_id' => $firstId, 'position' => 0]);
    }

    public function test_module_management_is_isolated_to_course_owner_and_instructors(): void
    {
        $owner = User::factory()->instructor()->create();
        $other = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = Course::factory()->draft()->for($owner, 'instructor')->create();
        $module = CourseModule::factory()->for($course)->create(['title' => 'Owned Module']);
        $lesson = Lesson::factory()->for($module, 'module')->create(['title' => 'Owned Lesson']);

        $this->withUser($other)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/modules', ['title' => 'Nope'])
            ->assertStatus(403);
        $this->withUser($other)->putJson('/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id, ['title' => 'Nope'])
            ->assertStatus(403);
        $this->withUser($other)->deleteJson('/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id)
            ->assertStatus(403);
        $this->withUser($other)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/modules/reorder', ['ids' => [$module->public_id]])
            ->assertStatus(403);

        $this->withUser($other)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons', $this->lessonPayload())
            ->assertStatus(403);
        $this->withUser($other)->putJson('/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons/'.$lesson->public_id, ['title' => 'Nope'])
            ->assertStatus(403);
        $this->withUser($other)->deleteJson('/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons/'.$lesson->public_id)
            ->assertStatus(403);
        $this->withUser($other)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons/reorder', ['ids' => [$lesson->public_id]])
            ->assertStatus(403);

        $this->withUser($student)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/modules', ['title' => 'Nope'])
            ->assertStatus(403);

        $this->assertDatabaseHas('course_modules', ['id' => $module->id, 'title' => 'Owned Module']);
        $this->assertDatabaseHas('lessons', ['id' => $lesson->id, 'title' => 'Owned Lesson']);
        $this->assertDatabaseCount('course_modules', 1);
        $this->assertDatabaseCount('lessons', 1);
    }

    public function test_instructor_can_create_update_reorder_and_delete_lessons_for_all_content_types(): void
    {
        $instructor = User::factory()->instructor()->create();
        $course = Course::factory()->draft()->for($instructor, 'instructor')->create();
        $module = CourseModule::factory()->for($course)->create();

        $video = $this->withUser($instructor)->postJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons',
            $this->lessonPayload(['title' => '  Video Lesson  ', 'course_module_id' => 999, 'position' => 99])
        );

        $video
            ->assertCreated()
            ->assertJson([
                'success' => true,
                'message' => 'Lesson created successfully.',
                'data' => [
                    'title' => 'Video Lesson',
                    'contentType' => 'video',
                    'contentUrl' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                    'position' => 0,
                ],
            ]);

        $videoId = $video->json('data.id');
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $videoId);
        $this->assertDatabaseHas('lessons', [
            'public_id' => $videoId,
            'course_module_id' => $module->id,
            'position' => 0,
        ]);

        $articleId = $this->withUser($instructor)->postJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons',
            [
                'title' => 'Article Lesson',
                'content_type' => 'article',
                'content_body' => 'Read the article content.',
                'content_url' => null,
            ]
        )->assertCreated()->assertJsonPath('data.contentType', 'article')->json('data.id');

        $linkId = $this->withUser($instructor)->postJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons',
            [
                'title' => 'Link Lesson',
                'content_type' => 'link',
                'content_url' => 'https://example.com/resource',
            ]
        )->assertCreated()->assertJsonPath('data.contentType', 'link')->json('data.id');

        $this->withUser($instructor)->putJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons/'.$videoId,
            ['title' => 'Updated Video Lesson', 'description' => 'Updated lesson description']
        )
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated Video Lesson')
            ->assertJsonPath('data.description', 'Updated lesson description');

        // Switching to an article requires article content.
        $this->withUser($instructor)->putJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons/'.$videoId,
            ['content_type' => 'article', 'content_url' => null, 'content_body' => null]
        )
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);

        $this->withUser($instructor)->putJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons/'.$videoId,
            ['content_type' => 'article', 'content_body' => 'Now an article.']
        )
            ->assertOk()
            ->assertJsonPath('data.contentType', 'article')
            ->assertJsonPath('data.contentBody', 'Now an article.');

        // Lesson must belong to module and module to course in nested URLs.
        $otherModule = CourseModule::factory()->for($course)->create();
        $this->withUser($instructor)->putJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$otherModule->public_id.'/lessons/'.$videoId,
            ['title' => 'Wrong Module']
        )->assertStatus(404);

        // Reorder requires every lesson exactly once.
        $this->withUser($instructor)->postJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons/reorder',
            ['ids' => [$videoId, $articleId]]
        )->assertStatus(422);

        $this->withUser($instructor)->postJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons/reorder',
            ['ids' => [$linkId, $videoId, $articleId]]
        )
            ->assertOk()
            ->assertJsonPath('data.0.id', $linkId)
            ->assertJsonPath('data.0.position', 0)
            ->assertJsonPath('data.1.id', $videoId)
            ->assertJsonPath('data.1.position', 1)
            ->assertJsonPath('data.2.id', $articleId)
            ->assertJsonPath('data.2.position', 2);

        $this->withUser($instructor)->deleteJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons/'.$videoId
        )
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Lesson deleted successfully.',
                'data' => null,
            ]);

        $this->assertDatabaseMissing('lessons', ['public_id' => $videoId]);
        $this->assertDatabaseHas('lessons', ['public_id' => $linkId, 'position' => 0]);
        $this->assertDatabaseHas('lessons', ['public_id' => $articleId, 'position' => 1]);
    }

    public function test_lesson_creation_and_update_validate_content_references(): void
    {
        $instructor = User::factory()->instructor()->create();
        $course = Course::factory()->draft()->for($instructor, 'instructor')->create();
        $module = CourseModule::factory()->for($course)->create();
        $base = '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons';

        $invalidPayloads = [
            'missing title' => ['content_type' => 'video', 'content_url' => 'https://example.com/video'],
            'invalid content type' => ['title' => 'Bad', 'content_type' => 'podcast'],
            'missing video url' => ['title' => 'No URL', 'content_type' => 'video'],
            'invalid video url' => ['title' => 'Bad URL', 'content_type' => 'video', 'content_url' => 'javascript:alert(1)'],
            'missing article body' => ['title' => 'No Body', 'content_type' => 'article'],
            'invalid resource url' => [
                'title' => 'Bad resource',
                'content_type' => 'video',
                'content_url' => 'https://example.com/video',
                'resource_url' => 'not-a-url',
            ],
        ];

        foreach ($invalidPayloads as $payload) {
            $this->withUser($instructor)->postJson($base, $payload)
                ->assertStatus(422)
                ->assertJson(['success' => false, 'data' => null]);
        }

        $this->assertDatabaseCount('lessons', 0);
    }

    public function test_published_course_content_rules_prevent_incomplete_publication(): void
    {
        $instructor = User::factory()->instructor()->create();
        $course = Course::factory()->published()->for($instructor, 'instructor')->create([
            'description' => 'Complete',
            'thumbnail' => 'https://example.com/thumb.jpg',
            'level' => 'Beginner',
            'start_date' => '2027-01-01',
        ]);
        $module = CourseModule::factory()->for($course)->create(['position' => 0]);
        $originalLesson = Lesson::factory()->for($module, 'module')->create(['position' => 0]);

        // Cannot add an empty module to a published course.
        $this->withUser($instructor)->postJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules',
            ['title' => 'New Module']
        )
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null]);
        $this->assertDatabaseCount('course_modules', 1);

        // Adding lessons to an existing module of a published course is allowed,
        // and non-final lessons can be removed.
        $addedLessonId = $this->withUser($instructor)->postJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons',
            $this->lessonPayload(['title' => 'Another Lesson'])
        )->assertCreated()->json('data.id');

        $this->withUser($instructor)->deleteJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons/'.$addedLessonId
        )->assertOk();

        // Deleting the last lesson is blocked and rolled back.
        $this->withUser($instructor)->deleteJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id.'/lessons/'.$originalLesson->public_id
        )->assertStatus(422);

        $this->assertDatabaseHas('lessons', ['id' => $originalLesson->id]);
        $this->assertSame(1, $module->lessons()->count());

        // Deleting the last module is blocked.
        $this->withUser($instructor)->deleteJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/modules/'.$module->public_id
        )->assertStatus(422);

        $this->assertDatabaseHas('course_modules', ['id' => $module->id]);
    }

    public function test_public_detail_only_includes_content_after_publication(): void
    {
        $instructor = User::factory()->instructor()->create();
        $category = Category::factory()->create();
        $course = Course::factory()->draft()->for($instructor, 'instructor')->create([
            'category_id' => $category->id,
            'description' => 'Complete',
            'thumbnail' => 'https://example.com/thumb.jpg',
            'level' => 'Beginner',
            'start_date' => '2027-01-01',
        ]);
        $module = CourseModule::factory()->for($course)->create(['title' => 'Draft Module']);
        Lesson::factory()->for($module, 'module')->create(['title' => 'Draft Lesson']);

        $this->getJson('/api/v1/courses/'.$course->public_id)->assertStatus(404);

        $this->withUser($instructor)->putJson('/api/v1/instructor/courses/'.$course->public_id, [
            'status' => 'published',
        ])->assertOk();

        $this->getJson('/api/v1/courses/'.$course->public_id)
            ->assertOk()
            ->assertJsonPath('data.modules.0.title', 'Draft Module')
            ->assertJsonPath('data.modules.0.lessons.0.title', 'Draft Lesson');
    }
}
