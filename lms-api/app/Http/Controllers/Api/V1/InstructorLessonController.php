<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\ReorderLessonsRequest;
use App\Http\Requests\Instructor\StoreLessonRequest;
use App\Http\Requests\Instructor\UpdateLessonRequest;
use App\Http\Resources\LessonResource;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Services\CourseService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class InstructorLessonController extends Controller
{
    public function store(StoreLessonRequest $request, Course $course, CourseModule $module, CourseService $courseService): JsonResponse
    {
        $this->ensureModuleBelongsToCourse($course, $module);

        $lesson = $courseService->createLesson($module, $request->validated());

        return ApiResponse::success(
            new LessonResource($lesson, includeContent: true),
            'Lesson created successfully.',
            201
        );
    }

    public function update(UpdateLessonRequest $request, Course $course, CourseModule $module, Lesson $lesson, CourseService $courseService): JsonResponse
    {
        $this->ensureModuleBelongsToCourse($course, $module);
        $this->ensureLessonBelongsToModule($module, $lesson);

        $lesson = $courseService->updateLesson($lesson, $request->validated());

        return ApiResponse::success(
            new LessonResource($lesson, includeContent: true),
            'Lesson updated successfully.'
        );
    }

    public function destroy(Course $course, CourseModule $module, Lesson $lesson, CourseService $courseService): JsonResponse
    {
        $this->ensureModuleBelongsToCourse($course, $module);
        $this->ensureLessonBelongsToModule($module, $lesson);
        Gate::authorize('delete', $lesson);

        $courseService->deleteLesson($lesson);

        return ApiResponse::success(null, 'Lesson deleted successfully.');
    }

    public function reorder(ReorderLessonsRequest $request, Course $course, CourseModule $module, CourseService $courseService): JsonResponse
    {
        $this->ensureModuleBelongsToCourse($course, $module);

        $lessons = $courseService->reorderLessons($module, $request->validated()['ids']);
        $items = $lessons
            ->map(fn (Lesson $lesson): array => (new LessonResource($lesson, includeContent: true))->resolve($request))
            ->all();

        return ApiResponse::success(
            $items,
            'Lessons reordered successfully.'
        );
    }

    private function ensureModuleBelongsToCourse(Course $course, CourseModule $module): void
    {
        if ($module->course_id !== $course->id) {
            abort(404);
        }
    }

    private function ensureLessonBelongsToModule(CourseModule $module, Lesson $lesson): void
    {
        if ($lesson->course_module_id !== $module->id) {
            abort(404);
        }
    }
}
