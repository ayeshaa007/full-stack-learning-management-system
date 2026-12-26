<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CourseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ListCoursesRequest;
use App\Http\Requests\Discovery\RelatedCoursesRequest;
use App\Http\Resources\CourseResource;
use App\Http\Resources\MatchedCourseResource;
use App\Models\Course;
use App\Services\CourseDiscoveryService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    public function index(ListCoursesRequest $request, CourseDiscoveryService $discovery): JsonResponse
    {
        $filters = $request->validated();

        $query = $discovery->basePublishedQuery();
        $discovery->applyCatalogFilters($query, $filters);

        $search = isset($filters['search']) && is_string($filters['search'])
            ? trim($filters['search'])
            : null;
        $discovery->applyCatalogSort($query, $filters['sort'] ?? null, $search);

        $paginator = $query->paginate((int) ($filters['per_page'] ?? 12))->withQueryString();

        return ApiResponse::success([
            'items' => CourseResource::collection($paginator->items())->resolve($request),
            'pagination' => Pagination::meta($paginator),
        ], 'Courses retrieved successfully.');
    }

    public function show(Request $request, string $course): JsonResponse
    {
        $courseModel = Course::query()
            ->where('public_id', $course)
            ->where('status', CourseStatus::Published)
            ->with(['category', 'instructor', 'faculty', 'department', 'program', 'semester.academicSession', 'modules.lessons'])
            ->firstOrFail();

        return ApiResponse::success(
            new CourseResource($courseModel),
            'Course retrieved successfully.'
        );
    }

    public function related(
        RelatedCoursesRequest $request,
        string $course,
        CourseDiscoveryService $discovery,
    ): JsonResponse {
        $courseModel = Course::query()
            ->where('public_id', $course)
            ->where('status', CourseStatus::Published)
            ->firstOrFail();

        $limit = (int) ($request->validated()['limit'] ?? 6);
        $related = $discovery->relatedCourses($courseModel, $limit);

        $items = array_map(
            fn (array $entry): array => (new MatchedCourseResource($entry['course'], $entry['reasons'], 'matchReasons'))
                ->resolve($request),
            $related,
        );

        return ApiResponse::success([
            'courseId' => $courseModel->public_id,
            'items' => $items,
            'total' => count($items),
        ], 'Related courses retrieved successfully.');
    }
}
