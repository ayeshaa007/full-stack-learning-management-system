<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Discovery\StudentRecommendationsRequest;
use App\Http\Resources\MatchedCourseResource;
use App\Models\Enrollment;
use App\Services\CourseDiscoveryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class StudentRecommendationController extends Controller
{
    public function index(
        StudentRecommendationsRequest $request,
        CourseDiscoveryService $discovery,
    ): JsonResponse {
        Gate::authorize('viewAny', Enrollment::class);

        $limit = (int) ($request->validated()['limit'] ?? 6);
        $result = $discovery->recommendations($request->user(), $limit);

        $items = array_map(
            fn (array $entry): array => (new MatchedCourseResource($entry['course'], $entry['reasons'], 'matchReasons'))
                ->resolve($request),
            $result['items'],
        );

        return ApiResponse::success([
            'personalized' => $result['personalized'],
            'strategy' => $result['strategy'],
            'signals' => $result['signals'],
            'items' => $items,
            'total' => count($items),
        ], 'Course recommendations retrieved successfully.');
    }
}
