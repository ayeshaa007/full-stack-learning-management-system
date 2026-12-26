<?php

namespace Tests\Feature\Api;

use App\Models\AcademicSession;
use App\Models\ActivityLog;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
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
use App\Models\RolePermission;
use App\Models\Semester;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminGovernanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-05-15 10:00:00');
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

    /**
     * @return array{institution: Institution, faculty: Faculty, department: Department, program: Program, session: AcademicSession, semester: Semester}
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
            'slug' => 'faculty-of-computing',
        ]);
        $department = Department::query()->create([
            'faculty_id' => $faculty->id,
            'name' => 'Department of Computer Science',
            'code' => 'CS',
            'slug' => 'department-of-computer-science',
        ]);
        $program = Program::query()->create([
            'department_id' => $department->id,
            'name' => 'BSc Computer Science',
            'code' => 'BSC-CS',
            'slug' => 'bsc-computer-science',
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
        $semester = Semester::query()->create([
            'academic_session_id' => $session->id,
            'name' => 'First Semester',
            'sequence' => 1,
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-01-31',
            'is_current' => true,
        ]);

        return compact('institution', 'faculty', 'department', 'program', 'session', 'semester');
    }

    public function test_role_permissions_matrix_updates_middleware_enforcement_and_admin_lockout_guard(): void
    {
        $instructor = User::factory()->instructor()->create();
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();
        $course = Course::factory()->published()->free()->for($instructor, 'instructor')->for(Category::factory())->create();

        $matrix = $this->withUser($admin)->getJson('/api/v1/admin/permissions');
        $matrix->assertOk()
            ->assertJsonPath('message', 'Role permissions retrieved successfully.')
            ->assertJsonPath('data.roles.student.0.editable', true)
            ->assertJsonPath('data.roles.admin.0.editable', true);

        $adminPermissions = collect($matrix->json('data.roles.admin'));
        $this->assertNotNull($adminPermissions->firstWhere('permission', 'manage_roles'));
        $this->assertFalse($adminPermissions->firstWhere('permission', 'manage_roles')['editable']);
        $this->assertTrue($adminPermissions->firstWhere('permission', 'view_activity')['allowed']);

        // Non-admin roles cannot inspect or mutate the matrix.
        $this->withUser($student)->getJson('/api/v1/admin/permissions')->assertForbidden();
        $this->withUser($instructor)->getJson('/api/v1/admin/permissions')->assertForbidden();
        $this->withUser($instructor)->putJson('/api/v1/admin/permissions', [
            'permissions' => [
                ['role' => 'student', 'permission' => 'view_grades', 'allowed' => false],
            ],
        ])->assertForbidden();

        // Empty, unknown permissions and invalid role payloads are rejected.
        $this->withUser($admin)->putJson('/api/v1/admin/permissions', ['permissions' => []])
            ->assertUnprocessable();
        $this->withUser($admin)->putJson('/api/v1/admin/permissions', [
            'permissions' => [
                ['role' => 'admin', 'permission' => 'not_a_real_permission', 'allowed' => true],
            ],
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Unknown permission.');

        // Persisted denials block the guarded route for the instructor role.
        $updated = $this->withUser($admin)->putJson('/api/v1/admin/permissions', [
            'permissions' => [
                ['role' => 'instructor', 'permission' => 'manage_schedules', 'allowed' => false],
                ['role' => 'instructor', 'permission' => 'upload_resources', 'allowed' => false],
                ['role' => 'admin', 'permission' => 'view_activity', 'allowed' => false],
            ],
        ]);
        $updated->assertOk()
            ->assertJsonPath('message', 'Role permissions updated successfully.');
        $instructorMatrix = collect($updated->json('data.roles.instructor'));
        $this->assertFalse($instructorMatrix->firstWhere('permission', 'manage_schedules')['allowed']);
        $this->assertFalse($instructorMatrix->firstWhere('permission', 'upload_resources')['allowed']);
        $this->assertDatabaseHas('role_permissions', [
            'role' => 'instructor',
            'permission' => 'manage_schedules',
            'allowed' => false,
        ]);

        $this->withUser($instructor)->getJson('/api/v1/instructor/courses/'.$course->public_id.'/schedules')
            ->assertForbidden();
        $this->withUser($instructor)->getJson('/api/v1/instructor/courses/'.$course->public_id.'/resources')
            ->assertForbidden();
        $this->withUser($admin)->getJson('/api/v1/admin/activity-logs')->assertForbidden();

        // Administrators cannot lock the role out of permission management.
        $before = RolePermission::query()
            ->where('role', 'admin')
            ->where('permission', 'manage_roles')
            ->value('allowed');
        $this->withUser($admin)->putJson('/api/v1/admin/permissions', [
            'permissions' => [
                ['role' => 'instructor', 'permission' => 'manage_schedules', 'allowed' => true],
                ['role' => 'admin', 'permission' => 'manage_roles', 'allowed' => false],
            ],
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'The administrator role must retain permission management access.');
        $this->assertSame($before, RolePermission::query()
            ->where('role', 'admin')
            ->where('permission', 'manage_roles')
            ->value('allowed'));
        // Failed transaction rolls back the earlier row in the same request.
        $this->assertDatabaseHas('role_permissions', [
            'role' => 'instructor',
            'permission' => 'manage_schedules',
            'allowed' => false,
        ]);

        // Re-enabling restores access using the same persisted permission endpoint.
        $restored = $this->withUser($admin)->putJson('/api/v1/admin/permissions', [
            'permissions' => [
                ['role' => 'instructor', 'permission' => 'manage_schedules', 'allowed' => true],
                ['role' => 'admin', 'permission' => 'view_activity', 'allowed' => true],
            ],
        ]);
        $restored->assertOk();
        $this->withUser($instructor)->getJson('/api/v1/instructor/courses/'.$course->public_id.'/schedules')
            ->assertOk();
        $this->withUser($admin)->getJson('/api/v1/admin/activity-logs')->assertOk();

        // Student route permissions are enforced server-side as well.
        $this->withUser($admin)->putJson('/api/v1/admin/permissions', [
            'permissions' => [
                ['role' => 'student', 'permission' => 'view_grades', 'allowed' => false],
            ],
        ])->assertOk();
        $this->withUser($student)->getJson('/api/v1/student/academics/performance')->assertForbidden();
        $this->withUser($student)->getJson('/api/v1/student/academics/timetable')->assertOk();
    }

    public function test_admin_analytics_reports_csv_export_and_activity_log_filtering(): void
    {
        $hierarchy = $this->seedHierarchy();
        $admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
        $instructor = User::factory()->instructor()->create(['name' => 'Ivan Instructor']);
        $student = User::factory()->student()->create([
            'name' => 'Sara Student',
            'email' => 'sara.student@example.test',
            'academic_identifier' => 'CS-2026-001',
        ]);
        $student->forceFill([
            'faculty_id' => $hierarchy['faculty']->id,
            'department_id' => $hierarchy['department']->id,
            'program_id' => $hierarchy['program']->id,
        ])->save();

        $course = Course::factory()->published()->free()->for($instructor, 'instructor')->for(Category::factory())->create([
            'title' => 'Distributed Systems',
            'course_code' => 'CS-401',
            'credit_units' => 4,
            'faculty_id' => $hierarchy['faculty']->id,
            'department_id' => $hierarchy['department']->id,
            'program_id' => $hierarchy['program']->id,
            'semester_id' => $hierarchy['semester']->id,
        ]);
        $enrollment = Enrollment::factory()->create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'approval_status' => 'approved',
            'status' => 'active',
        ]);

        CourseGrade::query()->create([
            'enrollment_id' => $enrollment->id,
            'user_id' => $student->id,
            'course_id' => $course->id,
            'score_percent' => 93,
            'letter_grade' => 'A',
            'grade_points' => 4.0,
            'credit_units' => 4,
            'status' => 'finalized',
            'graded_by' => $instructor->id,
            'finalized_by' => $instructor->id,
            'finalized_at' => now(),
        ]);

        $attendanceSession = AttendanceSession::query()->create([
            'course_id' => $course->id,
            'created_by' => $instructor->id,
            'topic' => 'Consensus',
            'session_date' => '2026-05-14',
            'status' => 'completed',
        ]);
        AttendanceRecord::query()->create([
            'attendance_session_id' => $attendanceSession->id,
            'enrollment_id' => $enrollment->id,
            'user_id' => $student->id,
            'status' => 'present',
            'recorded_by' => $instructor->id,
            'recorded_at' => now(),
        ]);

        $assignment = Assignment::query()->create([
            'course_id' => $course->id,
            'created_by' => $instructor->id,
            'title' => 'Replication Lab',
            'instructions' => 'Submit the lab report.',
            'due_at' => now()->addDays(3),
            'max_score' => 50,
            'is_published' => true,
        ]);
        AssignmentSubmission::query()->create([
            'assignment_id' => $assignment->id,
            'user_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'content' => 'Completed report.',
            'submitted_at' => now(),
            'status' => 'graded',
            'score' => 45,
            'graded_by' => $instructor->id,
            'graded_at' => now(),
        ]);

        $assessment = Assessment::query()->create([
            'course_id' => $course->id,
            'created_by' => $instructor->id,
            'title' => 'Midterm Exam',
            'type' => 'exam',
            'max_attempts' => 1,
            'passing_percent' => 60,
            'show_results' => true,
            'status' => 'published',
        ]);
        AssessmentAttempt::query()->create([
            'assessment_id' => $assessment->id,
            'user_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'attempt_number' => 1,
            'status' => 'graded',
            'started_at' => now(),
            'submitted_at' => now(),
            'score' => 90,
            'max_score' => 100,
            'percentage' => 90,
            'passed' => true,
            'graded_at' => now(),
        ]);

        // Trigger a real activity log through the calendar API.
        $calendar = $this->withUser($admin)->postJson('/api/v1/admin/calendar-events', [
            'title' => 'Registration Deadline',
            'starts_at' => '2026-05-20T09:00:00Z',
            'ends_at' => '2026-05-20T17:00:00Z',
            'type' => 'registration',
            'audience' => 'students',
        ]);
        $calendar->assertCreated();

        $overview = $this->withUser($admin)->getJson('/api/v1/admin/analytics/overview');
        $overview->assertOk()
            ->assertJsonPath('message', 'Academic analytics retrieved successfully.')
            ->assertJsonPath('data.structure.faculties', 1)
            ->assertJsonPath('data.structure.programs', 1)
            ->assertJsonPath('data.users.students', 1)
            ->assertJsonPath('data.users.instructors', 1)
            ->assertJsonPath('data.courses.total', 1)
            ->assertJsonPath('data.courses.allocatedToProgram', 1)
            ->assertJsonPath('data.enrollments.total', 1)
            ->assertJsonPath('data.enrollments.approved', 1)
            ->assertJsonPath('data.grades.finalized', 1)
            ->assertJsonPath('data.grades.averageGpa', 4)
            ->assertJsonPath('data.grades.distribution.0.letter', 'A')
            ->assertJsonPath('data.grades.distribution.0.count', 1)
            ->assertJsonPath('data.attendance.present', 1)
            ->assertJsonPath('data.attendance.percentage', 100)
            ->assertJsonPath('data.attendance.warningStudents', 0)
            ->assertJsonPath('data.assignments.published', 1)
            ->assertJsonPath('data.assignments.submissions', 1)
            ->assertJsonPath('data.assignments.graded', 1)
            ->assertJsonPath('data.assessments.published', 1)
            ->assertJsonPath('data.assessments.attempts', 1)
            ->assertJsonPath('data.assessments.gradedAttempts', 1)
            ->assertJsonPath('data.assessments.averagePercentage', 90)
            ->assertJsonPath('data.assessments.passRate', 100)
            ->assertJsonPath('data.enrollmentByProgram.0.approved', 1)
            ->assertJsonPath('data.coursePerformance.0.course', 'Distributed Systems')
            ->assertJsonPath('data.coursePerformance.0.approvedEnrollments', 1)
            ->assertJsonPath('data.coursePerformance.0.averageScore', 93)
            ->assertJsonPath('data.coursePerformance.0.attendancePercent', 100)
            ->assertJsonPath('data.coursePerformance.0.assignmentCompletionPercent', 100)
            ->assertJsonPath('data.coursePerformance.0.assessmentPassRate', 100);

        // Reports expose structured headers and rows for each report type.
        foreach ([
            'enrollments' => ['Student', 'Sara Student', 'CS-401'],
            'grades' => ['Student', 'Sara Student', 'A'],
            'attendance' => ['Student', 'Sara Student', 'present'],
            'assessments' => ['Student', 'Sara Student', 'Midterm Exam'],
        ] as $type => [$header, $studentName, $needle]) {
            $filename = $type === 'assessments'
                ? 'assessment-attempts-2026-05-15.csv'
                : 'academic-'.$type.'-2026-05-15.csv';
            $report = $this->withUser($admin)->getJson('/api/v1/admin/reports/'.$type);
            $report->assertOk()
                ->assertJsonPath('message', 'Academic report generated successfully.')
                ->assertJsonPath('data.headers.0', $header)
                ->assertJsonPath('data.headers.1', 'Email')
                ->assertJsonPath('data.rows.0.0', $studentName)
                ->assertJsonPath('data.rows.0.1', 'sara.student@example.test')
                ->assertJsonPath('data.filename', $filename);

            $export = $this->withUser($admin)->get('/api/v1/admin/reports/'.$type.'/export');
            $export->assertOk();
            $this->assertStringStartsWith('text/csv', (string) $export->headers->get('Content-Type'));
            $this->assertStringContainsString($filename, (string) $export->headers->get('Content-Disposition'));
            $csv = $export->streamedContent();
            $this->assertStringContainsString($header, $csv);
            $this->assertStringContainsString($studentName, $csv);
            $this->assertStringContainsString($needle, $csv);
        }

        // Non-admin roles cannot read reports or export data.
        $this->withUser($student)->getJson('/api/v1/admin/analytics/overview')->assertForbidden();
        $this->withUser($instructor)->getJson('/api/v1/admin/reports/grades')->assertForbidden();
        $this->withUser($instructor)->get('/api/v1/admin/reports/grades/export')->assertForbidden();

        // Activity log is populated by real administrative actions and filterable.
        $manualLog = ActivityLog::query()->create([
            'user_id' => $instructor->id,
            'action' => 'course.updated',
            'subject_type' => 'Course',
            'subject_public_id' => $course->public_id,
            'description' => 'Course settings updated.',
            'metadata' => ['field' => 'title'],
        ]);
        $manualLog->forceFill([
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ])->saveQuietly();

        $allLogs = $this->withUser($admin)->getJson('/api/v1/admin/activity-logs');
        $allLogs->assertOk()
            ->assertJsonPath('message', 'Activity logs retrieved successfully.')
            ->assertJsonCount(2, 'data.items');
        $this->assertSame('calendar.event_created', $allLogs->json('data.items.0.action'));
        $this->assertSame($admin->public_id, $allLogs->json('data.items.0.user.id'));

        $this->withUser($admin)->getJson('/api/v1/admin/activity-logs?action=calendar.event_created')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.action', 'calendar.event_created');
        $this->withUser($admin)->getJson('/api/v1/admin/activity-logs?user='.$instructor->id)
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.action', 'course.updated');
        $this->withUser($admin)->getJson('/api/v1/admin/activity-logs?subject_type=Course')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.subjectPublicId', $course->public_id);
        $this->withUser($admin)->getJson('/api/v1/admin/activity-logs?search=calendar%20event')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.description', 'Academic calendar event created.');
        $this->withUser($admin)->getJson('/api/v1/admin/activity-logs?from=2026-05-14&to=2026-05-15')
            ->assertOk()
            ->assertJsonCount(1, 'data.items');
        $this->withUser($admin)->getJson('/api/v1/admin/activity-logs?per_page=1&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.pagination.currentPage', 2)
            ->assertJsonPath('data.pagination.total', 2);
        $this->withUser($student)->getJson('/api/v1/admin/activity-logs')->assertForbidden();
    }
}
