<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\ListInstructorQuestionsRequest;
use App\Http\Resources\CourseQuestionResource;
use App\Models\CourseQuestion;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;

class InstructorQuestionController extends Controller
{
    public function index(ListInstructorQuestionsRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $query = CourseQuestion::query()
            ->whereHas('course', fn ($courseQuery) => $courseQuery
                ->where('instructor_id', $request->user()->id))
            ->with(['course', 'user', 'answers.user']);

        if (! empty($filters['course'])) {
            $coursePublicId = (string) $filters['course'];
            $query->whereHas('course', fn ($courseQuery) => $courseQuery
                ->where('public_id', $coursePublicId));
        }

        $paginator = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 12))
            ->withQueryString();

        $items = [];
        foreach ($paginator->items() as $question) {
            $items[] = (new CourseQuestionResource($question))->resolve($request);
        }

        return ApiResponse::success([
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
        ], 'Questions retrieved successfully.');
    }
}
