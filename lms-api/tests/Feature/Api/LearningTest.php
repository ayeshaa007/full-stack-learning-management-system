<?php

namespace Tests\Feature\Api;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LearningTest extends TestCase
{
    use RefreshDatabase;

    private function withUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test-token')->plainTextToken);
    }

    /**
     * @return array{0: Course, 1: CourseModule, 2: list<Lesson>}
     */
    private function publishedCourseWithLessons(User $instructor, int $lessonCount = 3): array
    {
        $course = Course::factory()->published()->free()->for($instructor, 'instructor')->create([
            'title' => 'Learning Course',
        ]);
        $module = CourseModule::factory()->for($course)->create([
            'title' => 'Module One',
            'position' => 0,
        ]);

        $lessons = [];
        for ($i = 0; $i < $lessonCount; $i++) {
            $lessons[] = Lesson::factory()->for($module, 'module')->create([
                'title' => 'Lesson '.($i + 1),
                'position' => $i,
            ]);
        }

        return [$course, $module, $lessons];
    }

    public function test_enrolled_student_can_access_content_and_progress_for_a_published_course(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        $outsider = User::factory()->student()->create();
        [$course, $module, $lessons] = $this->publishedCourseWithLessons($instructor, 2);

        $secondModule = CourseModule::factory()->for($course)->create(['title' => 'Module Two', 'position' => 1]);
        $article = Lesson::factory()->article()->for($secondModule, 'module')->create([
            'title' => 'Article Lesson',
            'position' => 0,
        ]);

        $enrollment = Enrollment::factory()->for($student, 'user')->for($course, 'course')->create();

        $content = $this->withUser($student)->getJson('/api/v1/student/courses/'.$course->public_id.'/content');

        $content->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Course content retrieved successfully.')
            ->assertJsonPath('data.course.id', $course->public_id)
            ->assertJsonPath('data.course.modules.0.title', 'Module One')
            ->assertJsonPath('data.course.modules.1.title', 'Module Two')
            ->assertJsonPath('data.course.modules.0.lessons.0.id', $lessons[0]->public_id)
            ->assertJsonPath('data.course.modules.1.lessons.0.id', $article->public_id)
            ->assertJsonPath('data.enrollment.id', $enrollment->public_id)
            ->assertJsonPath('data.progress.completedLessons', 0)
            ->assertJsonPath('data.progress.totalLessons', 3)
            ->assertJsonPath('data.progress.totalModules', 2)
            ->assertJsonPath('data.progress.progressPercent', 0)
            ->assertJsonPath('data.progress.status', 'active')
            ->assertJsonPath('data.progress.completedLessonIds', []);

        // Other students and non-student roles cannot access content.
        $this->withUser($outsider)->getJson('/api/v1/student/courses/'.$course->public_id.'/content')
            ->assertStatus(403);
        $this->withUser($outsider)->getJson('/api/v1/student/courses/'.$course->public_id.'/progress')
            ->assertStatus(403);
        $this->withUser($instructor)->getJson('/api/v1/student/courses/'.$course->public_id.'/content')
            ->assertStatus(403);

        $progress = $this->withUser($student)->getJson('/api/v1/student/courses/'.$course->public_id.'/progress');
        $progress->assertOk()
            ->assertJsonPath('data.courseId', $course->public_id)
            ->assertJsonPath('data.completedLessons', 0)
            ->assertJsonPath('data.totalLessons', 3)
            ->assertJsonPath('data.progressPercent', 0);
    }

    public function test_completion_is_idempotent_and_progress_is_calculated_server_side(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        [$course, $module, $lessons] = $this->publishedCourseWithLessons($instructor, 3);
        $enrollment = Enrollment::factory()->for($student, 'user')->for($course, 'course')->create();

        $first = $this->withUser($student)->postJson('/api/v1/student/lessons/'.$lessons[0]->public_id.'/complete', [
            'progressPercent' => 100,
            'completedLessons' => 3,
            'lesson_id' => $lessons[1]->public_id,
            'enrollment_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        ]);

        $first->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Lesson marked as complete.')
            ->assertJsonPath('data.lessonId', $lessons[0]->public_id)
            ->assertJsonPath('data.completed', true)
            ->assertJsonPath('data.progress.completedLessons', 1)
            ->assertJsonPath('data.progress.totalLessons', 3)
            ->assertJsonPath('data.progress.progressPercent', 33)
            ->assertJsonPath('data.progress.status', 'active')
            ->assertJsonPath('data.progress.completedLessonIds', [$lessons[0]->public_id]);

        $completedAt = $first->json('data.completedAt');
        $this->assertNotNull($completedAt);
        $this->assertDatabaseCount('lesson_completions', 1);
        $this->assertDatabaseHas('lesson_completions', [
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $lessons[0]->id,
        ]);

        // Repeating completion is idempotent and keeps the original timestamp.
        $second = $this->withUser($student)->postJson('/api/v1/student/lessons/'.$lessons[0]->public_id.'/complete');
        $second->assertOk()
            ->assertJsonPath('data.completedAt', $completedAt)
            ->assertJsonPath('data.progress.completedLessons', 1);
        $this->assertDatabaseCount('lesson_completions', 1);

        $this->withUser($student)->postJson('/api/v1/student/lessons/'.$lessons[1]->public_id.'/complete')
            ->assertOk()
            ->assertJsonPath('data.progress.completedLessons', 2)
            ->assertJsonPath('data.progress.progressPercent', 67)
            ->assertJsonPath('data.progress.status', 'active');

        $this->withUser($student)->postJson('/api/v1/student/lessons/'.$lessons[2]->public_id.'/complete')
            ->assertOk()
            ->assertJsonPath('data.progress.completedLessons', 3)
            ->assertJsonPath('data.progress.progressPercent', 100)
            ->assertJsonPath('data.progress.status', 'completed');

        $this->assertDatabaseHas('enrollments', [
            'id' => $enrollment->id,
            'status' => 'completed',
        ]);
        $this->assertNotNull($enrollment->fresh()->completed_at);

        $content = $this->withUser($student)->getJson('/api/v1/student/courses/'.$course->public_id.'/content');
        $content->assertOk()
            ->assertJsonPath('data.progress.completedLessons', 3)
            ->assertJsonPath('data.progress.progressPercent', 100)
            ->assertJsonPath('data.enrollment.status', 'completed');

        // Removing completion is idempotent and reopens the enrollment.
        $this->withUser($student)->deleteJson('/api/v1/student/lessons/'.$lessons[2]->public_id.'/complete')
            ->assertOk()
            ->assertJsonPath('data.completed', false)
            ->assertJsonPath('data.progress.completedLessons', 2)
            ->assertJsonPath('data.progress.progressPercent', 67)
            ->assertJsonPath('data.progress.status', 'active');
        $this->withUser($student)->deleteJson('/api/v1/student/lessons/'.$lessons[2]->public_id.'/complete')
            ->assertOk()
            ->assertJsonPath('data.progress.completedLessons', 2);
        $this->assertDatabaseCount('lesson_completions', 2);
        $this->assertDatabaseHas('enrollments', [
            'id' => $enrollment->id,
            'status' => 'active',
            'completed_at' => null,
        ]);

        // Progress endpoint reflects the same server-side calculation.
        $this->withUser($student)->getJson('/api/v1/student/courses/'.$course->public_id.'/progress')
            ->assertOk()
            ->assertJsonPath('data.completedLessons', 2)
            ->assertJsonPath('data.totalLessons', 3)
            ->assertJsonPath('data.progressPercent', 67)
            ->assertJsonPath('data.completedLessonIds', [$lessons[0]->public_id, $lessons[1]->public_id]);
    }

    public function test_draft_courses_lessons_and_other_courses_are_not_accessible(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();

        $draftCourse = Course::factory()->draft()->free()->for($instructor, 'instructor')->create();
        $draftModule = CourseModule::factory()->for($draftCourse)->create();
        $draftLesson = Lesson::factory()->for($draftModule, 'module')->create();
        $draftEnrollment = Enrollment::factory()->for($student, 'user')->for($draftCourse, 'course')->create();

        $this->withUser($student)->getJson('/api/v1/student/courses/'.$draftCourse->public_id.'/content')
            ->assertStatus(404);
        $this->withUser($student)->getJson('/api/v1/student/courses/'.$draftCourse->public_id.'/progress')
            ->assertStatus(404);
        $this->withUser($student)->postJson('/api/v1/student/lessons/'.$draftLesson->public_id.'/complete')
            ->assertStatus(404);
        $this->withUser($student)->deleteJson('/api/v1/student/lessons/'.$draftLesson->public_id.'/complete')
            ->assertStatus(404);
        $this->assertDatabaseCount('lesson_completions', 0);

        [$publishedCourse, $publishedModule, $publishedLessons] = $this->publishedCourseWithLessons($instructor, 1);

        // Not enrolled in the published course yet.
        $this->withUser($student)->getJson('/api/v1/student/courses/'.$publishedCourse->public_id.'/content')
            ->assertStatus(403);
        $this->withUser($student)->postJson('/api/v1/student/lessons/'.$publishedLessons[0]->public_id.'/complete')
            ->assertStatus(403);
        $this->assertDatabaseCount('lesson_completions', 0);

        // Unknown lesson ids return 404.
        $this->withUser($student)->postJson('/api/v1/student/lessons/01ARZ3NDEKTSV4RRFFQ69G5FAV/complete')
            ->assertStatus(404);

        // Enrolling in one course never authorizes completing a lesson in another course.
        Enrollment::factory()->for($student, 'user')->for($publishedCourse, 'course')->create();
        [$otherCourse] = $this->publishedCourseWithLessons(User::factory()->instructor()->create(), 1);
        $otherLesson = $otherCourse->modules()->firstOrFail()->lessons()->firstOrFail();
        $this->withUser($student)->postJson('/api/v1/student/lessons/'.$otherLesson->public_id.'/complete')
            ->assertStatus(403);
        $this->assertDatabaseCount('lesson_completions', 0);

        // An enrollment record never bypasses draft visibility.
        $this->assertDatabaseHas('enrollments', ['id' => $draftEnrollment->id]);
        $this->withUser($student)->getJson('/api/v1/student/courses/'.$publishedCourse->public_id.'/content')
            ->assertOk();
    }

    public function test_completion_output_only_tracks_lessons_belonging_to_the_enrollment_course(): void
    {
        $instructor = User::factory()->instructor()->create();
        $student = User::factory()->student()->create();
        [$course, $module, $lessons] = $this->publishedCourseWithLessons($instructor, 1);
        [$otherCourse, $otherModule, $otherLessons] = $this->publishedCourseWithLessons(
            User::factory()->instructor()->create(),
            1
        );

        $enrollment = Enrollment::factory()->for($student, 'user')->for($course, 'course')->create();
        Enrollment::factory()->for($student, 'user')->for($otherCourse, 'course')->create();

        // A stray completion row for a lesson from another course must not
        // affect this enrollment's progress.
        LessonCompletion::factory()->create([
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $otherLessons[0]->id,
        ]);

        $this->withUser($student)->getJson('/api/v1/student/courses/'.$course->public_id.'/progress')
            ->assertOk()
            ->assertJsonPath('data.totalLessons', 1)
            ->assertJsonPath('data.completedLessons', 0)
            ->assertJsonPath('data.progressPercent', 0);

        // Completing the correct lesson works normally.
        $this->withUser($student)->postJson('/api/v1/student/lessons/'.$lessons[0]->public_id.'/complete')
            ->assertOk()
            ->assertJsonPath('data.progress.progressPercent', 100)
            ->assertJsonPath('data.progress.status', 'completed');

        $this->assertDatabaseCount('lesson_completions', 2);
        $this->assertDatabaseHas('lessons', ['id' => $module->lessons()->firstOrFail()->id]);
        $this->assertDatabaseHas('course_modules', ['id' => $otherModule->id]);
    }
}
