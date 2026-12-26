<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CourseResource;
use App\Http\Resources\EnrollmentResource;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Services\LearningService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LearningController extends Controller
{
    public function content(Request $request, Course $course, LearningService $learningService): JsonResponse
    {
        if (! $course->isPublished()) {
            abort(404);
        }

        Gate::authorize('learn', $course);

        $enrollment = $this->enrollmentFor((int) $request->user()->id, (int) $course->id);
        $learningService->recordAccess($enrollment);

        $enrollment->load(['course.category', 'course.instructor', 'course.faculty', 'course.department', 'course.program', 'course.semester.academicSession']);
        $course->load(['category', 'instructor', 'faculty', 'department', 'program', 'semester.academicSession', 'modules.lessons']);
        $progress = $learningService->progressFor($enrollment);

        return ApiResponse::success([
            'course' => new CourseResource($course, includeLessonContent: true),
            'enrollment' => new EnrollmentResource($enrollment, $progress),
            'progress' => $progress,
        ], 'Course content retrieved successfully.');
    }

    public function progress(Request $request, Course $course, LearningService $learningService): JsonResponse
    {
        if (! $course->isPublished()) {
            abort(404);
        }

        Gate::authorize('learn', $course);

        $enrollment = $this->enrollmentFor((int) $request->user()->id, (int) $course->id);
        $progress = $learningService->progressFor($enrollment);

        return ApiResponse::success(
            array_merge(['courseId' => $course->public_id], $progress),
            'Course progress retrieved successfully.'
        );
    }

    public function complete(Request $request, Lesson $lesson, LearningService $learningService): JsonResponse
    {
        $course = $this->publishedCourseForLesson($lesson);
        Gate::authorize('learn', $course);

        $enrollment = $this->enrollmentFor((int) $request->user()->id, (int) $course->id);
        $result = $learningService->completeLesson($enrollment, $lesson);
        $completion = $result['completion'];

        return ApiResponse::success([
            'id' => $completion->public_id,
            'lessonId' => $lesson->public_id,
            'completed' => true,
            'completedAt' => $completion->completed_at?->toISOString(),
            'progress' => $result['progress'],
        ], 'Lesson marked as complete.');
    }

    public function uncomplete(Request $request, Lesson $lesson, LearningService $learningService): JsonResponse
    {
        $course = $this->publishedCourseForLesson($lesson);
        Gate::authorize('learn', $course);

        $enrollment = $this->enrollmentFor((int) $request->user()->id, (int) $course->id);
        $result = $learningService->uncompleteLesson($enrollment, $lesson);

        return ApiResponse::success([
            'id' => null,
            'lessonId' => $lesson->public_id,
            'completed' => false,
            'completedAt' => null,
            'progress' => $result['progress'],
        ], 'Lesson marked as incomplete.');
    }

    private function publishedCourseForLesson(Lesson $lesson): Course
    {
        $lesson->loadMissing('module.course');
        $course = $lesson->module?->course;

        if ($course === null || ! $course->isPublished()) {
            abort(404);
        }

        return $course;
    }

    private function enrollmentFor(int $userId, int $courseId): Enrollment
    {
        $enrollment = Enrollment::query()
            ->where('user_id', $userId)
            ->where('course_id', $courseId)
            ->approved()
            ->first();

        if ($enrollment === null) {
            abort(403);
        }

        return $enrollment;
    }
}
