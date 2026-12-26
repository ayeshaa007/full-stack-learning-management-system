<?php

namespace Tests\Feature\Api;

use App\Models\AcademicSession;
use App\Models\Category;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Faculty;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcademicStructureTest extends TestCase
{
    use RefreshDatabase;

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
            'website' => 'https://eduvia.test',
            'timezone' => 'UTC',
        ]);
        $faculty = Faculty::query()->create([
            'institution_id' => $institution->id,
            'name' => 'Faculty of Computing',
            'code' => 'FC',
            'slug' => 'computing',
            'description' => 'Computing disciplines.',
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

    public function test_public_structure_endpoint_returns_hierarchy_and_real_counts(): void
    {
        $hierarchy = $this->seedHierarchy();
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $category = Category::factory()->create();
        $course = Course::factory()->published()->for($instructor, 'instructor')->for($category)->create([
            'program_id' => $hierarchy['program']->id,
            'department_id' => $hierarchy['department']->id,
            'faculty_id' => $hierarchy['faculty']->id,
            'semester_id' => $hierarchy['semester']->id,
            'course_code' => 'CS101',
            'credit_units' => 3,
            'rating_average' => 4.5,
            'reviews_count' => 2,
        ]);
        Course::factory()->draft()->for($instructor, 'instructor')->for($category)->create([
            'program_id' => $hierarchy['program']->id,
        ]);
        Enrollment::factory()->for($student, 'user')->for($course, 'course')->create();

        $response = $this->getJson('/api/v1/academic/structure');

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Academic structure retrieved successfully.')
            ->assertJsonPath('data.institution.name', 'Eduvia University')
            ->assertJsonPath('data.currentSession.name', '2026/2027')
            ->assertJsonPath('data.summary.publishedCourses', 1)
            ->assertJsonPath('data.summary.faculties', 1)
            ->assertJsonPath('data.summary.departments', 1)
            ->assertJsonPath('data.summary.programs', 1)
            ->assertJsonPath('data.summary.students', 1)
            ->assertJsonPath('data.summary.instructors', 1)
            ->assertJsonPath('data.summary.enrollments', 1)
            ->assertJsonPath('data.faculties.0.name', 'Faculty of Computing')
            ->assertJsonPath('data.faculties.0.publishedCoursesCount', 1)
            ->assertJsonPath('data.faculties.0.departments.0.programs.0.name', 'BSc Computer Science')
            ->assertJsonPath('data.faculties.0.departments.0.programs.0.publishedCoursesCount', 1)
            ->assertJsonPath('data.sessions.0.semesters.0.name', 'First Semester');

        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $response->json('data.faculties.0.id'));
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $response->json('data.faculties.0.departments.0.programs.0.id'));
    }

    public function test_structure_endpoint_handles_empty_hierarchy_gracefully(): void
    {
        $this->getJson('/api/v1/academic/structure')
            ->assertOk()
            ->assertJsonPath('data.institution', null)
            ->assertJsonPath('data.faculties', [])
            ->assertJsonPath('data.sessions', [])
            ->assertJsonPath('data.summary.publishedCourses', 0)
            ->assertJsonPath('data.summary.faculties', 0);
    }

    public function test_public_course_resources_expose_academic_placement(): void
    {
        $hierarchy = $this->seedHierarchy();
        $instructor = User::factory()->instructor()->create();
        $category = Category::factory()->create();
        $course = Course::factory()->published()->for($instructor, 'instructor')->for($category)->create([
            'program_id' => $hierarchy['program']->id,
            'department_id' => $hierarchy['department']->id,
            'faculty_id' => $hierarchy['faculty']->id,
            'semester_id' => $hierarchy['semester']->id,
            'course_code' => 'CS101',
            'credit_units' => 3,
        ]);

        $this->getJson('/api/v1/courses/'.$course->public_id)
            ->assertOk()
            ->assertJsonPath('data.courseCode', 'CS101')
            ->assertJsonPath('data.creditUnits', 3)
            ->assertJsonPath('data.faculty.code', 'FC')
            ->assertJsonPath('data.department.code', 'CS')
            ->assertJsonPath('data.program.name', 'BSc Computer Science')
            ->assertJsonPath('data.semester.name', 'First Semester')
            ->assertJsonPath('data.semester.session.name', '2026/2027');

        $this->getJson('/api/v1/courses')
            ->assertOk()
            ->assertJsonPath('data.items.0.program.name', 'BSc Computer Science')
            ->assertJsonPath('data.items.0.courseCode', 'CS101');
    }

    public function test_instructor_can_assign_academic_placement_when_creating_a_course(): void
    {
        $hierarchy = $this->seedHierarchy();
        $instructor = User::factory()->instructor()->create();
        $category = Category::factory()->create();
        $token = $instructor->createToken('test-token')->plainTextToken;

        $response = $this->withToken($token)->postJson('/api/v1/instructor/courses', [
            'title' => 'Algorithms and Data Structures',
            'category_id' => $category->id,
            'program_id' => $hierarchy['program']->id,
            'semester_id' => $hierarchy['semester']->id,
            'course_code' => 'cs-201',
            'credit_units' => 4,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.courseCode', 'CS-201')
            ->assertJsonPath('data.creditUnits', 4)
            ->assertJsonPath('data.program.id', $hierarchy['program']->public_id)
            ->assertJsonPath('data.department.id', $hierarchy['department']->public_id)
            ->assertJsonPath('data.faculty.id', $hierarchy['faculty']->public_id)
            ->assertJsonPath('data.semester.id', $hierarchy['semester']->public_id);

        $this->assertDatabaseHas('courses', [
            'title' => 'Algorithms and Data Structures',
            'program_id' => $hierarchy['program']->id,
            'department_id' => $hierarchy['department']->id,
            'faculty_id' => $hierarchy['faculty']->id,
            'semester_id' => $hierarchy['semester']->id,
            'course_code' => 'CS-201',
            'credit_units' => 4,
        ]);
    }
}
