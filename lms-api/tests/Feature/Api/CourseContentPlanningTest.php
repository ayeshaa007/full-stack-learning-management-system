<?php

namespace Tests\Feature\Api;

use App\Models\AcademicCalendarEvent;
use App\Models\AcademicSession;
use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\Category;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\CourseResource;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Faculty;
use App\Models\Institution;
use App\Models\Lesson;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CourseContentPlanningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-10 08:00:00');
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

    private function enroll(User $student, Course $course, string $approval = 'approved', array $overrides = []): Enrollment
    {
        return Enrollment::factory()->create(array_merge([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'approval_status' => $approval,
        ], $overrides));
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

    public function test_course_resources_private_upload_download_listing_and_deletion(): void
    {
        Storage::fake('local');

        $instructor = User::factory()->instructor()->create();
        $otherInstructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $pendingStudent = User::factory()->student()->create();
        $course = $this->courseFor($instructor);
        $this->enroll($student, $course);
        $this->enroll($pendingStudent, $course, 'pending');

        $upload = UploadedFile::fake()->createWithContent('lecture-notes.pdf', 'Private course notes content.');
        $fileResponse = $this->withUser($instructor)->post('/api/v1/instructor/courses/'.$course->public_id.'/resources', [
            'title' => 'Week 1 Notes',
            'description' => 'Core definitions',
            'type' => 'document',
            'file' => $upload,
        ]);

        $fileResponse->assertCreated()
            ->assertJsonPath('message', 'Course resource uploaded successfully.')
            ->assertJsonPath('data.title', 'Week 1 Notes')
            ->assertJsonPath('data.type', 'document')
            ->assertJsonPath('data.hasFile', true)
            ->assertJsonPath('data.fileName', 'lecture-notes.pdf')
            ->assertJsonPath('data.externalUrl', null)
            ->assertJsonPath('data.position', 1)
            ->assertJsonPath('data.courseId', $course->public_id)
            ->assertJsonPath('data.courseTitle', 'Data Structures');

        $fileResourceId = $fileResponse->json('data.id');
        $this->assertSame(
            '/instructor/resources/'.$fileResourceId.'/download',
            $fileResponse->json('data.downloadUrl')
        );

        $resource = CourseResource::query()->where('public_id', $fileResourceId)->firstOrFail();
        $this->assertStringStartsWith('courses/resources/'.$course->id.'/', $resource->file_path);
        Storage::disk('local')->assertExists($resource->file_path);

        // Resource must contain either a file or an external URL, but not both.
        $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/resources', [
            'title' => 'Empty Resource',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Upload a file or provide an external URL.');

        $this->withUser($instructor)->post('/api/v1/instructor/courses/'.$course->public_id.'/resources', [
            'title' => 'Both Resource',
            'external_url' => 'https://example.com/reading',
            'file' => UploadedFile::fake()->createWithContent('extra.pdf', 'Extra content.'),
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Provide either an uploaded file or an external URL, not both.');

        // Disallowed file extension is rejected and nothing is stored.
        $this->withUser($instructor)->post('/api/v1/instructor/courses/'.$course->public_id.'/resources', [
            'title' => 'Executable',
            'file' => UploadedFile::fake()->create('malware.exe', 4, 'application/x-msdownload'),
        ])->assertUnprocessable();

        // External link resource has no private file.
        $linkResponse = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/resources', [
            'title' => 'Official Docs',
            'type' => 'link',
            'external_url' => 'https://example.com/docs',
            'position' => 5,
        ]);
        $linkResponse->assertCreated()
            ->assertJsonPath('data.type', 'link')
            ->assertJsonPath('data.hasFile', false)
            ->assertJsonPath('data.downloadUrl', null)
            ->assertJsonPath('data.externalUrl', 'https://example.com/docs')
            ->assertJsonPath('data.position', 5);
        $linkResourceId = $linkResponse->json('data.id');

        // Other instructors cannot manage or download resources of a course they do not own.
        $this->withUser($otherInstructor)->getJson('/api/v1/instructor/courses/'.$course->public_id.'/resources')
            ->assertForbidden();
        $this->withUser($otherInstructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/resources', [
            'title' => 'Intrusion',
            'external_url' => 'https://example.com/intrusion',
        ])->assertForbidden();
        $this->withUser($otherInstructor)->getJson('/api/v1/instructor/resources/'.$fileResourceId.'/download')
            ->assertForbidden();
        $this->withUser($otherInstructor)->deleteJson('/api/v1/instructor/resources/'.$fileResourceId)
            ->assertForbidden();

        // Owner can list and download.
        $this->withUser($instructor)->getJson('/api/v1/instructor/courses/'.$course->public_id.'/resources')
            ->assertOk()
            ->assertJsonCount(2, 'data.items');
        $download = $this->withUser($instructor)->get('/api/v1/instructor/resources/'.$fileResourceId.'/download');
        $download->assertOk();
        $this->assertStringContainsString('attachment', (string) $download->headers->get('content-disposition'));
        $this->assertSame('Private course notes content.', $download->streamedContent());

        // Approved students see both resources and may download the private file.
        $studentList = $this->withUser($student)->getJson('/api/v1/student/resources?course='.$course->public_id);
        $studentList->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.courseId', $course->public_id)
            ->assertJsonPath('data.items.0.downloadUrl', '/student/resources/'.$fileResourceId.'/download');
        $studentDownload = $this->withUser($student)->get('/api/v1/student/resources/'.$fileResourceId.'/download');
        $studentDownload->assertOk();
        $this->assertSame('Private course notes content.', $studentDownload->streamedContent());

        // Pending students have no access to course resources.
        $this->withUser($pendingStudent)->getJson('/api/v1/student/resources')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
        $this->withUser($pendingStudent)->get('/api/v1/student/resources/'.$fileResourceId.'/download')
            ->assertForbidden();
        $this->withUser($pendingStudent)->get('/api/v1/student/resources/'.$linkResourceId.'/download')
            ->assertForbidden();
        $this->withUser($student)->get('/api/v1/student/resources/'.$linkResourceId.'/download')
            ->assertNotFound();
        $this->withUser($student)->getJson('/api/v1/student/resources?type=link')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $linkResourceId);

        // Deleting the file resource removes both the database record and private file.
        $this->withUser($instructor)->deleteJson('/api/v1/instructor/resources/'.$fileResourceId)
            ->assertOk()
            ->assertJsonPath('message', 'Course resource deleted successfully.');
        $this->assertDatabaseMissing('course_resources', ['id' => $resource->id]);
        Storage::disk('local')->assertMissing($resource->file_path);
        $this->assertDatabaseHas('course_resources', ['public_id' => $linkResourceId]);
        $this->assertGreaterThanOrEqual(3, ActivityLog::query()->count());
    }

    public function test_schedules_announcements_and_lesson_prerequisites_with_ownership_and_cycle_guards(): void
    {
        $hierarchy = $this->seedHierarchy();
        $instructor = User::factory()->instructor()->create();
        $otherInstructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create([
            'faculty_id' => $hierarchy['faculty']->id,
            'department_id' => $hierarchy['department']->id,
            'program_id' => $hierarchy['program']->id,
        ]);
        $pendingStudent = User::factory()->student()->create([
            'faculty_id' => $hierarchy['faculty']->id,
            'department_id' => $hierarchy['department']->id,
            'program_id' => $hierarchy['program']->id,
        ]);

        $course = $this->courseFor($instructor, [
            'faculty_id' => $hierarchy['faculty']->id,
            'department_id' => $hierarchy['department']->id,
            'program_id' => $hierarchy['program']->id,
            'semester_id' => $hierarchy['semester1']->id,
        ]);
        $otherCourse = $this->courseFor($otherInstructor, [
            'title' => 'Operating Systems',
            'course_code' => 'CS305',
            'faculty_id' => $hierarchy['faculty']->id,
            'department_id' => $hierarchy['department']->id,
            'program_id' => $hierarchy['program']->id,
            'semester_id' => $hierarchy['semester1']->id,
        ]);
        $this->enroll($student, $course);
        $this->enroll($pendingStudent, $course, 'pending');

        // --- Weekly class schedules ---
        $created = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/schedules', [
            'day_of_week' => 2,
            'starts_at' => '08:00',
            'ends_at' => '09:30',
            'room' => 'Lab 1',
            'building' => 'Science Block',
            'mode' => 'hybrid',
            'notes' => 'Bring laptop',
        ]);
        $created->assertCreated()
            ->assertJsonPath('message', 'Class schedule created successfully.')
            ->assertJsonPath('data.courseId', $course->public_id)
            ->assertJsonPath('data.dayOfWeek', 2)
            ->assertJsonPath('data.startsAt', '08:00')
            ->assertJsonPath('data.endsAt', '09:30')
            ->assertJsonPath('data.room', 'Lab 1')
            ->assertJsonPath('data.mode', 'hybrid')
            ->assertJsonPath('data.semester.id', $hierarchy['semester1']->public_id);

        $scheduleId = $created->json('data.id');

        $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/schedules', [
            'day_of_week' => 8,
            'starts_at' => '08:00',
            'ends_at' => '09:00',
        ])->assertUnprocessable();
        $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/schedules', [
            'day_of_week' => 2,
            'starts_at' => '10:00',
            'ends_at' => '09:00',
        ])->assertUnprocessable();
        $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/schedules', [
            'day_of_week' => 2,
            'starts_at' => '10:00',
            'ends_at' => '11:00',
            'mode' => 'telepathy',
        ])->assertUnprocessable();

        // A second schedule on Thursday.
        $second = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/schedules', [
            'day_of_week' => 4,
            'starts_at' => '10:00',
            'ends_at' => '11:00',
            'room' => 'Room 7',
            'mode' => 'on_campus',
        ])->assertCreated();
        $secondScheduleId = $second->json('data.id');

        // Other instructors cannot read, create, update or delete schedules for this course.
        $this->withUser($otherInstructor)->getJson('/api/v1/instructor/courses/'.$course->public_id.'/schedules')
            ->assertForbidden();
        $this->withUser($otherInstructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/schedules', [
            'day_of_week' => 1,
            'starts_at' => '08:00',
            'ends_at' => '09:00',
        ])->assertForbidden();
        $this->withUser($otherInstructor)->patchJson('/api/v1/instructor/schedules/'.$scheduleId, [
            'room' => 'Hijacked',
        ])->assertForbidden();
        $this->withUser($otherInstructor)->deleteJson('/api/v1/instructor/schedules/'.$scheduleId)
            ->assertForbidden();

        // Updating cannot invert the combined start/end window.
        $this->withUser($instructor)->patchJson('/api/v1/instructor/schedules/'.$scheduleId, [
            'ends_at' => '07:00',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'The end time must be after the start time.');

        $updated = $this->withUser($instructor)->patchJson('/api/v1/instructor/schedules/'.$scheduleId, [
            'starts_at' => '09:00',
            'ends_at' => '10:15',
            'room' => 'Room 12',
            'mode' => 'online',
        ]);
        $updated->assertOk()
            ->assertJsonPath('data.startsAt', '09:00')
            ->assertJsonPath('data.endsAt', '10:15')
            ->assertJsonPath('data.room', 'Room 12')
            ->assertJsonPath('data.mode', 'online')
            ->assertJsonPath('data.dayOfWeek', 2);

        // Student timetable is built from approved enrollments only.
        $timetable = $this->withUser($student)->getJson('/api/v1/student/academics/timetable');
        $timetable->assertOk()
            ->assertJsonPath('data.hasSchedule', true)
            ->assertJsonPath('data.scheduledCourses', 1)
            ->assertJsonCount(7, 'data.days')
            ->assertJsonPath('data.days.1.dayOfWeek', 2)
            ->assertJsonPath('data.days.1.label', 'Tuesday')
            ->assertJsonPath('data.days.1.classes.0.id', $scheduleId)
            ->assertJsonPath('data.days.1.classes.0.room', 'Room 12')
            ->assertJsonPath('data.days.3.label', 'Thursday')
            ->assertJsonPath('data.days.3.classes.0.id', $secondScheduleId)
            ->assertJsonCount(2, 'data.upcomingClasses')
            ->assertJsonPath('data.upcomingClasses.0.date', '2026-03-10')
            ->assertJsonPath('data.upcomingClasses.0.courseCode', 'CS201')
            ->assertJsonPath('data.upcomingClasses.1.date', '2026-03-12');

        $this->withUser($pendingStudent)->getJson('/api/v1/student/academics/timetable')
            ->assertOk()
            ->assertJsonPath('data.hasSchedule', false)
            ->assertJsonPath('data.scheduledCourses', 0)
            ->assertJsonCount(0, 'data.upcomingClasses');

        $this->withUser($instructor)->getJson('/api/v1/instructor/courses/'.$course->public_id.'/schedules')
            ->assertOk()
            ->assertJsonCount(2, 'data.items');

        // --- Announcements ---
        $pinned = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/announcements', [
            'title' => 'Midterm Room Change',
            'body' => 'The midterm moves to Hall B.',
            'is_pinned' => true,
        ]);
        $pinned->assertCreated()
            ->assertJsonPath('message', 'Announcement created successfully.')
            ->assertJsonPath('data.title', 'Midterm Room Change')
            ->assertJsonPath('data.isPinned', true)
            ->assertJsonPath('data.courseId', $course->public_id);
        $announcementId = $pinned->json('data.id');

        // Future announcement remains hidden from students until published_at passes.
        $future = $this->withUser($instructor)->postJson('/api/v1/instructor/courses/'.$course->public_id.'/announcements', [
            'title' => 'Next Week Preview',
            'body' => 'Scheduled for later.',
            'published_at' => '2026-03-20 09:00:00',
        ])->assertCreated();
        $futureId = $future->json('data.id');

        $otherAnnouncement = $this->withUser($otherInstructor)->postJson('/api/v1/instructor/courses/'.$otherCourse->public_id.'/announcements', [
            'title' => 'Other Course News',
            'body' => 'Not for this cohort.',
        ])->assertCreated();
        $otherAnnouncementId = $otherAnnouncement->json('data.id');

        // Global institutional announcement (visible) and an instructors-only one (hidden from students).
        Announcement::query()->create([
            'course_id' => null,
            'institution_id' => $hierarchy['institution']->id,
            'author_id' => $instructor->id,
            'title' => 'Library Hours Extended',
            'body' => 'The library is open until midnight.',
            'audience' => 'all',
            'is_pinned' => false,
            'published_at' => '2026-03-10 05:00:00',
        ]);
        Announcement::query()->create([
            'course_id' => null,
            'institution_id' => $hierarchy['institution']->id,
            'author_id' => $instructor->id,
            'title' => 'Staff Meeting',
            'body' => 'Internal instructors only.',
            'audience' => 'instructors',
            'is_pinned' => false,
            'published_at' => '2026-03-10 05:00:00',
        ]);

        // Other instructors cannot modify another instructor's course announcement.
        $this->withUser($otherInstructor)->patchJson('/api/v1/instructor/announcements/'.$announcementId, [
            'title' => 'Hijacked',
        ])->assertForbidden();
        $this->withUser($otherInstructor)->deleteJson('/api/v1/instructor/announcements/'.$announcementId)
            ->assertForbidden();

        $studentAnnouncements = $this->withUser($student)->getJson('/api/v1/student/academics/announcements');
        $studentAnnouncements->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $announcementId)
            ->assertJsonPath('data.items.0.isPinned', true)
            ->assertJsonPath('data.items.0.course.id', $course->public_id)
            ->assertJsonPath('data.items.0.author.name', $instructor->name)
            ->assertJsonPath('data.items.1.title', 'Library Hours Extended')
            ->assertJsonPath('data.items.1.course', null);

        $pendingAnnouncements = $this->withUser($pendingStudent)->getJson('/api/v1/student/academics/announcements');
        $pendingAnnouncements->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', 'Library Hours Extended');

        // Owner updates: publish the future announcement earlier and unpin the first.
        $this->withUser($instructor)->patchJson('/api/v1/instructor/announcements/'.$futureId, [
            'published_at' => '2026-03-10 07:00:00',
        ])->assertOk()
            ->assertJsonPath('data.publishedAt', '2026-03-10T07:00:00.000000Z');
        $this->withUser($instructor)->patchJson('/api/v1/instructor/announcements/'.$announcementId, [
            'title' => 'Midterm Room Change (Updated)',
            'is_pinned' => false,
        ])->assertOk()
            ->assertJsonPath('data.title', 'Midterm Room Change (Updated)')
            ->assertJsonPath('data.isPinned', false);

        $this->withUser($student)->getJson('/api/v1/student/academics/announcements')
            ->assertOk()
            ->assertJsonCount(3, 'data.items');

        // Instructor announcement listing is scoped to own courses/author, and delete is owner-only.
        $this->withUser($instructor)->getJson('/api/v1/instructor/announcements')
            ->assertOk();
        $this->withUser($instructor)->deleteJson('/api/v1/instructor/announcements/'.$announcementId)
            ->assertOk();
        $this->assertDatabaseMissing('announcements', ['public_id' => $announcementId]);
        $this->assertDatabaseHas('announcements', ['public_id' => $otherAnnouncementId]);

        // Schedule can be deleted by the owning instructor.
        $this->withUser($instructor)->deleteJson('/api/v1/instructor/schedules/'.$secondScheduleId)
            ->assertOk();
        $this->assertDatabaseMissing('class_schedules', ['public_id' => $secondScheduleId]);

        // --- Lesson prerequisites ---
        $module = CourseModule::factory()->for($course)->create([
            'title' => 'Foundations',
            'position' => 1,
        ]);
        $foreignModule = CourseModule::factory()->for($otherCourse)->create([
            'title' => 'Foreign Module',
            'position' => 1,
        ]);
        $lessonA = Lesson::factory()->for($module, 'module')->create(['title' => 'Arrays', 'position' => 1]);
        $lessonB = Lesson::factory()->for($module, 'module')->create(['title' => 'Linked Lists', 'position' => 2]);
        $lessonC = Lesson::factory()->for($module, 'module')->create(['title' => 'Trees', 'position' => 3]);
        $foreignLesson = Lesson::factory()->for($foreignModule, 'module')->create(['title' => 'Processes', 'position' => 1]);

        $this->withUser($instructor)->getJson('/api/v1/instructor/lessons/'.$lessonB->public_id.'/prerequisites')
            ->assertOk()
            ->assertJsonPath('data.lessonId', $lessonB->public_id)
            ->assertJsonCount(0, 'data.prerequisites');

        // B requires A and C.
        $this->withUser($instructor)->putJson('/api/v1/instructor/lessons/'.$lessonB->public_id.'/prerequisites', [
            'prerequisite_ids' => [$lessonA->public_id, $lessonC->public_id],
        ])->assertOk()
            ->assertJsonCount(2, 'data.prerequisites')
            ->assertJsonPath('data.prerequisites.0.id', $lessonA->public_id)
            ->assertJsonPath('data.prerequisites.1.id', $lessonC->public_id);
        $this->assertDatabaseCount('lesson_prerequisites', 2);

        // Self-reference is rejected.
        $this->withUser($instructor)->putJson('/api/v1/instructor/lessons/'.$lessonA->public_id.'/prerequisites', [
            'prerequisite_ids' => [$lessonA->public_id],
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'A lesson cannot be its own prerequisite.');

        // Foreign-course lessons are rejected.
        $this->withUser($instructor)->putJson('/api/v1/instructor/lessons/'.$lessonA->public_id.'/prerequisites', [
            'prerequisite_ids' => [$foreignLesson->public_id],
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Every prerequisite must be a lesson in the same course.');

        // Duplicate prerequisite IDs fail validation.
        $this->withUser($instructor)->putJson('/api/v1/instructor/lessons/'.$lessonA->public_id.'/prerequisites', [
            'prerequisite_ids' => [$lessonC->public_id, $lessonC->public_id],
        ])->assertUnprocessable();

        // Creating a cycle B -> C -> B is rejected.
        $this->withUser($instructor)->putJson('/api/v1/instructor/lessons/'.$lessonC->public_id.'/prerequisites', [
            'prerequisite_ids' => [$lessonB->public_id],
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'This prerequisite would create a circular learning path.');
        $this->assertDatabaseMissing('lesson_prerequisites', [
            'lesson_id' => $lessonC->id,
            'prerequisite_lesson_id' => $lessonB->id,
        ]);
        $this->assertDatabaseCount('lesson_prerequisites', 2);

        // Other instructors cannot view or modify lesson prerequisites.
        $this->withUser($otherInstructor)->getJson('/api/v1/instructor/lessons/'.$lessonB->public_id.'/prerequisites')
            ->assertForbidden();
        $this->withUser($otherInstructor)->putJson('/api/v1/instructor/lessons/'.$lessonB->public_id.'/prerequisites', [
            'prerequisite_ids' => [],
        ])->assertForbidden();
        $this->assertDatabaseCount('lesson_prerequisites', 2);

        // Owner can clear prerequisites.
        $this->withUser($instructor)->putJson('/api/v1/instructor/lessons/'.$lessonB->public_id.'/prerequisites', [
            'prerequisite_ids' => [],
        ])->assertOk()
            ->assertJsonCount(0, 'data.prerequisites');
        $this->assertDatabaseCount('lesson_prerequisites', 0);
    }

    public function test_student_academic_workspace_and_calendar_aggregation(): void
    {
        $hierarchy = $this->seedHierarchy();
        $instructor = User::factory()->instructor()->create();
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();
        $pendingStudent = User::factory()->student()->create();

        $courseA = $this->courseFor($instructor, [
            'title' => 'Algorithms',
            'course_code' => 'CS301',
            'credit_units' => 4,
            'faculty_id' => $hierarchy['faculty']->id,
            'department_id' => $hierarchy['department']->id,
            'program_id' => $hierarchy['program']->id,
            'semester_id' => $hierarchy['semester1']->id,
        ]);
        $courseB = $this->courseFor($instructor, [
            'title' => 'Databases',
            'course_code' => 'CS302',
            'credit_units' => 2,
            'faculty_id' => $hierarchy['faculty']->id,
            'department_id' => $hierarchy['department']->id,
            'program_id' => $hierarchy['program']->id,
            'semester_id' => $hierarchy['semester2']->id,
        ]);
        $courseC = $this->courseFor($instructor, [
            'title' => 'Networks',
            'course_code' => 'CS303',
            'credit_units' => 3,
            'faculty_id' => $hierarchy['faculty']->id,
            'department_id' => $hierarchy['department']->id,
            'program_id' => $hierarchy['program']->id,
            'semester_id' => $hierarchy['semester1']->id,
        ]);

        $this->enroll($student, $courseA);
        $this->enroll($student, $courseB, 'approved', ['status' => 'completed', 'completed_at' => now()->subDays(2)]);
        $this->enroll($student, $courseC, 'pending');

        // Workspace groups approved enrollments by semester with real credit totals.
        $workspace = $this->withUser($student)->getJson('/api/v1/student/academics/workspace');
        $workspace->assertOk()
            ->assertJsonPath('data.student.id', $student->public_id)
            ->assertJsonPath('data.currentSession.name', '2026/2027')
            ->assertJsonPath('data.currentSemester.name', 'First Semester')
            ->assertJsonPath('data.summary.courses', 2)
            ->assertJsonPath('data.summary.terms', 2)
            ->assertJsonPath('data.summary.totalCredits', 6)
            ->assertJsonPath('data.summary.completedCourses', 1)
            ->assertJsonCount(2, 'data.terms')
            ->assertJsonPath('data.terms.0.semesterName', 'Second Semester')
            ->assertJsonPath('data.terms.0.coursesCount', 1)
            ->assertJsonPath('data.terms.0.creditUnits', 2)
            ->assertJsonPath('data.terms.0.isCurrent', false)
            ->assertJsonPath('data.terms.0.courses.0.course.title', 'Databases')
            ->assertJsonPath('data.terms.0.courses.0.status', 'completed')
            ->assertJsonPath('data.terms.1.semesterName', 'First Semester')
            ->assertJsonPath('data.terms.1.coursesCount', 1)
            ->assertJsonPath('data.terms.1.creditUnits', 4)
            ->assertJsonPath('data.terms.1.isCurrent', true)
            ->assertJsonPath('data.terms.1.courses.0.course.title', 'Algorithms')
            ->assertJsonPath('data.terms.1.courses.0.course.program', 'BSc Computer Science')
            ->assertJsonPath('data.terms.1.courses.0.course.faculty', 'Faculty of Computing');

        // Pending enrollment does not appear in the workspace.
        $this->withUser($pendingStudent)->getJson('/api/v1/student/academics/workspace')
            ->assertOk()
            ->assertJsonPath('data.summary.courses', 0)
            ->assertJsonPath('data.summary.terms', 0)
            ->assertJsonCount(0, 'data.terms');

        // Other roles cannot access the student workspace.
        $this->withUser($instructor)->getJson('/api/v1/student/academics/workspace')
            ->assertForbidden();

        // --- Student calendar feed: admin events + own course deadlines + assessments ---
        $eventUrl = '/api/v1/admin/calendar-events';
        $holiday = $this->withUser($admin)->postJson($eventUrl, [
            'title' => 'Spring Break',
            'type' => 'holiday',
            'starts_at' => '2026-03-15 00:00:00',
            'ends_at' => '2026-03-20 23:59:00',
            'all_day' => true,
            'audience' => 'all',
            'is_published' => true,
        ])->assertCreated();

        $this->withUser($admin)->postJson($eventUrl, [
            'title' => 'CS301 Lab Session',
            'type' => 'lecture',
            'starts_at' => '2026-03-12 10:00:00',
            'ends_at' => '2026-03-12 12:00:00',
            'audience' => 'students',
            'course_id' => $courseA->public_id,
            'semester_id' => $hierarchy['semester1']->public_id,
            'academic_session_id' => $hierarchy['session']->public_id,
            'is_published' => true,
        ])->assertCreated();

        // Hidden from students: draft, instructors-only, unrelated course, out-of-range.
        $this->withUser($admin)->postJson($eventUrl, [
            'title' => 'Draft Event',
            'starts_at' => '2026-03-14 10:00:00',
            'is_published' => false,
        ])->assertCreated();
        $this->withUser($admin)->postJson($eventUrl, [
            'title' => 'Instructor Meeting',
            'starts_at' => '2026-03-14 11:00:00',
            'audience' => 'instructors',
            'is_published' => true,
        ])->assertCreated();
        $this->withUser($admin)->postJson($eventUrl, [
            'title' => 'Networks Lab',
            'starts_at' => '2026-03-13 10:00:00',
            'course_id' => $courseC->public_id,
            'is_published' => true,
        ])->assertCreated();
        $this->withUser($admin)->postJson($eventUrl, [
            'title' => 'April Open Day',
            'starts_at' => '2026-04-05 10:00:00',
            'is_published' => true,
        ])->assertCreated();

        // Published assignment for the approved course is due in range; draft and other-course assignments are hidden.
        Assignment::query()->create([
            'course_id' => $courseA->id,
            'created_by' => $instructor->id,
            'title' => 'Graph Analysis',
            'instructions' => 'Submit your complexity report.',
            'due_at' => '2026-03-18 23:59:00',
            'max_score' => 100,
            'allow_late' => false,
            'late_penalty_percent' => 0,
            'is_published' => true,
        ]);
        Assignment::query()->create([
            'course_id' => $courseA->id,
            'created_by' => $instructor->id,
            'title' => 'Draft Homework',
            'due_at' => '2026-03-19 23:59:00',
            'max_score' => 100,
            'is_published' => false,
        ]);
        Assignment::query()->create([
            'course_id' => $courseC->id,
            'created_by' => $instructor->id,
            'title' => 'Networks Homework',
            'due_at' => '2026-03-20 23:59:00',
            'max_score' => 100,
            'is_published' => true,
        ]);

        // Published exam in range and draft exam outside visibility.
        Assessment::query()->create([
            'course_id' => $courseA->id,
            'created_by' => $instructor->id,
            'title' => 'Algorithms Midterm',
            'type' => 'exam',
            'starts_at' => '2026-03-22 09:00:00',
            'ends_at' => '2026-03-22 11:00:00',
            'status' => 'published',
        ]);
        Assessment::query()->create([
            'course_id' => $courseA->id,
            'created_by' => $instructor->id,
            'title' => 'Draft Exam',
            'type' => 'exam',
            'starts_at' => '2026-03-23 09:00:00',
            'status' => 'draft',
        ]);

        $calendar = $this->withUser($student)->getJson('/api/v1/student/academics/calendar?from=2026-03-11&to=2026-03-31');
        $calendar->assertOk()
            ->assertJsonPath('data.range.from', '2026-03-11')
            ->assertJsonPath('data.range.to', '2026-03-31')
            ->assertJsonCount(4, 'data.events')
            ->assertJsonPath('data.events.0.title', 'CS301 Lab Session')
            ->assertJsonPath('data.events.0.source', 'calendar')
            ->assertJsonPath('data.events.1.title', 'Spring Break')
            ->assertJsonPath('data.events.2.title', 'Due: Graph Analysis')
            ->assertJsonPath('data.events.2.source', 'assignment')
            ->assertJsonPath('data.events.2.type', 'deadline')
            ->assertJsonPath('data.events.2.courseId', $courseA->public_id)
            ->assertJsonPath('data.events.3.title', 'Exam: Algorithms Midterm')
            ->assertJsonPath('data.events.3.source', 'assessment')
            ->assertJsonPath('data.events.3.type', 'exam');

        // Pending student sees only global published events (Spring Break), no course items.
        $pendingCalendar = $this->withUser($pendingStudent)->getJson('/api/v1/student/academics/calendar?from=2026-03-01&to=2026-03-31');
        $pendingCalendar->assertOk()
            ->assertJsonCount(1, 'data.events')
            ->assertJsonPath('data.events.0.title', 'Spring Break');

        // Invalid calendar range fails validation.
        $this->withUser($student)->getJson('/api/v1/student/academics/calendar?from=not-a-date')
            ->assertUnprocessable();

        // Admin calendar event validation rejects end-before-start and unknown references.
        $this->withUser($admin)->postJson($eventUrl, [
            'title' => 'Bad Window',
            'starts_at' => '2026-03-15 10:00:00',
            'ends_at' => '2026-03-15 09:00:00',
        ])->assertUnprocessable();
        $this->withUser($admin)->postJson($eventUrl, [
            'title' => 'Ghost Course',
            'starts_at' => '2026-03-15 10:00:00',
            'course_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'The selected reference does not exist.');

        // Events can be updated by admin and deleted.
        $eventId = $holiday->json('data.id');
        $this->withUser($admin)->patchJson($eventUrl.'/'.$eventId, [
            'title' => 'Spring Break (Extended)',
            'ends_at' => '2026-03-21 23:59:00',
        ])->assertOk()
            ->assertJsonPath('data.title', 'Spring Break (Extended)')
            ->assertJsonPath('data.endsAt', '2026-03-21T23:59:00.000000Z');
        $this->withUser($admin)->deleteJson($eventUrl.'/'.$eventId)
            ->assertOk();
        $this->assertDatabaseMissing('academic_calendar_events', ['public_id' => $eventId]);

        // Events are queryable with filters and pagination metadata.
        $this->withUser($admin)->getJson($eventUrl.'?type=lecture&audience=students&is_published=true')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', 'CS301 Lab Session')
            ->assertJsonPath('data.pagination.total', 1);
        $this->withUser($admin)->getJson($eventUrl.'?search=Networks')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', 'Networks Lab');
    }
}
