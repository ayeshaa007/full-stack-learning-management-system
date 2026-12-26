<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\ListEnrollmentsRequest;
use App\Http\Resources\EnrollmentResource;
use App\Models\Course;
use App\Models\Enrollment;
use App\Services\EnrollmentService;
use App\Services\LearningService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EnrollmentController extends Controller
{
    public function store(
        Request $request,
        Course $course,
        EnrollmentService $enrollmentService,
        LearningService $learningService
    ): JsonResponse {
        if (! $course->isPublished()) {
            abort(404);
        }

        Gate::authorize('enroll', $course);

        $enrollment = $enrollmentService->enroll($request->user(), $course);
        $enrollment->load(['course.category', 'course.instructor', 'course.faculty', 'course.department', 'course.program', 'course.semester.academicSession']);

        $progress = $learningService->progressFor($enrollment);

        return ApiResponse::success(
            new EnrollmentResource($enrollment, $progress),
            $enrollment->isApproved()
                ? 'Enrolled in course successfully.'
                : 'Enrollment request submitted for approval.',
            201
        );
    }

    public function index(ListEnrollmentsRequest $request, LearningService $learningService): JsonResponse
    {
        Gate::authorize('viewAny', Enrollment::class);

        $filters = $request->validated();

        $query = Enrollment::query()
            ->where('user_id', $request->user()->id)
            ->with(['course.category', 'course.instructor', 'course.faculty', 'course.department', 'course.program', 'course.semester.academicSession']);

        if (isset($filters['status']) && $filters['status'] !== null) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['course']) && $filters['course'] !== null) {
            $coursePublicId = $filters['course'];
            $query->whereHas('course', fn ($courseQuery) => $courseQuery->where('public_id', $coursePublicId));
        }

        $paginator = $query
            ->orderByDesc('enrolled_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 12))
            ->withQueryString();

        $items = [];
        foreach ($paginator->items() as $enrollment) {
            $progress = $learningService->progressFor($enrollment);
            $items[] = (new EnrollmentResource($enrollment, $progress))->resolve($request);
        }

        return ApiResponse::success([
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
        ], 'Enrollments retrieved successfully.');
    }

    public function show(Request $request, Enrollment $enrollment, LearningService $learningService): JsonResponse
    {
        Gate::authorize('view', $enrollment);

        $enrollment->load(['course.category', 'course.instructor', 'course.faculty', 'course.department', 'course.program', 'course.semester.academicSession']);
        $progress = $learningService->progressFor($enrollment);

        return ApiResponse::success(
            new EnrollmentResource($enrollment, $progress),
            'Enrollment retrieved successfully.'
        );
    }
}
