<?php

namespace Tests\Feature\Api;

use App\Models\AcademicSession;
use App\Models\Category;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Faculty;
use App\Models\Institution;
use App\Models\Order;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use App\Services\EnrollmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAcademicOperationsTest extends TestCase
{
    use RefreshDatabase;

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
            'ends_on' => '2027-01-22',
            'is_current' => true,
        ]);

        return compact('institution', 'faculty', 'department', 'program', 'session', 'semester');
    }

    public function test_admin_manages_academic_structure_with_delete_guards(): void
    {
        $hierarchy = $this->seedHierarchy();
        $admin = User::factory()->admin()->create();
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = Course::factory()->published()->for($instructor, 'instructor')->for(Category::factory())->create([
            'program_id' => $hierarchy['program']->id,
            'department_id' => $hierarchy['department']->id,
            'faculty_id' => $hierarchy['faculty']->id,
            'semester_id' => $hierarchy['semester']->id,
        ]);
        $student->forceFill([
            'faculty_id' => $hierarchy['faculty']->id,
            'department_id' => $hierarchy['department']->id,
            'program_id' => $hierarchy['program']->id,
        ])->save();

        // Non-admin roles cannot reach academic configuration endpoints.
        $this->withUser($student)->getJson('/api/v1/admin/academic/faculties')->assertForbidden();
        $this->withUser($instructor)->postJson('/api/v1/admin/academic/faculties', [
            'name' => 'Unauthorized Faculty',
            'code' => 'UF',
        ])->assertForbidden();

        $this->withUser($admin)->getJson('/api/v1/admin/academic/faculties')
            ->assertOk()
            ->assertJsonPath('message', 'Academic units retrieved successfully.')
            ->assertJsonPath('data.resource', 'faculties')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $hierarchy['faculty']->public_id)
            ->assertJsonPath('data.items.0.departmentsCount', 1);

        // Create a second full academic hierarchy through the API.
        $facultyResponse = $this->withUser($admin)->postJson('/api/v1/admin/academic/faculties', [
            'name' => 'Faculty of Business',
            'code' => 'fb',
            'description' => 'Business and management programmes.',
        ]);
        $facultyResponse->assertCreated()
            ->assertJsonPath('message', 'Academic unit created successfully.')
            ->assertJsonPath('data.name', 'Faculty of Business')
            ->assertJsonPath('data.code', 'FB')
            ->assertJsonPath('data.slug', 'faculty-of-business');
        $businessFacultyId = $facultyResponse->json('data.id');
        $this->assertDatabaseHas('faculties', ['public_id' => $businessFacultyId, 'code' => 'FB']);

        $this->withUser($admin)->patchJson('/api/v1/admin/academic/faculties/'.$businessFacultyId, [
            'name' => 'Faculty of Management',
            'description' => 'Updated description.',
        ])->assertOk()
            ->assertJsonPath('message', 'Academic unit updated successfully.')
            ->assertJsonPath('data.name', 'Faculty of Management')
            ->assertJsonPath('data.slug', 'faculty-of-management');

        $departmentResponse = $this->withUser($admin)->postJson('/api/v1/admin/academic/departments', [
            'faculty_id' => $businessFacultyId,
            'name' => 'Department of Accounting',
            'code' => 'acc',
            'description' => 'Accounting and finance.',
        ]);
        $departmentResponse->assertCreated()
            ->assertJsonPath('data.name', 'Department of Accounting')
            ->assertJsonPath('data.facultyId', $businessFacultyId)
            ->assertJsonPath('data.faculty.name', 'Faculty of Management');
        $businessDepartmentId = $departmentResponse->json('data.id');

        $this->withUser($admin)->patchJson('/api/v1/admin/academic/departments/'.$businessDepartmentId, [
            'name' => 'Department of Finance and Accounting',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Department of Finance and Accounting');

        $programResponse = $this->withUser($admin)->postJson('/api/v1/admin/academic/programs', [
            'department_id' => $businessDepartmentId,
            'name' => 'Bachelor of Business Administration',
            'code' => 'BBA',
            'degree_type' => 'Bachelor',
            'duration_years' => 4,
            'description' => 'General management degree.',
        ]);
        $programResponse->assertCreated()
            ->assertJsonPath('data.degreeType', 'Bachelor')
            ->assertJsonPath('data.durationYears', 4)
            ->assertJsonPath('data.departmentId', $businessDepartmentId)
            ->assertJsonPath('data.department.faculty.id', $businessFacultyId);
        $businessProgramId = $programResponse->json('data.id');

        $this->withUser($admin)->patchJson('/api/v1/admin/academic/programs/'.$businessProgramId, [
            'name' => 'Bachelor of Business Studies',
            'duration_years' => 3,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Bachelor of Business Studies')
            ->assertJsonPath('data.durationYears', 3);

        $sessionResponse = $this->withUser($admin)->postJson('/api/v1/admin/academic/sessions', [
            'name' => '2027/2028',
            'starts_on' => '2027-09-01',
            'ends_on' => '2028-06-30',
            'status' => 'upcoming',
            'is_current' => true,
        ]);
        $sessionResponse->assertCreated()
            ->assertJsonPath('data.name', '2027/2028')
            ->assertJsonPath('data.isCurrent', true)
            ->assertJsonPath('data.semestersCount', 0);
        $nextSessionId = $sessionResponse->json('data.id');
        $this->assertDatabaseHas('academic_sessions', ['id' => $hierarchy['session']->id, 'is_current' => false]);

        $semesterResponse = $this->withUser($admin)->postJson('/api/v1/admin/academic/semesters', [
            'academic_session_id' => $nextSessionId,
            'name' => 'Semester One',
            'sequence' => 1,
            'starts_on' => '2027-09-01',
            'ends_on' => '2028-01-31',
            'is_current' => true,
        ]);
        $semesterResponse->assertCreated()
            ->assertJsonPath('data.name', 'Semester One')
            ->assertJsonPath('data.sequence', 1)
            ->assertJsonPath('data.academicSessionId', $nextSessionId)
            ->assertJsonPath('data.isCurrent', true);
        $nextSemesterId = $semesterResponse->json('data.id');
        $this->assertDatabaseHas('semesters', ['id' => $hierarchy['semester']->id, 'is_current' => false]);

        $this->withUser($admin)->patchJson('/api/v1/admin/academic/semesters/'.$nextSemesterId, [
            'name' => 'First Semester',
            'ends_on' => '2028-02-15',
        ])->assertOk()
            ->assertJsonPath('data.name', 'First Semester')
            ->assertJsonPath('data.endsOn', '2028-02-15');

        // Validation and date ordering.
        $this->withUser($admin)->postJson('/api/v1/admin/academic/faculties', [
            'code' => 'NO-NAME',
        ])->assertUnprocessable();
        $this->withUser($admin)->postJson('/api/v1/admin/academic/sessions', [
            'name' => 'Invalid Session',
            'starts_on' => '2028-09-01',
            'ends_on' => '2028-01-01',
        ])->assertUnprocessable();

        // Referenced units are protected from deletion.
        foreach ([
            ['faculties', $hierarchy['faculty']->public_id],
            ['departments', $hierarchy['department']->public_id],
            ['programs', $hierarchy['program']->public_id],
            ['sessions', $hierarchy['session']->public_id],
            ['semesters', $hierarchy['semester']->public_id],
        ] as [$resource, $unitId]) {
            $this->withUser($admin)->deleteJson('/api/v1/admin/academic/'.$resource.'/'.$unitId)
                ->assertUnprocessable()
                ->assertJsonPath('message', 'This academic unit is still referenced by other records and cannot be deleted.');
        }

        // Unreferenced units at the bottom of the hierarchy can be deleted.
        $this->withUser($admin)->deleteJson('/api/v1/admin/academic/semesters/'.$nextSemesterId)
            ->assertOk()
            ->assertJsonPath('message', 'Academic unit deleted successfully.');
        $this->assertDatabaseMissing('semesters', ['public_id' => $nextSemesterId]);

        $this->withUser($admin)->deleteJson('/api/v1/admin/academic/programs/'.$businessProgramId)
            ->assertOk();
        $this->assertDatabaseMissing('programs', ['public_id' => $businessProgramId]);

        // Resource listing remains alphabetical by name and preserves hierarchy.
        $departmentsResponse = $this->withUser($admin)->getJson('/api/v1/admin/academic/departments')
            ->assertOk()
            ->assertJsonCount(2, 'data.items');
        $businessDepartment = collect($departmentsResponse->json('data.items'))
            ->firstWhere('name', 'Department of Finance and Accounting');
        $this->assertNotNull($businessDepartment);
        $this->assertSame('Faculty of Management', $businessDepartment['faculty']['name']);
    }

    public function test_admin_allocates_courses_and_assigns_user_academic_affiliations(): void
    {
        $hierarchy = $this->seedHierarchy();
        $admin = User::factory()->admin()->create();
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $course = Course::factory()->published()->for($instructor, 'instructor')->for(Category::factory())->create([
            'title' => 'Distributed Systems',
            'price_cents' => 0,
        ]);

        $this->withUser($student)->patchJson('/api/v1/admin/courses/'.$course->public_id.'/allocate', [
            'program_id' => $hierarchy['program']->public_id,
            'semester_id' => $hierarchy['semester']->public_id,
            'course_code' => 'CS-401',
            'credit_units' => 4,
        ])->assertForbidden();

        $allocated = $this->withUser($admin)->patchJson('/api/v1/admin/courses/'.$course->public_id.'/allocate', [
            'program_id' => $hierarchy['program']->public_id,
            'semester_id' => $hierarchy['semester']->public_id,
            'course_code' => 'cs-401',
            'credit_units' => 4,
            'requires_enrollment_approval' => true,
        ]);
        $allocated->assertOk()
            ->assertJsonPath('message', 'Course allocated successfully.')
            ->assertJsonPath('data.id', $course->public_id)
            ->assertJsonPath('data.courseCode', 'CS-401')
            ->assertJsonPath('data.creditUnits', 4)
            ->assertJsonPath('data.requiresEnrollmentApproval', true)
            ->assertJsonPath('data.program.id', $hierarchy['program']->public_id)
            ->assertJsonPath('data.department.id', $hierarchy['department']->public_id)
            ->assertJsonPath('data.faculty.id', $hierarchy['faculty']->public_id)
            ->assertJsonPath('data.semester.id', $hierarchy['semester']->public_id)
            ->assertJsonPath('data.enrollmentsCount', 0)
            ->assertJsonPath('data.ordersCount', 0);
        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'program_id' => $hierarchy['program']->id,
            'department_id' => $hierarchy['department']->id,
            'faculty_id' => $hierarchy['faculty']->id,
            'semester_id' => $hierarchy['semester']->id,
            'course_code' => 'CS-401',
            'credit_units' => 4,
            'requires_enrollment_approval' => true,
        ]);

        $this->withUser($admin)->patchJson('/api/v1/admin/courses/'.$course->public_id.'/allocate', [
            'program_id' => $hierarchy['program']->public_id,
            'semester_id' => $hierarchy['semester']->public_id,
            'credit_units' => 0,
        ])->assertUnprocessable();

        // Assign a student to a program and academic identifier.
        $assigned = $this->withUser($admin)->patchJson('/api/v1/admin/users/'.$student->id.'/academic', [
            'program_id' => $hierarchy['program']->public_id,
            'academic_identifier' => ' cs-2026-001 ',
        ]);
        $assigned->assertOk()
            ->assertJsonPath('message', 'User academic assignment updated successfully.')
            ->assertJsonPath('data.id', $student->id)
            ->assertJsonPath('data.academicIdentifier', 'CS-2026-001')
            ->assertJsonPath('data.program.id', $hierarchy['program']->public_id)
            ->assertJsonPath('data.departmentId', $hierarchy['department']->public_id)
            ->assertJsonPath('data.facultyId', $hierarchy['faculty']->public_id);
        $this->assertDatabaseHas('users', [
            'id' => $student->id,
            'program_id' => $hierarchy['program']->id,
            'department_id' => $hierarchy['department']->id,
            'faculty_id' => $hierarchy['faculty']->id,
            'academic_identifier' => 'CS-2026-001',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'academic.user_assigned',
            'subject_type' => 'User',
            'subject_public_id' => (string) $student->id,
        ]);

        // A mismatched department and program is rejected.
        $secondDepartment = Department::query()->create([
            'faculty_id' => $hierarchy['faculty']->id,
            'name' => 'Department of Software Engineering',
            'code' => 'SE',
            'slug' => 'department-of-software-engineering',
        ]);
        $this->withUser($admin)->patchJson('/api/v1/admin/users/'.$student->id.'/academic', [
            'program_id' => $hierarchy['program']->public_id,
            'department_id' => $secondDepartment->public_id,
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'The department must match the selected program.');

        $this->withUser($admin)->patchJson('/api/v1/admin/users/'.$student->id.'/academic', [
            'program_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        ])->assertUnprocessable();

        // Clearing the program also clears its dependent hierarchy links.
        $this->withUser($admin)->patchJson('/api/v1/admin/users/'.$student->id.'/academic', [
            'program_id' => null,
        ])->assertOk()
            ->assertJsonPath('data.program', null)
            ->assertJsonPath('data.departmentId', null)
            ->assertJsonPath('data.facultyId', null);

        $this->withUser($instructor)->patchJson('/api/v1/admin/users/'.$student->id.'/academic', [
            'program_id' => $hierarchy['program']->public_id,
        ])->assertForbidden();
    }

    public function test_enrollment_approval_workflow_opens_and_blocks_student_access(): void
    {
        $hierarchy = $this->seedHierarchy();
        $admin = User::factory()->admin()->create();
        $instructor = User::factory()->instructor()->create();
        $studentA = User::factory()->student()->create(['name' => 'Amina Approval']);
        $studentB = User::factory()->student()->create(['name' => 'Bilal Rejection']);
        $paidStudent = User::factory()->student()->create(['name' => 'Chloe Paid']);
        $course = Course::factory()->published()->free()->for($instructor, 'instructor')->for(Category::factory())->create([
            'title' => 'Research Methods',
            'course_code' => 'RM-201',
            'credit_units' => 3,
            'faculty_id' => $hierarchy['faculty']->id,
            'department_id' => $hierarchy['department']->id,
            'program_id' => $hierarchy['program']->id,
            'semester_id' => $hierarchy['semester']->id,
            'requires_enrollment_approval' => true,
        ]);

        foreach ([$studentA, $studentB] as $student) {
            $student->forceFill([
                'faculty_id' => $hierarchy['faculty']->id,
                'department_id' => $hierarchy['department']->id,
                'program_id' => $hierarchy['program']->id,
            ])->save();
        }

        // Free enrollment on an approval-gated course becomes pending.
        $enrollA = $this->withUser($studentA)->postJson('/api/v1/courses/'.$course->public_id.'/enroll');
        $enrollA->assertCreated()
            ->assertJsonPath('message', 'Enrollment request submitted for approval.')
            ->assertJsonPath('data.approvalStatus', 'pending')
            ->assertJsonPath('data.course.id', $course->public_id);
        $enrollmentAId = $enrollA->json('data.id');

        $enrollB = $this->withUser($studentB)->postJson('/api/v1/courses/'.$course->public_id.'/enroll');
        $enrollB->assertCreated()
            ->assertJsonPath('data.approvalStatus', 'pending');
        $enrollmentBId = $enrollB->json('data.id');

        // Pending enrollments do not unlock learning content.
        $this->withUser($studentA)->getJson('/api/v1/student/courses/'.$course->public_id.'/content')
            ->assertForbidden();

        // Admin enrollment index exposes counts, pending-first ordering and search.
        $this->withUser($studentA)->getJson('/api/v1/admin/enrollments')->assertForbidden();
        $this->withUser($instructor)->patchJson('/api/v1/admin/enrollments/'.$enrollmentAId.'/decision', [
            'decision' => 'approve',
        ])->assertForbidden();

        $pendingList = $this->withUser($admin)->getJson('/api/v1/admin/enrollments?approval_status=pending');
        $pendingList->assertOk()
            ->assertJsonPath('message', 'Enrollments retrieved successfully.')
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.counts.pending', 2)
            ->assertJsonPath('data.counts.approved', 0)
            ->assertJsonPath('data.counts.rejected', 0);

        $searched = $this->withUser($admin)->getJson('/api/v1/admin/enrollments?search=Amina');
        $searched->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $enrollmentAId)
            ->assertJsonPath('data.items.0.student.name', 'Amina Approval')
            ->assertJsonPath('data.items.0.approvalStatus', 'pending');

        $this->withUser($admin)->getJson('/api/v1/admin/enrollments/'.$enrollmentAId)
            ->assertOk()
            ->assertJsonPath('data.id', $enrollmentAId)
            ->assertJsonPath('data.student.faculty.id', $hierarchy['faculty']->public_id)
            ->assertJsonPath('data.course.creditUnits', 3)
            ->assertJsonPath('data.course.courseCode', 'RM-201')
            ->assertJsonPath('data.course.semester.session.id', $hierarchy['session']->public_id);

        // Rejection requires a note; approval records the deciding administrator.
        $this->withUser($admin)->patchJson('/api/v1/admin/enrollments/'.$enrollmentBId.'/decision', [
            'decision' => 'reject',
        ])->assertUnprocessable();

        $approved = $this->withUser($admin)->patchJson('/api/v1/admin/enrollments/'.$enrollmentAId.'/decision', [
            'decision' => 'approve',
            'note' => 'Prerequisites verified.',
        ]);
        $approved->assertOk()
            ->assertJsonPath('message', 'Enrollment approved successfully.')
            ->assertJsonPath('data.approvalStatus', 'approved')
            ->assertJsonPath('data.decisionNote', 'Prerequisites verified.')
            ->assertJsonPath('data.approvedBy.id', $admin->public_id)
            ->assertJsonPath('data.approvedBy.name', $admin->name);
        $this->assertNotNull($approved->json('data.approvedAt'));
        $this->assertDatabaseHas('enrollments', [
            'public_id' => $enrollmentAId,
            'approval_status' => 'approved',
            'approved_by' => $admin->id,
            'decision_note' => 'Prerequisites verified.',
        ]);
        $this->assertGreaterThanOrEqual(1, $studentA->notifications()->count());

        $this->withUser($admin)->patchJson('/api/v1/admin/enrollments/'.$enrollmentAId.'/decision', [
            'decision' => 'reject',
            'note' => 'Too late.',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'This enrollment request has already been processed.');

        // Approved students can open the course; rejected students remain locked out.
        $this->withUser($studentA)->getJson('/api/v1/student/courses/'.$course->public_id.'/content')
            ->assertOk();

        $rejected = $this->withUser($admin)->patchJson('/api/v1/admin/enrollments/'.$enrollmentBId.'/decision', [
            'decision' => 'reject',
            'note' => 'Missing prerequisite course.',
        ]);
        $rejected->assertOk()
            ->assertJsonPath('message', 'Enrollment rejected successfully.')
            ->assertJsonPath('data.approvalStatus', 'rejected')
            ->assertJsonPath('data.decisionNote', 'Missing prerequisite course.');
        $this->withUser($studentB)->getJson('/api/v1/student/courses/'.$course->public_id.'/content')
            ->assertForbidden();

        $all = $this->withUser($admin)->getJson('/api/v1/admin/enrollments');
        $all->assertOk()
            ->assertJsonPath('data.counts.pending', 0)
            ->assertJsonPath('data.counts.approved', 1)
            ->assertJsonPath('data.counts.rejected', 1);

        $filtered = $this->withUser($admin)->getJson('/api/v1/admin/enrollments?approval_status=rejected');
        $filtered->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $enrollmentBId);

        // Paid checkout fulfillment remains immediately approved even when approval is required.
        $paidCourse = Course::factory()->published()->for($instructor, 'instructor')->for(Category::factory())->create([
            'title' => 'Advanced Data Analytics',
            'price_cents' => 7900,
            'requires_enrollment_approval' => true,
        ]);
        $order = Order::factory()->paid()->for($paidStudent, 'user')->create([
            'course_id' => $paidCourse->id,
            'total_cents' => 7900,
            'subtotal_cents' => 7900,
        ]);
        $paidEnrollment = app(EnrollmentService::class)->enrollForPaidOrder($order);
        $this->assertNotNull($paidEnrollment);
        $this->assertSame('approved', $paidEnrollment->approval_status);
        $this->assertDatabaseHas('enrollments', [
            'id' => $paidEnrollment->id,
            'approval_status' => 'approved',
        ]);
    }
}
