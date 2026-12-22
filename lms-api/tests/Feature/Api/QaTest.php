<?php

namespace Tests\Feature\Api;

use App\Models\Course;
use App\Models\CourseAnswer;
use App\Models\CourseQuestion;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class QaTest extends TestCase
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

    private function course(User $instructor, array $attributes = []): Course
    {
        return Course::factory()->published()->free()->for($instructor, 'instructor')->create(array_merge([
            'title' => 'Q&A Course',
        ], $attributes));
    }

    private function enroll(User $student, Course $course): Enrollment
    {
        return Enrollment::factory()->for($student, 'user')->for($course, 'course')->create();
    }

    private function ask(User $student, Course $course, array $payload): TestResponse
    {
        return $this->withUser($student)->postJson(
            '/api/v1/student/courses/'.$course->public_id.'/questions',
            $payload
        );
    }

    private function answer(User $instructor, CourseQuestion $question, array $payload): TestResponse
    {
        return $this->withUser($instructor)->postJson(
            '/api/v1/instructor/questions/'.$question->public_id.'/answers',
            $payload
        );
    }

    public function test_public_qa_listing_returns_questions_and_answers_only_for_published_courses(): void
    {
        $instructor = User::factory()->instructor()->create(['name' => 'Instructor One']);
        $otherInstructor = User::factory()->instructor()->create(['name' => 'Instructor Two']);
        $student = User::factory()->student()->create(['name' => 'Curious Student']);
        $course = $this->course($instructor);
        $draft = Course::factory()->draft()->free()->for($instructor, 'instructor')->create();
        $this->enroll($student, $course);

        $question = $this->ask($student, $course, [
            'title' => '  How do modules unlock?  ',
            'content' => '  Are modules released weekly?  ',
        ]);
        $question->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Question posted successfully.')
            ->assertJsonPath('data.title', 'How do modules unlock?')
            ->assertJsonPath('data.content', 'Are modules released weekly?')
            ->assertJsonPath('data.courseId', $course->public_id)
            ->assertJsonPath('data.author.name', 'Curious Student')
            ->assertJsonPath('data.answersCount', 0)
            ->assertJsonPath('data.answers', [])
            ->assertJsonPath('data.canEdit', true);

        $questionId = $question->json('data.id');
        $this->assertIsString($questionId);
        $this->assertSame(26, strlen($questionId));

        $questionModel = CourseQuestion::where('public_id', $questionId)->firstOrFail();

        $postedAnswer = $this->answer($instructor, $questionModel, [
            'content' => '  Yes, one module is released each week.  ',
        ]);
        $postedAnswer->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Answer posted successfully.')
            ->assertJsonPath('data.questionId', $questionId)
            ->assertJsonPath('data.content', 'Yes, one module is released each week.')
            ->assertJsonPath('data.author.name', 'Instructor One')
            ->assertJsonPath('data.canEdit', true);

        $listing = $this->withGuest()->getJson('/api/v1/courses/'.$course->public_id.'/questions');
        $listing->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Course questions retrieved successfully.')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $questionId)
            ->assertJsonPath('data.items.0.title', 'How do modules unlock?')
            ->assertJsonPath('data.items.0.answersCount', 1)
            ->assertJsonPath('data.items.0.answers.0.content', 'Yes, one module is released each week.')
            ->assertJsonPath('data.items.0.answers.0.questionId', $questionId)
            ->assertJsonPath('data.items.0.answers.0.author.name', 'Instructor One')
            ->assertJsonPath('data.items.0.canEdit', false)
            ->assertJsonPath('data.items.0.answers.0.canEdit', false)
            ->assertJsonMissingPath('data.items.0.author.email')
            ->assertJsonMissingPath('data.items.0.answers.0.author.email')
            ->assertJsonPath('data.pagination.total', 1);

        $this->assertStringNotContainsString($student->email, $listing->getContent());
        $this->assertStringNotContainsString($instructor->email, $listing->getContent());
        $this->assertStringNotContainsString($otherInstructor->email, $listing->getContent());

        $this->withGuest()->getJson('/api/v1/courses/'.$draft->public_id.'/questions')->assertStatus(404);
    }

    public function test_question_creation_requires_enrolled_student_and_validation(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $outsider = User::factory()->student()->create();
        $admin = User::factory()->admin()->create();
        $course = $this->course($instructor);
        $draft = Course::factory()->draft()->free()->for($instructor, 'instructor')->create();
        $this->enroll($student, $course);
        $this->enroll($student, $draft);

        $payload = ['title' => 'A question', 'content' => 'Some details'];

        $this->withGuest()->postJson('/api/v1/student/courses/'.$course->public_id.'/questions', $payload)
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Unauthenticated.');

        $this->withUser($instructor)->postJson('/api/v1/student/courses/'.$course->public_id.'/questions', $payload)
            ->assertStatus(403);
        $this->withUser($admin)->postJson('/api/v1/student/courses/'.$course->public_id.'/questions', $payload)
            ->assertStatus(403);

        $this->ask($outsider, $course, $payload)->assertStatus(403);
        $this->ask($student, $draft, $payload)->assertStatus(404);

        foreach ([
            ['title' => 'Only title'],
            ['title' => 'Blank content', 'content' => '   '],
            ['title' => str_repeat('t', 256), 'content' => 'Valid content'],
            ['title' => 'Too long content', 'content' => str_repeat('c', 5001)],
        ] as $invalid) {
            $this->ask($student, $course, $invalid)
                ->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('data', null);
        }

        $this->assertDatabaseCount('course_questions', 0);

        // Blank optional title is normalized to null; ignores client ownership fields.
        $created = $this->ask($student, $course, [
            'title' => '   ',
            'content' => '  Question body  ',
            'user_id' => $outsider->id,
            'course_id' => 9999,
        ]);
        $created->assertStatus(201)
            ->assertJsonPath('data.title', null)
            ->assertJsonPath('data.content', 'Question body')
            ->assertJsonPath('data.author.name', $student->name);

        $question = CourseQuestion::query()->firstOrFail();
        $this->assertSame($student->id, (int) $question->user_id);
        $this->assertSame($course->id, (int) $question->course_id);
    }

    public function test_student_questions_can_only_be_changed_by_their_owner(): void
    {
        $instructor = User::factory()->instructor()->create();
        $owner = User::factory()->student()->create();
        $otherStudent = User::factory()->student()->create();
        $course = $this->course($instructor);
        $this->enroll($owner, $course);
        $this->enroll($otherStudent, $course);

        $question = $this->ask($owner, $course, [
            'title' => 'Original title',
            'content' => 'Original question body',
        ])->assertStatus(201)->json('data');

        $questionModel = CourseQuestion::where('public_id', $question['id'])->firstOrFail();
        $this->answer($instructor, $questionModel, ['content' => 'Helpful answer'])->assertStatus(201);

        // Non-owner student, the instructor and guests cannot update/delete.
        $this->withUser($otherStudent)->putJson('/api/v1/student/questions/'.$question['id'], [
            'content' => 'Hijacked',
        ])->assertStatus(403);
        $this->withUser($otherStudent)->deleteJson('/api/v1/student/questions/'.$question['id'])
            ->assertStatus(403);
        $this->withUser($instructor)->putJson('/api/v1/student/questions/'.$question['id'], [
            'content' => 'Hijacked',
        ])->assertStatus(403);
        $this->withUser($instructor)->deleteJson('/api/v1/student/questions/'.$question['id'])
            ->assertStatus(403);

        $this->withGuest()->putJson('/api/v1/student/questions/'.$question['id'], ['content' => 'Guest change'])
            ->assertStatus(401);
        $this->withGuest()->deleteJson('/api/v1/student/questions/'.$question['id'])->assertStatus(401);

        $this->assertDatabaseHas('course_questions', [
            'id' => $questionModel->id,
            'content' => 'Original question body',
        ]);
        $this->assertDatabaseCount('course_answers', 1);

        // Owner validation failures leave the record untouched.
        $this->withUser($owner)->putJson('/api/v1/student/questions/'.$question['id'], [
            'content' => '   ',
        ])->assertStatus(422);
        $this->withUser($owner)->putJson('/api/v1/student/questions/'.$question['id'], [
            'title' => str_repeat('t', 256),
        ])->assertStatus(422);

        $updated = $this->withUser($owner)->putJson('/api/v1/student/questions/'.$question['id'], [
            'title' => '  Updated title  ',
            'content' => '  Updated question body  ',
        ]);
        $updated->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Question updated successfully.')
            ->assertJsonPath('data.title', 'Updated title')
            ->assertJsonPath('data.content', 'Updated question body')
            ->assertJsonPath('data.canEdit', true)
            ->assertJsonPath('data.answers.0.content', 'Helpful answer');

        // Title can be cleared and content-only updates preserve the title.
        $this->withUser($owner)->putJson('/api/v1/student/questions/'.$question['id'], [
            'title' => '   ',
        ])->assertOk()->assertJsonPath('data.title', null);
        $this->withUser($owner)->putJson('/api/v1/student/questions/'.$question['id'], [
            'content' => 'Final body',
        ])->assertOk()
            ->assertJsonPath('data.title', null)
            ->assertJsonPath('data.content', 'Final body');

        // Unknown public id returns the standard 404 envelope.
        $this->withUser($owner)->deleteJson('/api/v1/student/questions/01ARZ3NDEKTSV4RRFFQ69G5FAV')
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Resource not found.');

        // Owner deletes the question; its answers are removed with it.
        $this->withUser($owner)->deleteJson('/api/v1/student/questions/'.$question['id'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Question deleted successfully.')
            ->assertJsonPath('data', null);

        $this->assertDatabaseCount('course_questions', 0);
        $this->assertDatabaseCount('course_answers', 0);
    }

    public function test_only_the_course_owning_instructor_can_answer_questions(): void
    {
        $ownerInstructor = User::factory()->instructor()->create(['name' => 'Owner Instructor']);
        $otherInstructor = User::factory()->instructor()->create(['name' => 'Other Instructor']);
        $student = User::factory()->student()->create();
        $course = $this->course($ownerInstructor);
        $otherCourse = $this->course($otherInstructor, ['title' => 'Other Course']);
        $this->enroll($student, $course);

        $question = $this->ask($student, $course, [
            'title' => 'Clarification',
            'content' => 'Could you explain the assignment?',
        ])->assertStatus(201)->json('data');
        $questionModel = CourseQuestion::where('public_id', $question['id'])->firstOrFail();

        // Students, admins and guests cannot use instructor answer endpoints.
        $this->withGuest()->postJson('/api/v1/instructor/questions/'.$question['id'].'/answers', ['content' => 'Guest'])
            ->assertStatus(401);
        $this->withUser($student)->postJson('/api/v1/instructor/questions/'.$question['id'].'/answers', [
            'content' => 'Student answer',
        ])->assertStatus(403);
        $admin = User::factory()->admin()->create();
        $this->withUser($admin)->postJson('/api/v1/instructor/questions/'.$question['id'].'/answers', [
            'content' => 'Admin answer',
        ])->assertStatus(403);

        // Another instructor who does not own the course cannot answer.
        $this->answer($otherInstructor, $questionModel, ['content' => 'Not my course'])
            ->assertStatus(403);

        // Validation applies to the owning instructor.
        $this->answer($ownerInstructor, $questionModel, ['content' => '   '])
            ->assertStatus(422);
        $this->answer($ownerInstructor, $questionModel, ['content' => str_repeat('a', 5001)])
            ->assertStatus(422);
        $this->assertDatabaseCount('course_answers', 0);

        // Owner instructor can post an answer; server sets question and author.
        $answer = $this->answer($ownerInstructor, $questionModel, [
            'content' => '  Check the rubric in module two.  ',
            'user_id' => $otherInstructor->id,
        ]);
        $answer->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Answer posted successfully.')
            ->assertJsonPath('data.questionId', $question['id'])
            ->assertJsonPath('data.content', 'Check the rubric in module two.')
            ->assertJsonPath('data.author.name', 'Owner Instructor');

        $answerModel = CourseAnswer::query()->firstOrFail();
        $this->assertSame($ownerInstructor->id, (int) $answerModel->user_id);
        $this->assertSame($questionModel->id, (int) $answerModel->question_id);

        // The other course exists but its questions are isolated from this course.
        Enrollment::factory()->for($student, 'user')->for($otherCourse, 'course')->create();
        $this->ask($student, $otherCourse, ['content' => 'Question for the other course'])
            ->assertStatus(201);
        $this->getJson('/api/v1/courses/'.$otherCourse->public_id.'/questions')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.content', 'Question for the other course');
        $this->getJson('/api/v1/courses/'.$course->public_id.'/questions')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $question['id'])
            ->assertJsonPath('data.items.0.answers.0.id', $answer->json('data.id'));
    }

    public function test_instructor_can_only_edit_or_delete_their_own_answers_on_owned_courses(): void
    {
        $instructorA = User::factory()->instructor()->create(['name' => 'Instructor A']);
        $instructorB = User::factory()->instructor()->create(['name' => 'Instructor B']);
        $student = User::factory()->student()->create();
        $courseA = $this->course($instructorA, ['title' => 'Course A']);
        $courseB = $this->course($instructorB, ['title' => 'Course B']);
        $this->enroll($student, $courseA);
        $this->enroll($student, $courseB);

        $questionA = $this->ask($student, $courseA, ['content' => 'Question A'])
            ->assertStatus(201)->json('data');
        $questionB = $this->ask($student, $courseB, ['content' => 'Question B'])
            ->assertStatus(201)->json('data');

        $questionModelA = CourseQuestion::where('public_id', $questionA['id'])->firstOrFail();
        $questionModelB = CourseQuestion::where('public_id', $questionB['id'])->firstOrFail();

        $answerA = $this->answer($instructorA, $questionModelA, ['content' => 'Answer A'])
            ->assertStatus(201)->json('data');
        $answerB = $this->answer($instructorB, $questionModelB, ['content' => 'Answer B'])
            ->assertStatus(201)->json('data');

        // Instructor B cannot modify or delete Instructor A's answer.
        $this->withUser($instructorB)->putJson('/api/v1/instructor/answers/'.$answerA['id'], [
            'content' => 'Tampered',
        ])->assertStatus(403);
        $this->withUser($instructorB)->deleteJson('/api/v1/instructor/answers/'.$answerA['id'])
            ->assertStatus(403);

        // A student cannot call instructor answer management endpoints.
        $this->withUser($student)->putJson('/api/v1/instructor/answers/'.$answerA['id'], [
            'content' => 'Student change',
        ])->assertStatus(403);
        $this->withUser($student)->deleteJson('/api/v1/instructor/answers/'.$answerA['id'])
            ->assertStatus(403);

        // An answer created for a question on someone else's course is still protected.
        $foreignAnswer = CourseAnswer::factory()
            ->for($instructorB, 'user')
            ->for($questionModelA, 'question')
            ->create(['content' => 'Pre-existing inconsistent answer']);
        $this->withUser($instructorB)->putJson('/api/v1/instructor/answers/'.$foreignAnswer->public_id, [
            'content' => 'Still not allowed',
        ])->assertStatus(403);
        $this->withUser($instructorB)->deleteJson('/api/v1/instructor/answers/'.$foreignAnswer->public_id)
            ->assertStatus(403);
        $this->assertDatabaseHas('course_answers', ['id' => $foreignAnswer->id]);

        // Own answer validation preserves the existing content.
        $this->withUser($instructorA)->putJson('/api/v1/instructor/answers/'.$answerA['id'], [
            'content' => '   ',
        ])->assertStatus(422);
        $this->assertDatabaseHas('course_answers', [
            'id' => CourseAnswer::where('public_id', $answerA['id'])->value('id'),
            'content' => 'Answer A',
        ]);

        $updated = $this->withUser($instructorA)->putJson('/api/v1/instructor/answers/'.$answerA['id'], [
            'content' => '  Updated answer A  ',
            'user_id' => $instructorB->id,
        ]);
        $updated->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Answer updated successfully.')
            ->assertJsonPath('data.content', 'Updated answer A')
            ->assertJsonPath('data.author.name', 'Instructor A');

        // Unknown answer returns 404 envelope.
        $this->withUser($instructorA)->deleteJson('/api/v1/instructor/answers/01ARZ3NDEKTSV4RRFFQ69G5FAV')
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Resource not found.');

        // Owner deletes own answer.
        $this->withUser($instructorB)->deleteJson('/api/v1/instructor/answers/'.$answerB['id'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Answer deleted successfully.')
            ->assertJsonPath('data', null);
        $this->assertDatabaseMissing('course_answers', [
            'public_id' => $answerB['id'],
        ]);
        $this->assertDatabaseHas('course_answers', ['public_id' => $answerA['id']]);
    }

    public function test_instructor_question_inbox_is_scoped_to_owned_courses_and_filterable(): void
    {
        $instructorA = User::factory()->instructor()->create();
        $instructorB = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $courseA = $this->course($instructorA, ['title' => 'Course A']);
        $courseB = $this->course($instructorA, ['title' => 'Course B']);
        $foreignCourse = $this->course($instructorB, ['title' => 'Foreign Course']);
        foreach ([$courseA, $courseB, $foreignCourse] as $course) {
            $this->enroll($student, $course);
        }

        $questionA = $this->ask($student, $courseA, ['content' => 'Question for course A'])
            ->assertStatus(201)->json('data.id');
        $questionB = $this->ask($student, $courseB, ['content' => 'Question for course B'])
            ->assertStatus(201)->json('data.id');
        $foreign = $this->ask($student, $foreignCourse, ['content' => 'Question for foreign course'])
            ->assertStatus(201)->json('data.id');

        // Only instructors can access the inbox.
        $this->withGuest()->getJson('/api/v1/instructor/questions')->assertStatus(401);
        $this->withUser($student)->getJson('/api/v1/instructor/questions')->assertStatus(403);
        $admin = User::factory()->admin()->create();
        $this->withUser($admin)->getJson('/api/v1/instructor/questions')->assertStatus(403);

        $inbox = $this->withUser($instructorA)->getJson('/api/v1/instructor/questions');
        $inbox->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Questions retrieved successfully.')
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.pagination.total', 2);

        $ids = collect($inbox->json('data.items'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$questionA, $questionB], $ids);
        $this->assertNotContains($foreign, $ids);

        // Filtering by an owned course narrows the inbox; a foreign course yields none.
        $this->withUser($instructorA)->getJson('/api/v1/instructor/questions?course='.$courseB->public_id)
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $questionB);

        $this->withUser($instructorA)->getJson('/api/v1/instructor/questions?course='.$foreignCourse->public_id)
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        // Instructor B only sees their own course's question.
        $foreignInbox = $this->withUser($instructorB)->getJson('/api/v1/instructor/questions');
        $foreignInbox->assertOk()->assertJsonCount(1, 'data.items');
        $this->assertSame($foreign, $foreignInbox->json('data.items.0.id'));
    }
}
