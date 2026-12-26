<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\ListInstructorCoursesRequest;
use App\Http\Requests\Instructor\StoreCourseRequest;
use App\Http\Requests\Instructor\UpdateCourseRequest;
use App\Http\Resources\CourseResource;
use App\Models\Course;
use App\Services\CourseService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class InstructorCourseController extends Controller
{
    public function index(ListInstructorCoursesRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Course::class);

        $filters = $request->validated();
        $query = Course::query()
            ->where('instructor_id', $request->user()->id)
            ->with(['category', 'instructor', 'faculty', 'department', 'program', 'semester.academicSession'])
            ->withCount(['modules as modules_count', 'lessons as lessons_count']);

        if (isset($filters['search']) && is_string($filters['search']) && trim($filters['search']) !== '') {
            $query->where('title', 'like', '%'.trim($filters['search']).'%');
        }

        if (isset($filters['status']) && is_string($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        match ($filters['sort'] ?? 'latest') {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'price_asc' => $query->orderBy('price_cents')->orderByDesc('id'),
            'price_desc' => $query->orderByDesc('price_cents')->orderByDesc('id'),
            'title_asc' => $query->orderBy('title')->orderBy('id'),
            'title_desc' => $query->orderByDesc('title')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        $paginator = $query->paginate((int) ($filters['per_page'] ?? 12))->withQueryString();

        return ApiResponse::success([
            'items' => CourseResource::collection($paginator->items())->resolve($request),
            'pagination' => Pagination::meta($paginator),
        ], 'Instructor courses retrieved successfully.');
    }

    public function store(StoreCourseRequest $request, CourseService $courseService): JsonResponse
    {
        $course = $courseService->createCourse($request->user(), $request->validated());

        return ApiResponse::success(
            new CourseResource($course, includeLessonContent: true),
            'Course created successfully.',
            201
        );
    }

    public function show(Course $course): JsonResponse
    {
        Gate::authorize('view', $course);

        $course->load(['category', 'instructor', 'faculty', 'department', 'program', 'semester.academicSession', 'modules.lessons']);

        return ApiResponse::success(
            new CourseResource($course, includeLessonContent: true),
            'Course retrieved successfully.'
        );
    }

    public function update(UpdateCourseRequest $request, Course $course, CourseService $courseService): JsonResponse
    {
        $course = $courseService->updateCourse($course, $request->validated());

        return ApiResponse::success(
            new CourseResource($course, includeLessonContent: true),
            'Course updated successfully.'
        );
    }

    public function destroy(Course $course, CourseService $courseService): JsonResponse
    {
        Gate::authorize('delete', $course);

        $courseService->deleteCourse($course);

        return ApiResponse::success(null, 'Course deleted successfully.');
    }
}
