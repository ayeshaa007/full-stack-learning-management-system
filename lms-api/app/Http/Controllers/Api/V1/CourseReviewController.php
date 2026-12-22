<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ListCourseReviewsRequest;
use App\Http\Requests\Student\StoreCourseReviewRequest;
use App\Http\Requests\Student\UpdateCourseReviewRequest;
use App\Http\Resources\CourseReviewResource;
use App\Models\Course;
use App\Models\CourseReview;
use App\Services\ReviewService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CourseReviewController extends Controller
{
    public function index(ListCourseReviewsRequest $request, Course $course): JsonResponse
    {
        if (! $course->isPublished()) {
            abort(404);
        }

        $filters = $request->validated();

        $paginator = CourseReview::query()
            ->where('course_id', $course->id)
            ->with(['course', 'user'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 12))
            ->withQueryString();

        $items = [];
        foreach ($paginator->items() as $review) {
            $items[] = (new CourseReviewResource($review))->resolve($request);
        }

        return ApiResponse::success([
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
            'summary' => [
                'averageRating' => round((float) ($course->rating_average ?? 0), 2),
                'reviewsCount' => (int) ($course->reviews_count ?? 0),
            ],
        ], 'Course reviews retrieved successfully.');
    }

    public function store(
        StoreCourseReviewRequest $request,
        Course $course,
        ReviewService $reviewService
    ): JsonResponse {
        $review = $reviewService->create($request->user(), $course, $request->validated());

        return ApiResponse::success(
            new CourseReviewResource($review),
            'Review created successfully.',
            201
        );
    }

    public function update(
        UpdateCourseReviewRequest $request,
        CourseReview $review,
        ReviewService $reviewService
    ): JsonResponse {
        $updated = $reviewService->update($review, $request->validated());

        return ApiResponse::success(
            new CourseReviewResource($updated),
            'Review updated successfully.'
        );
    }

    public function destroy(
        Request $request,
        CourseReview $review,
        ReviewService $reviewService
    ): JsonResponse {
        Gate::authorize('delete', $review);

        $reviewService->delete($review);

        return ApiResponse::success(null, 'Review deleted successfully.');
    }
}
