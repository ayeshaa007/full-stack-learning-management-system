<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAdminCoursesRequest;
use App\Http\Requests\Admin\ModerateCourseRequest;
use App\Http\Requests\Admin\UpdateAdminCourseStatusRequest;
use App\Http\Resources\AdminCourseResource;
use App\Models\Course;
use App\Models\User;
use App\Services\CourseService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminCourseController extends Controller
{
    public function index(ListAdminCoursesRequest $request): JsonResponse
    {
        Gate::authorize('adminViewAny', Course::class);

        $filters = $request->validated();
        $query = Course::query()
            ->with(['category', 'instructor', 'faculty', 'department', 'program', 'semester.academicSession'])
            ->withCount(['modules as modules_count', 'lessons as lessons_count', 'enrollments', 'orders']);

        if ($request->user()->isDemoAdmin()) {
            $query->whereIn('instructor_id', User::demoAccountIds());
        }

        if (isset($filters['search']) && is_string($filters['search']) && $filters['search'] !== '') {
            $search = '%'.$filters['search'].'%';
            $query->where(function ($builder) use ($search): void {
                $builder->where('title', 'like', $search)
                    ->orWhereHas('instructor', function ($instructorQuery) use ($search): void {
                        $instructorQuery->where('name', 'like', $search);
                    });
            });
        }

        if (isset($filters['status']) && is_string($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }

        if (isset($filters['instructor_id'])) {
            $query->where('instructor_id', (int) $filters['instructor_id']);
        }

        match ($filters['sort'] ?? 'latest') {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'title_asc' => $query->orderBy('title')->orderBy('id'),
            'title_desc' => $query->orderByDesc('title')->orderByDesc('id'),
            'price_asc' => $query->orderBy('price_cents')->orderBy('id'),
            'price_desc' => $query->orderByDesc('price_cents')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        $paginator = $query->paginate((int) ($filters['per_page'] ?? 15))->withQueryString();

        return ApiResponse::success([
            'items' => AdminCourseResource::collection($paginator->items())->resolve($request),
            'pagination' => Pagination::meta($paginator),
        ], 'Courses retrieved successfully.');
    }

    public function show(Course $course): JsonResponse
    {
        Gate::authorize('adminView', $course);

        $course->load(['category', 'instructor', 'faculty', 'department', 'program', 'semester.academicSession', 'modules.lessons']);
        $course->loadCount(['enrollments', 'orders']);

        return ApiResponse::success(
            new AdminCourseResource($course),
            'Course retrieved successfully.'
        );
    }

    public function updateStatus(
        UpdateAdminCourseStatusRequest $request,
        Course $course,
        CourseService $courseService
    ): JsonResponse {
        Gate::authorize('adminChangeStatus', $course);

        $course = $courseService->updateCourse($course, [
            'status' => (string) $request->validated('status'),
        ]);
        $course->loadCount(['enrollments', 'orders']);

        return ApiResponse::success(
            new AdminCourseResource($course),
            'Course status updated successfully.'
        );
    }

    public function update(
        ModerateCourseRequest $request,
        Course $course,
        CourseService $courseService
    ): JsonResponse {
        Gate::authorize('moderate', $course);

        $course = $courseService->updateCourse($course, $request->validated(), true);
        $course->loadCount(['enrollments', 'orders']);

        return ApiResponse::success(
            new AdminCourseResource($course),
            'Course updated successfully.'
        );
    }
}
