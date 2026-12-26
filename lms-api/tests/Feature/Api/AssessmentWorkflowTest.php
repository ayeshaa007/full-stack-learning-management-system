<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssessmentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function withUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test-token')->plainTextToken)
            ->withHeader('Accept', 'application/json');
    }

    private function courseFor(User $instructor, array $overrides = []): Course
    {
        return Course::factory()->published()->free()->for($instructor, 'instructor')->for(Category::factory())->create(array_merge([
            'title' => 'Algorithms',
            'course_code' => 'CS301',
            'credit_units' => 3,
        ], $overrides));
    }

    private function enroll(User $student, Course $course, string $approval = 'approved'): Enrollment
    {
        return Enrollment::factory()->create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'approval_status' => $approval,
        ]);
    }

    /**
     * @return array{bankId: string, ids: array<string, string>, responses: array<string, mixed>}
     */
    private function seedQuestionBank(User $instructor, Course $course): array
    {
        $bank = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/question-banks', [
            'title' => 'Midterm Bank',
            'description' => 'Core algorithm questions',
        ])->assertCreated();
        $bankId = $bank->json('data.id');

        $single = $this->withUser($instructor)->postJson('/api/v1/instructor/question-banks/'.$bankId.'/questions', [
            'type' => 'single_choice',
            'prompt' => 'What is array access complexity?',
            'points' => 5,
            'explanation' => 'Indexed access is constant time.',
            'options' => [
                ['label' => 'O(1)', 'is_correct' => true],
                ['label' => 'O(n)', 'is_correct' => false],
            ],
        ])->assertCreated();
        $multiple = $this->withUser($instructor)->postJson('/api/v1/instructor/question-banks/'.$bankId.'/questions', [
            'type' => 'multiple_choice',
            'prompt' => 'Which are stable sorts?',
            'points' => 5,
            'options' => [
                ['label' => 'Merge sort', 'is_correct' => true],
                ['label' => 'Heap sort', 'is_correct' => false],
                ['label' => 'Insertion sort', 'is_correct' => true],
            ],
        ])->assertCreated();
        $trueFalse = $this->withUser($instructor)->postJson('/api/v1/instructor/question-banks/'.$bankId.'/questions', [
            'type' => 'true_false',
            'prompt' => 'Binary search requires sorted input.',
            'points' => 4,
            'correct_answer' => 'true',
        ])->assertCreated();
        $short = $this->withUser($instructor)->postJson('/api/v1/instructor/question-banks/'.$bankId.'/questions', [
            'type' => 'short_answer',
            'prompt' => 'Give the best-case hash lookup complexity.',
            'points' => 3,
            'correct_answer' => 'O(1)|constant',
        ])->assertCreated();
        $essay = $this->withUser($instructor)->postJson('/api/v1/instructor/question-banks/'.$bankId.'/questions', [
            'type' => 'essay',
            'prompt' => 'Explain dynamic programming.',
            'points' => 8,
        ])->assertCreated();

        return [
            'bankId' => $bankId,
            'ids' => [
                'single' => $single->json('data.id'),
                'multiple' => $multiple->json('data.id'),
                'true_false' => $trueFalse->json('data.id'),
                'short' => $short->json('data.id'),
                'essay' => $essay->json('data.id'),
            ],
            'responses' => [
                'single' => $single->json('data'),
                'multiple' => $multiple->json('data'),
                'true_false' => $trueFalse->json('data'),
                'short' => $short->json('data'),
                'essay' => $essay->json('data'),
            ],
        ];
    }

    public function test_full_assessment_attempt_flow_from_question_bank_to_manual_grading_and_result_visibility(): void
    {
        Carbon::setTestNow('2026-04-01 10:00:00');
        $instructor = User::factory()->instructor()->create();
        $otherInstructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $otherStudent = User::factory()->student()->create();
        $course = $this->courseFor($instructor);
        $this->enroll($student, $course);

        $bank = $this->seedQuestionBank($instructor, $course);
        $ids = $bank['ids'];

        $assessmentResponse = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/assessments', [
            'title' => 'Algorithms Midterm',
            'instructions' => 'Answer all questions.',
            'type' => 'exam',
            'duration_minutes' => 30,
            'max_attempts' => 1,
            'passing_percent' => 60,
            'show_results' => false,
            'status' => 'published',
            'questions' => [
                ['question_id' => $ids['single']],
                ['question_id' => $ids['multiple']],
                ['question_id' => $ids['true_false']],
                ['question_id' => $ids['short']],
                ['question_id' => $ids['essay']],
            ],
        ]);

        $assessmentResponse->assertCreated()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.questionsCount', 5)
            ->assertJsonPath('data.totalPoints', 25);
        $assessmentId = $assessmentResponse->json('data.id');

        // Unenrolled student cannot see or start the assessment.
        $this->withUser($otherStudent)->getJson('/api/v1/student/assessments')
            ->assertOk()->assertJsonCount(0, 'data.items');
        $this->withUser($otherStudent)->postJson('/api/v1/student/assessments/'.$assessmentId.'/attempts')
            ->assertForbidden();

        $this->withUser($student)->getJson('/api/v1/student/assessments')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $assessmentId)
            ->assertJsonPath('data.items.0.userState.canAttempt', true)
            ->assertJsonPath('data.items.0.userState.remainingAttempts', 1);

        $started = $this->withUser($student)->postJson('/api/v1/student/assessments/'.$assessmentId.'/attempts');
        $started->assertCreated()
            ->assertJsonPath('data.resumed', false)
            ->assertJsonPath('data.attempt.status', 'in_progress')
            ->assertJsonPath('data.attempt.attemptNumber', 1)
            ->assertJsonCount(5, 'data.questions');
        $attemptId = $started->json('data.attempt.id');
        $this->assertNotNull($started->json('data.attempt.expiresAt'));
        foreach ($started->json('data.questions') as $question) {
            $this->assertArrayNotHasKey('isCorrect', $question['options'][0] ?? []);
            $this->assertArrayNotHasKey('correctAnswer', $question);
        }

        // Starting again resumes the active attempt instead of creating another.
        $resumed = $this->withUser($student)->postJson('/api/v1/student/assessments/'.$assessmentId.'/attempts');
        $resumed->assertOk()
            ->assertJsonPath('data.resumed', true)
            ->assertJsonPath('data.attempt.id', $attemptId);
        $this->assertDatabaseCount('assessment_attempts', 1);

        $singleOptions = collect($bank['responses']['single']['options']);
        $singleCorrect = $singleOptions->firstWhere('isCorrect', true)['id'];
        $singleWrong = $singleOptions->firstWhere('isCorrect', false)['id'];
        $multipleCorrect = collect($bank['responses']['multiple']['options'])
            ->where('isCorrect', true)->pluck('id')->values()->all();
        $trueCorrect = collect($bank['responses']['true_false']['options'])
            ->firstWhere('isCorrect', true)['id'];

        // Invalid option and foreign attempt are rejected.
        $this->withUser($student)->putJson('/api/v1/student/attempts/'.$attemptId.'/answers', [
            'question_id' => $ids['single'],
            'selected_option_ids' => [999999],
        ])->assertUnprocessable()->assertJsonPath('message', 'An answer option does not belong to this question.');

        $this->withUser($otherStudent)->putJson('/api/v1/student/attempts/'.$attemptId.'/answers', [
            'question_id' => $ids['single'],
            'selected_option_ids' => [$singleCorrect],
        ])->assertForbidden();
        $this->withUser($otherStudent)->getJson('/api/v1/student/attempts/'.$attemptId)->assertForbidden();

        // Save all answers while the attempt is active.
        foreach ([
            ['question_id' => $ids['single'], 'selected_option_ids' => [$singleCorrect]],
            ['question_id' => $ids['multiple'], 'selected_option_ids' => $multipleCorrect],
            ['question_id' => $ids['true_false'], 'selected_option_ids' => [$trueCorrect]],
            ['question_id' => $ids['short'], 'answer_text' => 'o(1)'],
            ['question_id' => $ids['essay'], 'answer_text' => 'DP stores overlapping subproblem results.'],
        ] as $answer) {
            $this->withUser($student)->putJson('/api/v1/student/attempts/'.$attemptId.'/answers', $answer)
                ->assertOk()
                ->assertJsonPath('data.questionId', $answer['question_id']);
        }

        // Answers persist as the student saved them before submission.
        $this->assertDatabaseCount('attempt_answers', 5);

        $submitted = $this->withUser($student)->postJson('/api/v1/student/attempts/'.$attemptId.'/submit');
        $submitted->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.score', null)
            ->assertJsonPath('data.percentage', null)
            ->assertJsonPath('data.passed', null);

        $attemptRow = \App\Models\AssessmentAttempt::query()->where('public_id', $attemptId)->firstOrFail();
        $this->assertEquals('submitted', $attemptRow->status);
        $this->assertEquals(17.0, (float) $attemptRow->score);
        $this->assertEquals(25.0, (float) $attemptRow->max_score);
        $this->assertEquals(68.0, (float) $attemptRow->percentage);
        $this->assertNull($attemptRow->passed);
        $this->assertDatabaseHas('attempt_answers', [
            'question_id' => \App\Models\Question::query()->where('public_id', $ids['essay'])->value('id'),
            'awarded_points' => null,
        ]);

        // Saving answers after submission is rejected.
        $this->withUser($student)->putJson('/api/v1/student/attempts/'.$attemptId.'/answers', [
            'question_id' => $ids['single'],
            'selected_option_ids' => [$singleWrong],
        ])->assertUnprocessable();

        // Students cannot see scores when show_results is disabled.
        $this->withUser($student)->getJson('/api/v1/student/attempts/'.$attemptId)
            ->assertOk()
            ->assertJsonPath('data.attempt.score', null)
            ->assertJsonPath('data.attempt.percentage', null);

        // Instructor can see attempts and detailed answers, grade the essay and override objective answers.
        $this->withUser($otherInstructor)->getJson('/api/v1/instructor/assessments/'.$assessmentId.'/attempts')
            ->assertForbidden();

        $attempts = $this->withUser($instructor)->getJson('/api/v1/instructor/assessments/'.$assessmentId.'/attempts');
        $attempts->assertOk()
            ->assertJsonPath('data.items.0.score', 17)
            ->assertJsonPath('data.items.0.student.id', $student->public_id);
        $essayAnswer = collect($attempts->json('data.items.0.answers'))->firstWhere('questionType', 'essay');
        $this->assertNotNull($essayAnswer);
        $this->assertEquals(8.0, (float) $essayAnswer['maxPoints']);
        $this->assertNull($essayAnswer['awardedPoints']);
        $essayAnswerId = $essayAnswer['id'];
        $shortAnswer = collect($attempts->json('data.items.0.answers'))->firstWhere('questionType', 'short_answer');
        $this->assertTrue($shortAnswer['isCorrect']);
        $this->assertEquals(3.0, (float) $shortAnswer['awardedPoints']);

        $this->withUser($otherInstructor)->postJson('/api/v1/instructor/attempts/'.$attemptId.'/answers/'.$essayAnswerId.'/grade', [
            'awarded_points' => 7,
        ])->assertForbidden();

        $this->withUser($instructor)->postJson('/api/v1/instructor/attempts/'.$attemptId.'/answers/'.$essayAnswerId.'/grade', [
            'awarded_points' => 9,
        ])->assertUnprocessable()->assertJsonPath('message', 'Awarded points must be between 0 and 8.');

        $graded = $this->withUser($instructor)->postJson('/api/v1/instructor/attempts/'.$attemptId.'/answers/'.$essayAnswerId.'/grade', [
            'awarded_points' => 7,
            'feedback' => 'Clear explanation.',
        ]);
        $graded->assertOk()
            ->assertJsonPath('data.status', 'graded')
            ->assertJsonPath('data.score', 24)
            ->assertJsonPath('data.maxScore', 25)
            ->assertJsonPath('data.percentage', 96)
            ->assertJsonPath('data.passed', true);

        $this->withUser($student)->getJson('/api/v1/student/attempts/'.$attemptId)
            ->assertOk()
            ->assertJsonPath('data.attempt.score', null);

        // Re-enabling result visibility reveals finalized results to the student.
        $this->withUser($instructor)->patchJson('/api/v1/instructor/assessments/'.$assessmentId, [
            'show_results' => true,
        ])->assertOk()->assertJsonPath('data.showResults', true);

        $this->withUser($student)->getJson('/api/v1/student/attempts/'.$attemptId)
            ->assertOk()
            ->assertJsonPath('data.attempt.score', 24)
            ->assertJsonPath('data.attempt.percentage', 96)
            ->assertJsonPath('data.attempt.passed', true);

        $show = $this->withUser($student)->getJson('/api/v1/student/assessments/'.$assessmentId);
        $show->assertOk()
            ->assertJsonPath('data.attempts.0.percentage', 96)
            ->assertJsonPath('data.userState.remainingAttempts', 0);

        // Attempt limit is enforced once all attempts are used.
        $this->withUser($student)->postJson('/api/v1/student/assessments/'.$assessmentId.'/attempts')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'You have reached the maximum number of attempts for this assessment.');

        // Questions and assessment cannot be mutated once attempts exist.
        $this->withUser($instructor)->patchJson('/api/v1/instructor/assessments/'.$assessmentId, [
            'questions' => [['question_id' => $ids['single']]],
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Questions cannot be changed after students have started attempts.');
        $this->withUser($instructor)->deleteJson('/api/v1/instructor/assessments/'.$assessmentId)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Assessments with recorded attempts cannot be deleted. Unpublish instead.');
    }

    public function test_attempt_expiry_auto_submits_and_assessment_window_is_enforced(): void
    {
        Carbon::setTestNow('2026-04-02 09:00:00');
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = $this->courseFor($instructor);
        $this->enroll($student, $course);
        $bank = $this->seedQuestionBank($instructor, $course);

        $timed = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/assessments', [
            'title' => 'Timed Quiz',
            'duration_minutes' => 10,
            'max_attempts' => 1,
            'status' => 'published',
            'show_results' => true,
            'questions' => [['question_id' => $bank['ids']['single']]],
        ])->assertCreated();
        $timedId = $timed->json('data.id');

        $started = $this->withUser($student)->postJson('/api/v1/student/assessments/'.$timedId.'/attempts')->assertCreated();
        $attemptId = $started->json('data.attempt.id');

        Carbon::setTestNow('2026-04-02 09:11:00');
        $this->withUser($student)->putJson('/api/v1/student/attempts/'.$attemptId.'/answers', [
            'question_id' => $bank['ids']['single'],
            'selected_option_ids' => [1],
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'The time limit for this attempt has expired. Submit your attempt to finalize saved answers.');

        $autoSubmitted = $this->withUser($student)->getJson('/api/v1/student/attempts/'.$attemptId);
        $autoSubmitted->assertOk()
            ->assertJsonPath('data.autoSubmitted', true)
            ->assertJsonPath('data.attempt.status', 'graded');
        $this->assertDatabaseHas('assessment_attempts', [
            'public_id' => $attemptId,
            'status' => 'graded',
        ]);

        // Future and closed assessment windows reject attempts.
        $upcoming = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/assessments', [
            'title' => 'Upcoming Quiz',
            'starts_at' => '2026-04-05 09:00:00',
            'status' => 'published',
            'questions' => [['question_id' => $bank['ids']['single']]],
        ])->assertCreated();
        $this->withUser($student)->postJson('/api/v1/student/assessments/'.$upcoming->json('data.id').'/attempts')
            ->assertUnprocessable()->assertJsonPath('message', 'This assessment has not opened yet.');

        $closed = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/assessments', [
            'title' => 'Closed Quiz',
            'ends_at' => '2026-04-01 09:00:00',
            'status' => 'published',
            'questions' => [['question_id' => $bank['ids']['single']]],
        ])->assertCreated();
        $this->withUser($student)->postJson('/api/v1/student/assessments/'.$closed->json('data.id').'/attempts')
            ->assertUnprocessable()->assertJsonPath('message', 'This assessment is closed.');

        // Invalid window ordering is rejected by validation.
        $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/assessments', [
            'title' => 'Bad Window',
            'starts_at' => '2026-04-05 10:00:00',
            'ends_at' => '2026-04-05 09:00:00',
            'status' => 'draft',
        ])->assertUnprocessable()->assertJsonPath('message', 'The ends at field must be a date after starts at.');
    }

    public function test_question_bank_validation_ownership_update_and_delete_constraints(): void
    {
        $instructor = User::factory()->instructor()->create();
        $otherInstructor = User::factory()->instructor()->create();
        $course = $this->courseFor($instructor);

        $bank = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/question-banks', [
            'title' => 'Validation Bank',
        ])->assertCreated();
        $bankId = $bank->json('data.id');

        $this->withUser($otherInstructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/question-banks', [
            'title' => 'Hijack',
        ])->assertForbidden();
        $this->withUser($otherInstructor)->patchJson('/api/v1/instructor/question-banks/'.$bankId, [
            'title' => 'Hijack',
        ])->assertForbidden();
        $this->withUser($otherInstructor)->postJson('/api/v1/instructor/question-banks/'.$bankId.'/questions', [
            'type' => 'essay',
            'prompt' => 'Nope',
        ])->assertForbidden();

        // Choice question validation.
        $this->withUser($instructor)->postJson('/api/v1/instructor/question-banks/'.$bankId.'/questions', [
            'type' => 'single_choice',
            'prompt' => 'Missing options',
        ])->assertUnprocessable()->assertJsonPath('message', 'Choice questions need at least two options.');

        $this->withUser($instructor)->postJson('/api/v1/instructor/question-banks/'.$bankId.'/questions', [
            'type' => 'single_choice',
            'prompt' => 'Two correct answers',
            'options' => [
                ['label' => 'One', 'is_correct' => true],
                ['label' => 'Two', 'is_correct' => true],
            ],
        ])->assertUnprocessable()->assertJsonPath('message', 'This question type requires exactly one correct option.');

        $this->withUser($instructor)->postJson('/api/v1/instructor/question-banks/'.$bankId.'/questions', [
            'type' => 'short_answer',
            'prompt' => 'No accepted answer',
        ])->assertUnprocessable()->assertJsonPath('message', 'Short answer questions require an accepted correct answer.');

        // Valid question update and deletion constraints.
        $question = $this->withUser($instructor)->postJson('/api/v1/instructor/question-banks/'.$bankId.'/questions', [
            'type' => 'single_choice',
            'prompt' => 'Pick one',
            'options' => [
                ['label' => 'A', 'is_correct' => true],
                ['label' => 'B', 'is_correct' => false],
            ],
        ])->assertCreated();
        $questionId = $question->json('data.id');
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $questionId);

        $this->withUser($otherInstructor)->patchJson('/api/v1/instructor/questions/'.$questionId, [
            'prompt' => 'Hijacked',
        ])->assertForbidden();
        $this->withUser($otherInstructor)->deleteJson('/api/v1/instructor/questions/'.$questionId)
            ->assertForbidden();

        $this->withUser($instructor)->patchJson('/api/v1/instructor/questions/'.$questionId, [
            'type' => 'short_answer',
            'prompt' => 'Now short answer',
        ])->assertUnprocessable()->assertJsonPath('message', 'Short answer questions require an accepted correct answer.');

        $updated = $this->withUser($instructor)->patchJson('/api/v1/instructor/questions/'.$questionId, [
            'type' => 'short_answer',
            'prompt' => 'Now short answer',
            'correct_answer' => '42',
        ]);
        $updated->assertOk()
            ->assertJsonPath('data.type', 'short_answer')
            ->assertJsonPath('data.correctAnswer', '42')
            ->assertJsonCount(0, 'data.options');

        // Draft assessments cannot be published without questions.
        $draft = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/assessments', [
            'title' => 'Empty Draft',
            'status' => 'draft',
        ])->assertCreated();
        $assessmentId = $draft->json('data.id');

        $this->withUser($instructor)->patchJson('/api/v1/instructor/assessments/'.$assessmentId, [
            'status' => 'published',
        ])->assertUnprocessable()->assertJsonPath('message', 'Add at least one question before publishing this assessment.');

        $published = $this->withUser($instructor)->patchJson('/api/v1/instructor/assessments/'.$assessmentId, [
            'question_ids' => [$questionId],
            'status' => 'published',
        ]);
        $published->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.questionsCount', 1);

        // Used questions and banks cannot be deleted while attached to an assessment.
        $this->withUser($instructor)->deleteJson('/api/v1/instructor/questions/'.$questionId)
            ->assertUnprocessable()->assertJsonPath('message', 'This question is attached to an assessment and cannot be deleted.');
        $this->withUser($instructor)->deleteJson('/api/v1/instructor/question-banks/'.$bankId)
            ->assertUnprocessable()->assertJsonPath('message', 'This question bank contains questions used by an assessment and cannot be deleted.');

        // Question can still be updated before attempts exist (validation protects required fields).
        $this->withUser($instructor)->patchJson('/api/v1/instructor/assessments/'.$assessmentId, [
            'title' => 'Updated Empty Draft',
        ])->assertOk()->assertJsonPath('data.title', 'Updated Empty Draft');

        // Removing the assessment frees the question and bank for deletion.
        $this->withUser($instructor)->deleteJson('/api/v1/instructor/assessments/'.$assessmentId)
            ->assertOk();
        $this->withUser($instructor)->deleteJson('/api/v1/instructor/questions/'.$questionId)
            ->assertOk();
        $this->withUser($instructor)->deleteJson('/api/v1/instructor/question-banks/'.$bankId)
            ->assertOk();
        $this->assertDatabaseMissing('question_banks', ['public_id' => $bankId]);
    }
}
