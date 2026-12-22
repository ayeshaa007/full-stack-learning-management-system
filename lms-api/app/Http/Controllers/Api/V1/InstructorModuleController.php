<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\ReorderModulesRequest;
use App\Http\Requests\Instructor\StoreModuleRequest;
use App\Http\Requests\Instructor\UpdateModuleRequest;
use App\Http\Resources\CourseModuleResource;
use App\Models\Course;
use App\Models\CourseModule;
use App\Services\CourseService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class InstructorModuleController extends Controller
{
    public function store(StoreModuleRequest $request, Course $course, CourseService $courseService): JsonResponse
    {
        $module = $courseService->createModule($course, $request->validated());

        return ApiResponse::success(
            new CourseModuleResource($module, includeLessonContent: true),
            'Module created successfully.',
            201
        );
    }

    public function update(UpdateModuleRequest $request, Course $course, CourseModule $module, CourseService $courseService): JsonResponse
    {
        $this->ensureModuleBelongsToCourse($course, $module);

        $module = $courseService->updateModule($module, $request->validated());

        return ApiResponse::success(
            new CourseModuleResource($module, includeLessonContent: true),
            'Module updated successfully.'
        );
    }

    public function destroy(Course $course, CourseModule $module, CourseService $courseService): JsonResponse
    {
        $this->ensureModuleBelongsToCourse($course, $module);
        Gate::authorize('delete', $module);

        $courseService->deleteModule($module);

        return ApiResponse::success(null, 'Module deleted successfully.');
    }

    public function reorder(ReorderModulesRequest $request, Course $course, CourseService $courseService): JsonResponse
    {
        $modules = $courseService->reorderModules($course, $request->validated()['ids']);
        $items = $modules
            ->map(fn (CourseModule $module): array => (new CourseModuleResource($module, includeLessonContent: true))->resolve($request))
            ->all();

        return ApiResponse::success(
            $items,
            'Modules reordered successfully.'
        );
    }

    private function ensureModuleBelongsToCourse(Course $course, CourseModule $module): void
    {
        if ($module->course_id !== $course->id) {
            abort(404);
        }
    }
}
