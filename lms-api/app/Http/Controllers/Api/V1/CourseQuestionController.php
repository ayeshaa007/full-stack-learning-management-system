<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ListCourseQuestionsRequest;
use App\Http\Requests\Student\StoreCourseQuestionRequest;
use App\Http\Requests\Student\UpdateCourseQuestionRequest;
use App\Http\Resources\CourseQuestionResource;
use App\Models\Course;
use App\Models\CourseQuestion;
use App\Services\QaService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CourseQuestionController extends Controller
{
    public function index(ListCourseQuestionsRequest $request, Course $course): JsonResponse
    {
        if (! $course->isPublished()) {
            abort(404);
        }

        $filters = $request->validated();

        $paginator = CourseQuestion::query()
            ->where('course_id', $course->id)
            ->with(['course', 'user', 'answers.user'])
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
        ], 'Course questions retrieved successfully.');
    }

    public function store(
        StoreCourseQuestionRequest $request,
        Course $course,
        QaService $qaService
    ): JsonResponse {
        $question = $qaService->createQuestion($request->user(), $course, $request->validated());

        return ApiResponse::success(
            new CourseQuestionResource($question),
            'Question posted successfully.',
            201
        );
    }

    public function update(
        UpdateCourseQuestionRequest $request,
        CourseQuestion $question,
        QaService $qaService
    ): JsonResponse {
        $updated = $qaService->updateQuestion($question, $request->validated());

        return ApiResponse::success(
            new CourseQuestionResource($updated),
            'Question updated successfully.'
        );
    }

    public function destroy(
        Request $request,
        CourseQuestion $question,
        QaService $qaService
    ): JsonResponse {
        Gate::authorize('delete', $question);

        $qaService->deleteQuestion($question);

        return ApiResponse::success(null, 'Question deleted successfully.');
    }
}
