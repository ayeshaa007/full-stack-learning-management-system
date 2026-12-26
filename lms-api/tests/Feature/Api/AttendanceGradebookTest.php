<?php

namespace Tests\Feature\Api;

use App\Models\AcademicSession;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseGrade;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Faculty;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceGradebookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-10 09:00:00');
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
            'title' => 'Data Structures',
            'course_code' => 'CS201',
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
     * @return array{institution: Institution, faculty: Faculty, department: Department, program: Program, session: AcademicSession, semester1: Semester, semester2: Semester}
     */
    private function seedHierarchy(): array
    {
        $institution = Institution::query()->create([
            'name' => 'Eduvia University',
            'short_name' => 'Eduvia',
            'slug' => 'eduvia-university',
            'email' => 'registry@eduvia.test',
            'timezone' => 'UTC',
        ]);
        $faculty = Faculty::query()->create([
            'institution_id' => $institution->id,
            'name' => 'Faculty of Computing',
            'code' => 'FC',
            'slug' => 'computing',
        ]);
        $department = Department::query()->create([
            'faculty_id' => $faculty->id,
            'name' => 'Department of Computer Science',
            'code' => 'CS',
            'slug' => 'computer-science',
        ]);
        $program = Program::query()->create([
            'department_id' => $department->id,
            'name' => 'BSc Computer Science',
            'code' => 'BSC-CS',
            'slug' => 'bsc-cs',
            'degree_type' => 'Bachelor',
            'duration_years' => 4,
        ]);
        $session = AcademicSession::query()->create([
            'institution_id' => $institution->id,
            'name' => '2026/2027',
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-06-30',
            'status' => 'active',
            'is_current' => true,
        ]);
        $semester1 = Semester::query()->create([
            'academic_session_id' => $session->id,
            'name' => 'First Semester',
            'sequence' => 1,
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-01-22',
            'is_current' => true,
        ]);
        $semester2 = Semester::query()->create([
            'academic_session_id' => $session->id,
            'name' => 'Second Semester',
            'sequence' => 2,
            'starts_on' => '2027-02-01',
            'ends_on' => '2027-06-30',
            'is_current' => false,
        ]);

        return compact('institution', 'faculty', 'department', 'program', 'session', 'semester1', 'semester2');
    }

    public function test_attendance_sessions_marking_weighted_calculation_and_student_warnings(): void
    {
        $instructor = User::factory()->instructor()->create();
        $otherInstructor = User::factory()->instructor()->create();
        $studentA = User::factory()->student()->create();
        $studentB = User::factory()->student()->create();
        $studentC = User::factory()->student()->create();
        $pendingStudent = User::factory()->student()->create();
        $course = $this->courseFor($instructor);

        $enrollmentA = $this->enroll($studentA, $course);
        $enrollmentB = $this->enroll($studentB, $course);
        $enrollmentC = $this->enroll($studentC, $course);
        $pendingEnrollment = $this->enroll($pendingStudent, $course, 'pending');

        // Another instructor cannot create sessions or inspect the course attendance.
        $this->withUser($otherInstructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/attendance-sessions', [
            'session_date' => '2026-03-10',
        ])->assertForbidden();
        $this->withUser($otherInstructor)->getJson('/api/v1/instructor/courses/'.$course->public_id.'/attendance')
            ->assertForbidden();

        $created = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/attendance-sessions', [
            'topic' => '  Hash Tables  ',
            'session_date' => '2026-03-10',
            'starts_at' => '08:00',
            'ends_at' => '09:30',
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.topic', 'Hash Tables')
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.summary.percentage', null)
            ->assertJsonPath('data.summary.warning', false)
            ->assertJsonPath('data.summary.present', 0);

        $sessionId = $created->json('data.id');
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $sessionId);

        // Invalid window ordering is rejected.
        $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/attendance-sessions', [
            'session_date' => '2026-03-11',
            'starts_at' => '11:00',
            'ends_at' => '10:00',
        ])->assertUnprocessable();

        // Pending enrollments cannot be marked.
        $this->withUser($instructor)->postJson('/api/v1/instructor/attendance-sessions/'.$sessionId.'/mark', [
            'records' => [
                ['enrollmentId' => $pendingEnrollment->public_id, 'status' => 'present'],
            ],
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'The selected enrollment is not an approved enrollment in this course.');
        $this->assertDatabaseCount('attendance_records', 0);

        // Another instructor cannot mark or read the session.
        $this->withUser($otherInstructor)->postJson('/api/v1/instructor/attendance-sessions/'.$sessionId.'/mark', [
            'records' => [
                ['enrollmentId' => $enrollmentA->public_id, 'status' => 'present'],
            ],
        ])->assertForbidden();
        $this->withUser($otherInstructor)->getJson('/api/v1/instructor/attendance-sessions/'.$sessionId)
            ->assertForbidden();

        // Invalid status fails validation.
        $this->withUser($instructor)->postJson('/api/v1/instructor/attendance-sessions/'.$sessionId.'/mark', [
            'records' => [
                ['enrollmentId' => $enrollmentA->public_id, 'status' => 'sleeping'],
            ],
        ])->assertUnprocessable();
        $this->assertDatabaseCount('attendance_records', 0);

        // Session 1: present, late, absent => (1 + 0.5 + 0) / 3 = 50%.
        $marked = $this->withUser($instructor)->postJson('/api/v1/instructor/attendance-sessions/'.$sessionId.'/mark', [
            'records' => [
                ['enrollmentId' => $enrollmentA->public_id, 'status' => 'present', 'remarks' => 'On time'],
                ['enrollmentId' => $enrollmentB->public_id, 'status' => 'late', 'remarks' => 'Bus delay'],
                ['enrollmentId' => $enrollmentC->public_id, 'status' => 'absent'],
            ],
        ]);

        $marked->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.summary.present', 1)
            ->assertJsonPath('data.summary.late', 1)
            ->assertJsonPath('data.summary.absent', 1)
            ->assertJsonPath('data.summary.excused', 0)
            ->assertJsonPath('data.summary.totalSessions', 3)
            ->assertJsonPath('data.summary.percentage', 50)
            ->assertJsonPath('data.summary.warning', true)
            ->assertJsonPath('data.summary.warningThreshold', 75)
            ->assertJsonCount(3, 'data.records');
        $this->assertDatabaseCount('attendance_records', 3);
        $this->assertDatabaseHas('attendance_sessions', ['public_id' => $sessionId, 'status' => 'completed']);

        // Session 2: present, present, excused => excused excluded from denominator (100%).
        $second = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/attendance-sessions', [
            'topic' => 'Graphs',
            'session_date' => '2026-03-12',
            'starts_at' => '08:00',
            'ends_at' => '09:30',
        ])->assertCreated();
        $secondId = $second->json('data.id');

        $markedSecond = $this->withUser($instructor)->postJson('/api/v1/instructor/attendance-sessions/'.$secondId.'/mark', [
            'records' => [
                ['enrollmentId' => $enrollmentA->public_id, 'status' => 'present'],
                ['enrollmentId' => $enrollmentB->public_id, 'status' => 'present'],
                ['enrollmentId' => $enrollmentC->public_id, 'status' => 'excused'],
            ],
        ]);

        $markedSecond->assertOk()
            ->assertJsonPath('data.summary.present', 2)
            ->assertJsonPath('data.summary.excused', 1)
            ->assertJsonPath('data.summary.totalSessions', 3)
            ->assertJsonPath('data.summary.percentage', 100)
            ->assertJsonPath('data.summary.warning', false);

        // Re-marking the same session upserts records instead of duplicating them.
        $this->withUser($instructor)->postJson('/api/v1/instructor/attendance-sessions/'.$secondId.'/mark', [
            'records' => [
                ['enrollmentId' => $enrollmentA->public_id, 'status' => 'present'],
                ['enrollmentId' => $enrollmentB->public_id, 'status' => 'present'],
                ['enrollmentId' => $enrollmentC->public_id, 'status' => 'excused'],
            ],
        ])->assertOk();
        $this->assertDatabaseCount('attendance_records', 6);

        // Course summary aggregates sessions and students keyed by enrollment.
        $courseSummary = $this->withUser($instructor)->getJson('/api/v1/instructor/courses/'.$course->public_id.'/attendance');
        $courseSummary->assertOk()
            ->assertJsonPath('data.sessionsCount', 2)
            ->assertJsonPath('data.summary.present', 3)
            ->assertJsonPath('data.summary.late', 1)
            ->assertJsonPath('data.summary.absent', 1)
            ->assertJsonPath('data.summary.excused', 1)
            ->assertJsonPath('data.summary.percentage', 70)
            ->assertJsonPath('data.summary.warning', true)
            ->assertJsonCount(3, 'data.students');

        $students = collect($courseSummary->json('data.students'))->keyBy('enrollmentId');
        $this->assertEquals(100.0, (float) $students[$enrollmentA->public_id]['stats']['percentage']);
        $this->assertEquals(75.0, (float) $students[$enrollmentB->public_id]['stats']['percentage']);
        $this->assertFalse($students[$enrollmentB->public_id]['stats']['warning']);
        $this->assertEquals(0.0, (float) $students[$enrollmentC->public_id]['stats']['percentage']);
        $this->assertTrue($students[$enrollmentC->public_id]['stats']['warning']);

        // Session listing includes real summaries and filters by course.
        $list = $this->withUser($instructor)->getJson('/api/v1/instructor/attendance-sessions?course='.$course->public_id);
        $list->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $secondId)
            ->assertJsonPath('data.items.0.recordsCount', 3);

        // Student summaries expose weighted stats, history and warnings.
        $this->withUser($studentA)->getJson('/api/v1/student/academics/attendance')
            ->assertOk()
            ->assertJsonPath('data.overall.present', 2)
            ->assertJsonPath('data.overall.percentage', 100)
            ->assertJsonCount(0, 'data.warnings')
            ->assertJsonPath('data.courses.0.enrollmentId', $enrollmentA->public_id)
            ->assertJsonPath('data.courses.0.course.id', $course->public_id)
            ->assertJsonPath('data.courses.0.stats.percentage', 100)
            ->assertJsonCount(2, 'data.courses.0.history');

        $this->withUser($studentB)->getJson('/api/v1/student/academics/attendance')
            ->assertOk()
            ->assertJsonPath('data.overall.late', 1)
            ->assertJsonPath('data.overall.percentage', 75)
            ->assertJsonCount(0, 'data.warnings');

        $this->withUser($studentC)->getJson('/api/v1/student/academics/attendance')
            ->assertOk()
            ->assertJsonPath('data.overall.absent', 1)
            ->assertJsonPath('data.overall.excused', 1)
            ->assertJsonPath('data.overall.totalSessions', 2)
            ->assertJsonPath('data.overall.percentage', 0)
            ->assertJsonPath('data.overall.warning', true)
            ->assertJsonCount(1, 'data.warnings')
            ->assertJsonPath('data.warnings.0.courseId', $course->public_id)
            ->assertJsonPath('data.warnings.0.percentage', 0);

        // Pending students have no attendance summary for the course.
        $this->withUser($pendingStudent)->getJson('/api/v1/student/academics/attendance')
            ->assertOk()
            ->assertJsonCount(0, 'data.courses')
            ->assertJsonPath('data.overall.percentage', null);

        // Session update recalculates topic/date and delete removes it.
        $updated = $this->withUser($instructor)->patchJson('/api/v1/instructor/attendance-sessions/'.$secondId, [
            'topic' => 'Graph Traversal',
            'status' => 'open',
        ]);
        $updated->assertOk()
            ->assertJsonPath('data.topic', 'Graph Traversal')
            ->assertJsonPath('data.status', 'open');

        $this->withUser($otherInstructor)->deleteJson('/api/v1/instructor/attendance-sessions/'.$secondId)
            ->assertForbidden();
        $this->withUser($instructor)->deleteJson('/api/v1/instructor/attendance-sessions/'.$secondId)
            ->assertOk();
        $this->assertDatabaseMissing('attendance_sessions', ['public_id' => $secondId]);
    }

    public function test_gradebook_components_suggested_score_draft_finalization_gpa_and_transcript(): void
    {
        $hierarchy = $this->seedHierarchy();
        $instructor = User::factory()->instructor()->create();
        $otherInstructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();

        $placement = [
            'program_id' => $hierarchy['program']->id,
            'department_id' => $hierarchy['department']->id,
            'faculty_id' => $hierarchy['faculty']->id,
        ];

        $algorithms = $this->courseFor($instructor, array_merge($placement, [
            'title' => 'Algorithms',
            'course_code' => 'CS301',
            'credit_units' => 4,
            'semester_id' => $hierarchy['semester1']->id,
        ]));
        $databases = $this->courseFor($instructor, array_merge($placement, [
            'title' => 'Databases',
            'course_code' => 'CS302',
            'credit_units' => 3,
            'semester_id' => $hierarchy['semester1']->id,
        ]));
        $networks = $this->courseFor($instructor, array_merge($placement, [
            'title' => 'Networks',
            'course_code' => 'CS303',
            'credit_units' => 2,
            'semester_id' => $hierarchy['semester2']->id,
        ]));

        $enrollmentAlgorithms = $this->enroll($student, $algorithms);
        $enrollmentDatabases = $this->enroll($student, $databases);
        $enrollmentNetworks = $this->enroll($student, $networks);
        $pendingStudent = User::factory()->student()->create();
        $pendingEnrollment = $this->enroll($pendingStudent, $algorithms, 'pending');

        // Gradebook starts empty for the approved student only.
        $gradebook = $this->withUser($instructor)->getJson('/api/v1/instructor/courses/'.$algorithms->public_id.'/gradebook');
        $gradebook->assertOk()
            ->assertJsonPath('data.course.id', $algorithms->public_id)
            ->assertJsonPath('data.weights.assignments', 40)
            ->assertJsonPath('data.weights.assessments', 40)
            ->assertJsonPath('data.weights.attendance', 20)
            ->assertJsonPath('data.summary.students', 1)
            ->assertJsonPath('data.summary.finalized', 0)
            ->assertJsonPath('data.summary.pending', 1)
            ->assertJsonPath('data.summary.averageFinalizedScore', null)
            ->assertJsonPath('data.students.0.enrollmentId', $enrollmentAlgorithms->public_id)
            ->assertJsonPath('data.students.0.grade', null)
            ->assertJsonPath('data.students.0.components.assignmentsAverage', null)
            ->assertJsonPath('data.students.0.components.suggestedScore', null);

        $this->withUser($otherInstructor)->getJson('/api/v1/instructor/courses/'.$algorithms->public_id.'/gradebook')
            ->assertForbidden();

        // Assignment component: 80 / 100 = 80%.
        $assignment = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$algorithms->public_id.'/assignments', [
            'title' => 'Graph Analysis',
            'due_at' => '2026-03-20 23:59:00',
            'max_score' => 100,
            'is_published' => true,
        ])->assertCreated();
        $submission = $this->withUser($student)->postJson('/api/v1/student/assignments/'.$assignment->json('data.id').'/submit', [
            'content' => 'Analysis attached.',
        ])->assertCreated();
        $this->withUser($instructor)->postJson('/api/v1/instructor/submissions/'.$submission->json('data.id').'/grade', [
            'score' => 80,
        ])->assertOk();

        // Assessment component: one auto-graded question worth 10 points answered correctly = 100%.
        $bank = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$algorithms->public_id.'/question-banks', [
            'title' => 'Algorithms Bank',
        ])->assertCreated();
        $question = $this->withUser($instructor)->postJson('/api/v1/instructor/question-banks/'.$bank->json('data.id').'/questions', [
            'type' => 'single_choice',
            'prompt' => 'Which data structure offers O(1) average lookup?',
            'points' => 10,
            'options' => [
                ['label' => 'Hash table', 'is_correct' => true],
                ['label' => 'Linked list', 'is_correct' => false],
            ],
        ])->assertCreated();
        $questionId = $question->json('data.id');
        $correctOption = collect($question->json('data.options'))->firstWhere('isCorrect', true)['id'];

        $assessment = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$algorithms->public_id.'/assessments', [
            'title' => 'Algorithms Quiz',
            'type' => 'quiz',
            'duration_minutes' => 15,
            'max_attempts' => 1,
            'show_results' => true,
            'status' => 'published',
            'questions' => [['question_id' => $questionId]],
        ])->assertCreated();
        $attempt = $this->withUser($student)->postJson('/api/v1/student/assessments/'.$assessment->json('data.id').'/attempts')->assertCreated();
        $attemptId = $attempt->json('data.attempt.id');
        $this->withUser($student)->putJson('/api/v1/student/attempts/'.$attemptId.'/answers', [
            'question_id' => $questionId,
            'selected_option_ids' => [$correctOption],
        ])->assertOk();
        $this->withUser($student)->postJson('/api/v1/student/attempts/'.$attemptId.'/submit')
            ->assertOk()
            ->assertJsonPath('data.percentage', 100);

        // Attendance component: a single present session = 100%.
        $session = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$algorithms->public_id.'/attendance-sessions', [
            'topic' => 'Complexity',
            'session_date' => '2026-03-09',
        ])->assertCreated();
        $this->withUser($instructor)->postJson('/api/v1/instructor/attendance-sessions/'.$session->json('data.id').'/mark', [
            'records' => [
                ['enrollmentId' => $enrollmentAlgorithms->public_id, 'status' => 'present'],
            ],
        ])->assertOk();

        // Suggested score = (80*40 + 100*40 + 100*20) / 100 = 92.
        $gradebook = $this->withUser($instructor)->getJson('/api/v1/instructor/courses/'.$algorithms->public_id.'/gradebook');
        $gradebook->assertOk()
            ->assertJsonPath('data.students.0.components.assignmentsAverage', 80)
            ->assertJsonPath('data.students.0.components.assessmentsAverage', 100)
            ->assertJsonPath('data.students.0.components.attendancePercent', 100)
            ->assertJsonPath('data.students.0.components.suggestedScore', 92);

        $gradeUrl = '/api/v1/instructor/courses/'.$algorithms->public_id.'/gradebook/'.$enrollmentAlgorithms->public_id;

        // Ownership, score bounds, cross-course enrollment and pending enrollment guards.
        $this->withUser($otherInstructor)->patchJson($gradeUrl, ['score_percent' => 88])->assertForbidden();
        $this->withUser($instructor)->patchJson($gradeUrl, ['score_percent' => 120])
            ->assertUnprocessable();
        $wrongCourseUrl = '/api/v1/instructor/courses/'.$algorithms->public_id.'/gradebook/'.$enrollmentDatabases->public_id;
        $this->withUser($instructor)->patchJson($wrongCourseUrl, ['score_percent' => 80])->assertNotFound();
        $pendingUrl = '/api/v1/instructor/courses/'.$algorithms->public_id.'/gradebook/'.$pendingEnrollment->public_id;
        $this->withUser($instructor)->patchJson($pendingUrl, ['score_percent' => 80, 'finalize' => true])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Only approved enrollments can receive a course grade.');

        // Draft grade is persisted but hidden from the student.
        $draft = $this->withUser($instructor)->patchJson($gradeUrl, [
            'score_percent' => 88,
            'remarks' => 'Draft remark',
        ]);
        $draft->assertOk()
            ->assertJsonPath('message', 'Course grade draft saved successfully.')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.scorePercent', 88)
            ->assertJsonPath('data.letterGrade', 'B')
            ->assertJsonPath('data.gradePoints', 3)
            ->assertJsonPath('data.creditUnits', 4)
            ->assertJsonPath('data.remarks', 'Draft remark')
            ->assertJsonPath('data.finalizedAt', null);
        $this->assertDatabaseHas('course_grades', [
            'enrollment_id' => $enrollmentAlgorithms->id,
            'status' => 'draft',
            'letter_grade' => 'B',
        ]);

        $draftPerformance = $this->withUser($student)->getJson('/api/v1/student/academics/performance');
        $draftPerformance->assertOk()
            ->assertJsonPath('data.summary.cumulativeGpa', null)
            ->assertJsonPath('data.summary.finalizedCourses', 0)
            ->assertJsonPath('data.summary.pendingCourses', 3)
            ->assertJsonPath('data.gpaScale', 4)
            ->assertJsonCount(5, 'data.gradeScale')
            ->assertJsonPath('data.gradeScale.0.letter', 'A')
            ->assertJsonPath('data.gradeScale.0.gradePoints', 4);
        $draftCourse = collect($draftPerformance->json('data.courses'))->firstWhere('enrollmentId', $enrollmentAlgorithms->public_id);
        $this->assertSame('pending', $draftCourse['status']);
        $this->assertNull($draftCourse['scorePercent']);
        $this->assertNull($draftCourse['letterGrade']);
        $this->assertNull($draftCourse['gradePoints']);
        $this->assertNull($draftCourse['remarks']);

        // Finalize the first course: 92% => A / 4.0.
        $finalized = $this->withUser($instructor)->patchJson($gradeUrl, [
            'score_percent' => 92,
            'remarks' => 'Excellent work',
            'finalize' => true,
        ]);
        $finalized->assertOk()
            ->assertJsonPath('message', 'Course grade finalized successfully.')
            ->assertJsonPath('data.status', 'finalized')
            ->assertJsonPath('data.scorePercent', 92)
            ->assertJsonPath('data.letterGrade', 'A')
            ->assertJsonPath('data.gradePoints', 4)
            ->assertJsonPath('data.creditUnits', 4);
        $this->assertNotNull($finalized->json('data.finalizedAt'));

        // Finalized grades are locked.
        $this->withUser($instructor)->patchJson($gradeUrl, [
            'score_percent' => 95,
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'This course grade has been finalized and is locked.');

        // Finalize Databases (82% => B / 3.0) and Networks (75% => C / 2.0).
        $this->withUser($instructor)->patchJson(
            '/api/v1/instructor/courses/'.$databases->public_id.'/gradebook/'.$enrollmentDatabases->public_id,
            ['score_percent' => 82, 'finalize' => true],
        )->assertOk()
            ->assertJsonPath('data.letterGrade', 'B')
            ->assertJsonPath('data.gradePoints', 3)
            ->assertJsonPath('data.creditUnits', 3);

        $this->withUser($instructor)->patchJson(
            '/api/v1/instructor/courses/'.$networks->public_id.'/gradebook/'.$enrollmentNetworks->public_id,
            ['score_percent' => 75, 'finalize' => true],
        )->assertOk()
            ->assertJsonPath('data.letterGrade', 'C')
            ->assertJsonPath('data.gradePoints', 2)
            ->assertJsonPath('data.creditUnits', 2);

        // Gradebook summary reflects finalized scores.
        $this->withUser($instructor)->getJson('/api/v1/instructor/courses/'.$algorithms->public_id.'/gradebook')
            ->assertOk()
            ->assertJsonPath('data.summary.finalized', 1)
            ->assertJsonPath('data.summary.pending', 0)
            ->assertJsonPath('data.summary.averageFinalizedScore', 92)
            ->assertJsonPath('data.students.0.grade.status', 'finalized')
            ->assertJsonPath('data.students.0.grade.letterGrade', 'A');

        // Student performance: GPA = (4*4 + 3*3 + 2*2) / 9 = 3.22, average = 84.89.
        $performance = $this->withUser($student)->getJson('/api/v1/student/academics/performance');
        $performance->assertOk()
            ->assertJsonPath('data.summary.cumulativeGpa', 3.22)
            ->assertJsonPath('data.summary.averageScore', 84.89)
            ->assertJsonPath('data.summary.totalCredits', 9)
            ->assertJsonPath('data.summary.gradedCredits', 9)
            ->assertJsonPath('data.summary.earnedCredits', 9)
            ->assertJsonPath('data.summary.qualityPoints', 29)
            ->assertJsonPath('data.summary.finalizedCourses', 3)
            ->assertJsonPath('data.summary.pendingCourses', 0)
            ->assertJsonPath('data.summary.totalCourses', 3)
            ->assertJsonCount(2, 'data.terms')
            ->assertJsonCount(2, 'data.trend');

        $terms = $performance->json('data.terms');
        $this->assertSame(2, $terms[0]['courseCount']);
        $this->assertSame(2, $terms[0]['gradedCourses']);
        $this->assertEquals(7, $terms[0]['credits']);
        $this->assertEquals(3.57, $terms[0]['gpa']);
        $this->assertEquals(87.71, $terms[0]['averageScore']);
        $this->assertSame(1, $terms[1]['courseCount']);
        $this->assertEquals(2, $terms[1]['credits']);
        $this->assertEquals(2.0, $terms[1]['gpa']);
        $this->assertEquals(75.0, $terms[1]['averageScore']);

        $trend = $performance->json('data.trend');
        $this->assertEquals(3.57, $trend[0]['value']);
        $this->assertEquals(2.0, $trend[1]['value']);
        $this->assertNotEmpty($trend[0]['label']);

        $algorithmsRow = collect($performance->json('data.courses'))->firstWhere('enrollmentId', $enrollmentAlgorithms->public_id);
        $this->assertSame('finalized', $algorithmsRow['status']);
        $this->assertEquals(92, $algorithmsRow['scorePercent']);
        $this->assertSame('A', $algorithmsRow['letterGrade']);
        $this->assertEquals(4, $algorithmsRow['gradePoints']);
        $this->assertTrue($algorithmsRow['passing']);
        $this->assertSame(4, $algorithmsRow['course']['creditUnits']);

        // Other students without approved enrollments see an empty transcript.
        $this->withUser($pendingStudent)->getJson('/api/v1/student/academics/performance')
            ->assertOk()
            ->assertJsonPath('data.summary.cumulativeGpa', null)
            ->assertJsonPath('data.summary.totalCourses', 0)
            ->assertJsonCount(0, 'data.terms')
            ->assertJsonCount(0, 'data.courses');

        $this->assertDatabaseCount('course_grades', 3);
        $this->assertSame(0, CourseGrade::query()->where('enrollment_id', $pendingEnrollment->id)->count());
    }

    public function test_default_credit_units_and_grade_scale_boundaries(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = $this->courseFor($instructor, [
            'title' => 'Academic Writing',
            'course_code' => 'GEN101',
            'credit_units' => null,
        ]);
        $enrollment = $this->enroll($student, $course);

        $gradebook = $this->withUser($instructor)->getJson('/api/v1/instructor/courses/'.$course->public_id.'/gradebook');
        $gradebook->assertOk()
            ->assertJsonPath('data.course.creditUnits', 3);

        $url = '/api/v1/instructor/courses/'.$course->public_id.'/gradebook/'.$enrollment->public_id;

        $this->withUser($instructor)->patchJson($url, [
            'score_percent' => 65,
            'finalize' => true,
        ])->assertOk()
            ->assertJsonPath('data.letterGrade', 'D')
            ->assertJsonPath('data.gradePoints', 1)
            ->assertJsonPath('data.creditUnits', 3);

        $performance = $this->withUser($student)->getJson('/api/v1/student/academics/performance');
        $performance->assertOk()
            ->assertJsonPath('data.summary.cumulativeGpa', 1)
            ->assertJsonPath('data.summary.totalCredits', 3)
            ->assertJsonPath('data.summary.earnedCredits', 3)
            ->assertJsonPath('data.courses.0.course.creditUnits', 3)
            ->assertJsonPath('data.courses.0.letterGrade', 'D');

        // Failing grade: F has zero points and does not earn credits.
        $otherStudent = User::factory()->student()->create();
        $otherEnrollment = $this->enroll($otherStudent, $course);
        $this->withUser($instructor)->patchJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/gradebook/'.$otherEnrollment->public_id,
            ['score_percent' => 59.99, 'finalize' => true],
        )->assertOk()
            ->assertJsonPath('data.letterGrade', 'F')
            ->assertJsonPath('data.gradePoints', 0)
            ->assertJsonPath('data.creditUnits', 3);

        $failed = $this->withUser($otherStudent)->getJson('/api/v1/student/academics/performance');
        $failed->assertOk()
            ->assertJsonPath('data.summary.cumulativeGpa', 0)
            ->assertJsonPath('data.summary.earnedCredits', 0)
            ->assertJsonPath('data.summary.totalCredits', 3)
            ->assertJsonPath('data.courses.0.passing', false);

        // Boundary 90 is an A and 60 is a D.
        $thirdStudent = User::factory()->student()->create();
        $thirdEnrollment = $this->enroll($thirdStudent, $course);
        $this->withUser($instructor)->patchJson(
            '/api/v1/instructor/courses/'.$course->public_id.'/gradebook/'.$thirdEnrollment->public_id,
            ['score_percent' => 90, 'finalize' => true],
        )->assertOk()
            ->assertJsonPath('data.letterGrade', 'A')
            ->assertJsonPath('data.gradePoints', 4);
    }
}
