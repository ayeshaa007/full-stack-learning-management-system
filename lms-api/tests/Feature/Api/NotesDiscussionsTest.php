<?php

namespace Tests\Feature\Api;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\DiscussionComment;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotesDiscussionsTest extends TestCase
{
    use RefreshDatabase;

    private function withUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test-token')->plainTextToken);
    }

    /**
     * @return array{0: Course, 1: CourseModule, 2: Lesson, 3: Lesson}
     */
    private function courseWithLessons(): array
    {
        $instructor = User::factory()->instructor()->create();
        $course = Course::factory()->published()->free()->for($instructor, 'instructor')->create();
        $module = CourseModule::factory()->for($course)->create(['position' => 0]);
        $lessonOne = Lesson::factory()->for($module, 'module')->create([
            'title' => 'Lesson One',
            'position' => 0,
        ]);
        $lessonTwo = Lesson::factory()->for($module, 'module')->create([
            'title' => 'Lesson Two',
            'position' => 1,
        ]);

        return [$course, $module, $lessonOne, $lessonTwo];
    }

    public function test_student_can_create_list_update_and_delete_own_lesson_notes(): void
    {
        [$course, $module, $lessonOne] = $this->courseWithLessons();
        $otherCourse = Course::factory()->published()->free()->create();
        $otherModule = CourseModule::factory()->for($otherCourse)->create();
        $otherLesson = Lesson::factory()->for($otherModule, 'module')->create();

        $studentA = User::factory()->student()->create();
        $studentB = User::factory()->student()->create();
        $studentC = User::factory()->student()->create();
        Enrollment::factory()->for($studentA, 'user')->for($course, 'course')->create();
        Enrollment::factory()->for($studentB, 'user')->for($course, 'course')->create();

        $created = $this->withUser($studentA)->postJson(
            '/api/v1/student/lessons/'.$lessonOne->public_id.'/notes',
            [
                'content' => '  My first note  ',
                'user_id' => $studentB->id,
                'lesson_id' => $otherLesson->id,
                'public_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            ]
        );

        $created->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Note created successfully.')
            ->assertJsonPath('data.content', 'My first note')
            ->assertJsonPath('data.lessonId', $lessonOne->public_id);

        $noteOneId = $created->json('data.id');
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $noteOneId);
        $this->assertNotSame('01ARZ3NDEKTSV4RRFFQ69G5FAV', $noteOneId);
        $this->assertDatabaseHas('lesson_notes', [
            'public_id' => $noteOneId,
            'user_id' => $studentA->id,
            'lesson_id' => $lessonOne->id,
            'content' => 'My first note',
        ]);

        $second = $this->withUser($studentA)->postJson(
            '/api/v1/student/lessons/'.$lessonOne->public_id.'/notes',
            ['content' => 'Second note']
        );
        $second->assertCreated();
        $noteTwoId = $second->json('data.id');

        $list = $this->withUser($studentA)->getJson('/api/v1/student/lessons/'.$lessonOne->public_id.'/notes');
        $list->assertOk()
            ->assertJsonPath('message', 'Lesson notes retrieved successfully.')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $noteOneId)
            ->assertJsonPath('data.1.id', $noteTwoId);

        // Notes are personal: another enrolled student sees an empty list.
        $this->withUser($studentB)->getJson('/api/v1/student/lessons/'.$lessonOne->public_id.'/notes')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Non-enrolled students cannot read or create notes for the lesson.
        $this->withUser($studentC)->getJson('/api/v1/student/lessons/'.$lessonOne->public_id.'/notes')
            ->assertStatus(403);
        $this->withUser($studentC)->postJson(
            '/api/v1/student/lessons/'.$lessonOne->public_id.'/notes',
            ['content' => 'Not enrolled']
        )->assertStatus(403);

        // Only the owner can update or delete a note.
        $this->withUser($studentA)->putJson('/api/v1/student/notes/'.$noteOneId, [
            'content' => '  Updated note  ',
            'user_id' => $studentB->id,
            'lesson_id' => $otherLesson->id,
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Note updated successfully.')
            ->assertJsonPath('data.content', 'Updated note')
            ->assertJsonPath('data.lessonId', $lessonOne->public_id);

        $this->assertDatabaseHas('lesson_notes', [
            'public_id' => $noteOneId,
            'user_id' => $studentA->id,
            'lesson_id' => $lessonOne->id,
            'content' => 'Updated note',
        ]);

        $this->withUser($studentB)->putJson('/api/v1/student/notes/'.$noteOneId, ['content' => 'Hacked'])
            ->assertStatus(403);
        $this->withUser($studentB)->deleteJson('/api/v1/student/notes/'.$noteOneId)
            ->assertStatus(403);
        $this->withUser($studentC)->putJson('/api/v1/student/notes/'.$noteOneId, ['content' => 'Hacked'])
            ->assertStatus(403);
        $this->assertDatabaseHas('lesson_notes', ['public_id' => $noteOneId, 'content' => 'Updated note']);

        // Validation.
        foreach ([
            [],
            ['content' => '   '],
            ['content' => str_repeat('a', 5001)],
        ] as $payload) {
            $this->withUser($studentA)->postJson(
                '/api/v1/student/lessons/'.$lessonOne->public_id.'/notes',
                $payload
            )->assertStatus(422)->assertJson(['success' => false, 'data' => null]);
        }
        $this->withUser($studentA)->putJson('/api/v1/student/notes/'.$noteOneId, ['content' => ''])
            ->assertStatus(422);

        $this->withUser($studentA)->deleteJson('/api/v1/student/notes/'.$noteOneId)
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Note deleted successfully.',
                'data' => null,
            ]);
        $this->assertDatabaseMissing('lesson_notes', ['public_id' => $noteOneId]);
        $this->withUser($studentA)->deleteJson('/api/v1/student/notes/'.$noteOneId)
            ->assertStatus(404);
        $this->assertDatabaseCount('lesson_notes', 1);
    }

    public function test_lesson_notes_are_inaccessible_when_course_is_draft(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $draftCourse = Course::factory()->draft()->free()->for($instructor, 'instructor')->create();
        $module = CourseModule::factory()->for($draftCourse)->create();
        $lesson = Lesson::factory()->for($module, 'module')->create();
        Enrollment::factory()->for($student, 'user')->for($draftCourse, 'course')->create();

        $this->withUser($student)->getJson('/api/v1/student/lessons/'.$lesson->public_id.'/notes')
            ->assertStatus(404);
        $this->withUser($student)->postJson('/api/v1/student/lessons/'.$lesson->public_id.'/notes', [
            'content' => 'Draft note',
        ])->assertStatus(404);
        $this->assertDatabaseCount('lesson_notes', 0);

        // A note created while published becomes read-only for the student
        // once the course is unpublished.
        $publishedCourse = Course::factory()->published()->free()->for($instructor, 'instructor')->create();
        $publishedModule = CourseModule::factory()->for($publishedCourse)->create();
        $publishedLesson = Lesson::factory()->for($publishedModule, 'module')->create();
        Enrollment::factory()->for($student, 'user')->for($publishedCourse, 'course')->create();
        $note = LessonNote::factory()->create([
            'user_id' => $student->id,
            'lesson_id' => $publishedLesson->id,
            'content' => 'Original',
        ]);

        $this->withUser($student)->putJson('/api/v1/student/notes/'.$note->public_id, ['content' => 'Changed'])
            ->assertOk();

        $publishedCourse->update([
            'status' => \App\Enums\CourseStatus::Draft,
            'published_at' => null,
        ]);

        $this->withUser($student)->putJson('/api/v1/student/notes/'.$note->public_id, ['content' => 'Blocked'])
            ->assertStatus(403);
        $this->assertDatabaseHas('lesson_notes', ['id' => $note->id, 'content' => 'Changed']);
        $this->assertDatabaseHas('course_modules', ['id' => $publishedModule->id]);
    }

    public function test_students_can_list_and_post_discussion_comments_with_ownership_rules(): void
    {
        [$course, $module, $lessonOne, $lessonTwo] = $this->courseWithLessons();
        $otherCourse = Course::factory()->published()->free()->create();
        $otherModule = CourseModule::factory()->for($otherCourse)->create();
        $otherLesson = Lesson::factory()->for($otherModule, 'module')->create();

        $studentA = User::factory()->student()->create(['name' => 'Student Alpha']);
        $studentB = User::factory()->student()->create(['name' => 'Student Beta']);
        $studentC = User::factory()->student()->create();
        Enrollment::factory()->for($studentA, 'user')->for($course, 'course')->create();
        Enrollment::factory()->for($studentB, 'user')->for($course, 'course')->create();

        $courseComment = $this->withUser($studentA)->postJson(
            '/api/v1/student/courses/'.$course->public_id.'/discussions',
            [
                'content' => '  Course question  ',
                'user_id' => $studentB->id,
                'course_id' => $otherCourse->id,
                'public_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            ]
        );

        $courseComment->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Comment posted successfully.')
            ->assertJsonPath('data.content', 'Course question')
            ->assertJsonPath('data.courseId', $course->public_id)
            ->assertJsonPath('data.lessonId', null)
            ->assertJsonPath('data.author', ['id' => $studentA->id, 'name' => 'Student Alpha'])
            ->assertJsonPath('data.canEdit', true)
            ->assertJsonMissingPath('data.author.email')
            ->assertJsonMissingPath('data.author.password');

        $courseCommentId = $courseComment->json('data.id');
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $courseCommentId);
        $this->assertDatabaseHas('discussion_comments', [
            'public_id' => $courseCommentId,
            'course_id' => $course->id,
            'lesson_id' => null,
            'user_id' => $studentA->id,
            'content' => 'Course question',
        ]);

        $lessonComment = $this->withUser($studentA)->postJson(
            '/api/v1/student/courses/'.$course->public_id.'/discussions',
            ['content' => 'Lesson one question', 'lesson_id' => $lessonOne->public_id]
        );
        $lessonComment->assertCreated()
            ->assertJsonPath('data.lessonId', $lessonOne->public_id);
        $lessonCommentId = $lessonComment->json('data.id');

        $betaComment = $this->withUser($studentB)->postJson(
            '/api/v1/student/courses/'.$course->public_id.'/discussions',
            ['content' => 'Beta comment on lesson two', 'lesson_id' => $lessonTwo->public_id]
        );
        $betaComment->assertCreated()
            ->assertJsonPath('data.author.name', 'Student Beta')
            ->assertJsonPath('data.canEdit', true);
        $betaCommentId = $betaComment->json('data.id');

        $all = $this->withUser($studentB)->getJson('/api/v1/student/courses/'.$course->public_id.'/discussions');
        $all->assertOk()
            ->assertJsonPath('message', 'Course discussions retrieved successfully.')
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $courseCommentId)
            ->assertJsonPath('data.0.canEdit', false)
            ->assertJsonPath('data.1.id', $lessonCommentId)
            ->assertJsonPath('data.2.id', $betaCommentId)
            ->assertJsonPath('data.2.canEdit', true)
            ->assertJsonMissingPath('data.0.author.email');

        $filtered = $this->withUser($studentB)
            ->getJson('/api/v1/student/courses/'.$course->public_id.'/discussions?lesson='.$lessonOne->public_id);
        $filtered->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $lessonCommentId);

        // Non-enrolled students cannot access discussions.
        $this->withUser($studentC)->getJson('/api/v1/student/courses/'.$course->public_id.'/discussions')
            ->assertStatus(403);
        $this->withUser($studentC)->postJson(
            '/api/v1/student/courses/'.$course->public_id.'/discussions',
            ['content' => 'Not enrolled']
        )->assertStatus(403);

        // Validation and lesson/course relationship checks.
        foreach ([
            [],
            ['content' => '   '],
            ['content' => str_repeat('a', 5001)],
            ['content' => 'Cross-course lesson', 'lesson_id' => $otherLesson->public_id],
            ['content' => 'Unknown lesson', 'lesson_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'],
        ] as $payload) {
            $this->withUser($studentA)->postJson(
                '/api/v1/student/courses/'.$course->public_id.'/discussions',
                $payload
            )->assertStatus(422)->assertJson(['success' => false, 'data' => null]);
        }
        $this->withUser($studentA)->getJson(
            '/api/v1/student/courses/'.$course->public_id.'/discussions?lesson='.$otherLesson->public_id
        )->assertStatus(422);

        // Only the owner can edit or delete a comment.
        $this->withUser($studentA)->putJson('/api/v1/student/discussions/'.$courseCommentId, [
            'content' => '  Edited course question  ',
            'user_id' => $studentB->id,
            'course_id' => $otherCourse->id,
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Comment updated successfully.')
            ->assertJsonPath('data.content', 'Edited course question')
            ->assertJsonPath('data.canEdit', true);

        $this->assertDatabaseHas('discussion_comments', [
            'public_id' => $courseCommentId,
            'user_id' => $studentA->id,
            'course_id' => $course->id,
            'content' => 'Edited course question',
        ]);

        $this->withUser($studentB)->putJson('/api/v1/student/discussions/'.$courseCommentId, ['content' => 'Hacked'])
            ->assertStatus(403);
        $this->withUser($studentB)->deleteJson('/api/v1/student/discussions/'.$courseCommentId)
            ->assertStatus(403);
        $this->withUser($studentA)->putJson('/api/v1/student/discussions/'.$courseCommentId, ['content' => ''])
            ->assertStatus(422);
        $this->assertDatabaseHas('discussion_comments', [
            'public_id' => $courseCommentId,
            'content' => 'Edited course question',
        ]);

        $this->withUser($studentA)->deleteJson('/api/v1/student/discussions/'.$lessonCommentId)
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Comment deleted successfully.',
                'data' => null,
            ]);
        $this->assertDatabaseMissing('discussion_comments', ['public_id' => $lessonCommentId]);
        $this->withUser($studentA)->deleteJson('/api/v1/student/discussions/'.$lessonCommentId)
            ->assertStatus(404);

        $this->withUser($studentB)->deleteJson('/api/v1/student/discussions/'.$betaCommentId)
            ->assertOk();
        $this->withUser($studentA)->getJson('/api/v1/student/courses/'.$course->public_id.'/discussions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $courseCommentId);

        $this->assertDatabaseHas('course_modules', ['id' => $module->id]);
        $this->assertDatabaseCount('discussion_comments', 1);
    }

    public function test_draft_course_discussions_are_not_accessible_to_students(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $draftCourse = Course::factory()->draft()->free()->for($instructor, 'instructor')->create();
        $module = CourseModule::factory()->for($draftCourse)->create();
        $lesson = Lesson::factory()->for($module, 'module')->create();
        Enrollment::factory()->for($student, 'user')->for($draftCourse, 'course')->create();
        DiscussionComment::factory()->create([
            'course_id' => $draftCourse->id,
            'lesson_id' => $lesson->id,
            'user_id' => $student->id,
            'content' => 'Draft discussion',
        ]);

        $this->withUser($student)->getJson('/api/v1/student/courses/'.$draftCourse->public_id.'/discussions')
            ->assertStatus(404);
        $this->withUser($student)->postJson(
            '/api/v1/student/courses/'.$draftCourse->public_id.'/discussions',
            ['content' => 'Draft comment']
        )->assertStatus(404);
        $this->assertDatabaseCount('discussion_comments', 1);

        // Unpublishing a course blocks editing/deleting its comments.
        $publishedCourse = Course::factory()->published()->free()->for($instructor, 'instructor')->create();
        Enrollment::factory()->for($student, 'user')->for($publishedCourse, 'course')->create();
        $comment = DiscussionComment::factory()->create([
            'course_id' => $publishedCourse->id,
            'user_id' => $student->id,
            'content' => 'Visible comment',
        ]);

        $this->withUser($student)->putJson('/api/v1/student/discussions/'.$comment->public_id, [
            'content' => 'Edited while published',
        ])->assertOk();

        $publishedCourse->update([
            'status' => \App\Enums\CourseStatus::Draft,
            'published_at' => null,
        ]);

        $this->withUser($student)->putJson('/api/v1/student/discussions/'.$comment->public_id, [
            'content' => 'Blocked edit',
        ])->assertStatus(403);
        $this->assertDatabaseHas('discussion_comments', [
            'id' => $comment->id,
            'content' => 'Edited while published',
        ]);
    }

    public function test_non_student_roles_and_guests_are_blocked_from_notes_and_discussions(): void
    {
        [$course, $module, $lessonOne] = $this->courseWithLessons();
        $instructor = User::factory()->instructor()->create();
        $admin = User::factory()->admin()->create();

        $this->getJson('/api/v1/student/lessons/'.$lessonOne->public_id.'/notes')->assertStatus(401);
        $this->getJson('/api/v1/student/courses/'.$course->public_id.'/discussions')->assertStatus(401);

        foreach ([$instructor, $admin] as $user) {
            $this->withUser($user)->getJson('/api/v1/student/lessons/'.$lessonOne->public_id.'/notes')
                ->assertStatus(403);
            $this->withUser($user)->postJson('/api/v1/student/lessons/'.$lessonOne->public_id.'/notes', [
                'content' => 'Nope',
            ])->assertStatus(403);
            $this->withUser($user)->getJson('/api/v1/student/courses/'.$course->public_id.'/discussions')
                ->assertStatus(403);
            $this->withUser($user)->postJson('/api/v1/student/courses/'.$course->public_id.'/discussions', [
                'content' => 'Nope',
            ])->assertStatus(403);
        }

        $this->assertDatabaseCount('lesson_notes', 0);
        $this->assertDatabaseCount('discussion_comments', 0);
        $this->assertDatabaseHas('course_modules', ['id' => $module->id]);
    }
}
