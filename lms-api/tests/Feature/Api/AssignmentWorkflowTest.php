<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AssignmentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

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
            'title' => 'Distributed Systems',
            'course_code' => 'CS401',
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

    public function test_assignment_submission_resubmission_private_files_and_late_penalty_grading(): void
    {
        Carbon::setTestNow('2026-03-02 09:00:00');
        $instructor = User::factory()->instructor()->create();
        $otherInstructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $otherStudent = User::factory()->student()->create();
        $course = $this->courseFor($instructor);
        $this->enroll($student, $course);

        $created = $this->withUser($instructor)->post('/api/v1/instructor/courses/'.$course->public_id.'/assignments', [
            'title' => '  Consensus Essay  ',
            'instructions' => 'Compare Raft and Paxos.',
            'due_at' => '2026-03-05 23:59:00',
            'max_score' => 100,
            'allow_late' => true,
            'late_penalty_percent' => 20,
            'is_published' => true,
            'attachment' => UploadedFile::fake()->create('brief.pdf', 120, 'application/pdf'),
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.title', 'Consensus Essay')
            ->assertJsonPath('data.submissionsCount', 0)
            ->assertJsonPath('data.attachment.name', 'brief.pdf');

        $assignmentId = $created->json('data.id');
        $this->assertDatabaseHas('assignments', [
            'public_id' => $assignmentId,
            'course_id' => $course->id,
            'created_by' => $instructor->id,
            'late_penalty_percent' => 20,
        ]);

        // Unenrolled student cannot see the assignment or download its attachment.
        $this->withUser($otherStudent)->getJson('/api/v1/student/assignments')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
        $this->withUser($otherStudent)->get('/api/v1/student/assignments/'.$assignmentId.'/attachment')
            ->assertForbidden();

        $this->withUser($student)->get('/api/v1/student/assignments/'.$assignmentId.'/attachment')
            ->assertOk()
            ->assertDownload('brief.pdf');

        $first = $this->withUser($student)->post('/api/v1/student/assignments/'.$assignmentId.'/submit', [
            'content' => 'First draft',
            'file' => UploadedFile::fake()->create('draft.txt', 20, 'text/plain'),
        ]);

        $first->assertCreated()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.isLate', false)
            ->assertJsonPath('data.file.name', 'draft.txt')
            ->assertJsonPath('data.score', null);

        $submissionId = $first->json('data.id');
        $oldPath = \App\Models\AssignmentSubmission::query()->where('public_id', $submissionId)->value('file_path');
        $this->assertNotNull($oldPath);
        Storage::disk('local')->assertExists($oldPath);

        // Owner can download, another student cannot.
        $this->withUser($student)->get('/api/v1/student/submissions/'.$submissionId.'/file')
            ->assertOk()
            ->assertDownload('draft.txt');
        $this->withUser($otherStudent)->getJson('/api/v1/student/submissions/'.$submissionId.'/file')
            ->assertForbidden();

        // Resubmission before grading updates the single record and replaces the file.
        $second = $this->withUser($student)->post('/api/v1/student/assignments/'.$assignmentId.'/submit', [
            'content' => 'Improved final draft',
            'file' => UploadedFile::fake()->create('final.pdf', 30, 'application/pdf'),
        ]);

        $second->assertCreated()
            ->assertJsonPath('data.id', $submissionId)
            ->assertJsonPath('data.content', 'Improved final draft')
            ->assertJsonPath('data.file.name', 'final.pdf');
        $this->assertDatabaseCount('assignment_submissions', 1);
        $newPath = \App\Models\AssignmentSubmission::query()->where('public_id', $submissionId)->value('file_path');
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($newPath);

        // Grading computes percentage, rejects over-max scores and is ownership protected.
        $this->withUser($otherInstructor)->postJson('/api/v1/instructor/submissions/'.$submissionId.'/grade', [
            'score' => 85,
        ])->assertForbidden();

        $this->withUser($instructor)->postJson('/api/v1/instructor/submissions/'.$submissionId.'/grade', [
            'score' => 120,
        ])->assertUnprocessable()->assertJsonPath('message', 'The score must be between 0 and 100.');

        $graded = $this->withUser($instructor)->postJson('/api/v1/instructor/submissions/'.$submissionId.'/grade', [
            'score' => 85,
            'feedback' => 'Solid comparison.',
        ]);
        $graded->assertOk()
            ->assertJsonPath('data.status', 'graded')
            ->assertJsonPath('data.score', 85)
            ->assertJsonPath('data.maxScore', 100)
            ->assertJsonPath('data.percentage', 85)
            ->assertJsonPath('data.feedback', 'Solid comparison.');

        // Graded submissions are locked against further student edits and listing filters work.
        $this->withUser($student)->postJson('/api/v1/student/assignments/'.$assignmentId.'/submit', [
            'content' => 'Too late to edit',
        ])->assertUnprocessable();
        $this->withUser($student)->getJson('/api/v1/student/assignments?status=graded')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $assignmentId)
            ->assertJsonPath('data.items.0.submission.status', 'graded');
        $this->withUser($student)->getJson('/api/v1/student/assignments?status=pending')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        $this->withUser($instructor)->getJson('/api/v1/instructor/assignments/'.$assignmentId.'/submissions')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.student.id', $student->public_id);

        // Late submission is accepted, flagged and penalized when grading.
        Carbon::setTestNow('2026-03-06 10:00:00');
        $lateAssignment = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/assignments', [
            'title' => 'Late Lab',
            'due_at' => '2026-03-05 23:59:00',
            'max_score' => 50,
            'allow_late' => true,
            'late_penalty_percent' => 25,
            'is_published' => true,
        ])->assertCreated();
        $lateId = $lateAssignment->json('data.id');
        $lateSubmission = $this->withUser($student)->postJson('/api/v1/student/assignments/'.$lateId.'/submit', [
            'content' => 'Late work',
        ]);
        $lateSubmission->assertCreated()->assertJsonPath('data.isLate', true);
        $lateSubmissionId = $lateSubmission->json('data.id');

        $lateGraded = $this->withUser($instructor)->postJson('/api/v1/instructor/submissions/'.$lateSubmissionId.'/grade', [
            'score' => 40,
        ]);
        $lateGraded->assertOk()
            ->assertJsonPath('data.isLate', true)
            ->assertJsonPath('data.score', 30)
            ->assertJsonPath('data.percentage', 60);
        $this->assertDatabaseHas('assignment_submissions', [
            'public_id' => $lateSubmissionId,
            'score' => 30,
            'status' => 'graded',
        ]);

        // Assignment update can remove attachment and delete removes stored files.
        $updated = $this->withUser($instructor)->patchJson('/api/v1/instructor/assignments/'.$assignmentId, [
            'title' => 'Renamed Assignment',
            'remove_attachment' => true,
        ]);
        $updated->assertOk()
            ->assertJsonPath('data.title', 'Renamed Assignment')
            ->assertJsonPath('data.attachment', null);

        $this->withUser($instructor)->deleteJson('/api/v1/instructor/assignments/'.$assignmentId)
            ->assertOk();
        $this->assertDatabaseMissing('assignments', ['public_id' => $assignmentId]);
        $this->assertDatabaseMissing('assignment_submissions', ['public_id' => $submissionId]);
        Storage::disk('local')->assertMissing($newPath);
    }

    public function test_late_submission_is_rejected_when_late_work_is_not_allowed(): void
    {
        Carbon::setTestNow('2026-03-10 09:00:00');
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = $this->courseFor($instructor);
        $this->enroll($student, $course);

        $assignment = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/assignments', [
            'title' => 'Strict Deadline',
            'due_at' => '2026-03-10 08:00:00',
            'max_score' => 20,
            'allow_late' => false,
            'is_published' => true,
        ])->assertCreated();

        $this->withUser($student)->postJson('/api/v1/student/assignments/'.$assignment->json('data.id').'/submit', [
            'content' => 'Too late',
        ])->assertUnprocessable()->assertJsonPath('message', 'The assignment deadline has passed and late submissions are not accepted.');

        $this->assertDatabaseCount('assignment_submissions', 0);
    }

    public function test_unpublished_assignments_and_unapproved_enrollments_do_not_grant_access(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = $this->courseFor($instructor);

        $draft = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/assignments', [
            'title' => 'Hidden Draft',
            'due_at' => '2026-04-01 12:00:00',
            'is_published' => false,
        ])->assertCreated();
        $published = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/assignments', [
            'title' => 'Visible Task',
            'due_at' => '2026-04-01 12:00:00',
            'is_published' => true,
        ])->assertCreated();

        $this->withUser($student)->getJson('/api/v1/student/assignments')->assertOk()->assertJsonCount(0, 'data.items');
        $this->withUser($student)->getJson('/api/v1/student/assignments/'.$draft->json('data.id'))->assertForbidden();
        $this->withUser($student)->getJson('/api/v1/student/assignments/'.$published->json('data.id'))->assertForbidden();
        $this->withUser($student)->postJson('/api/v1/student/assignments/'.$published->json('data.id').'/submit', [
            'content' => 'Should fail',
        ])->assertForbidden();

        $this->enroll($student, $course, 'pending');
        $this->withUser($student)->getJson('/api/v1/student/assignments')->assertOk()->assertJsonCount(0, 'data.items');
        $this->withUser($student)->postJson('/api/v1/student/assignments/'.$published->json('data.id').'/submit', [
            'content' => 'Still blocked',
        ])->assertForbidden();

        $this->withUser($student)->postJson('/api/v1/student/assignments/'.$published->json('data.id').'/submit', [])
            ->assertForbidden();
    }
}
