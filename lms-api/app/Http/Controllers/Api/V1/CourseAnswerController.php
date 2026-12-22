<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\StoreCourseAnswerRequest;
use App\Http\Requests\Instructor\UpdateCourseAnswerRequest;
use App\Http\Resources\CourseAnswerResource;
use App\Models\CourseAnswer;
use App\Models\CourseQuestion;
use App\Services\QaService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CourseAnswerController extends Controller
{
    public function store(
        StoreCourseAnswerRequest $request,
        CourseQuestion $question,
        QaService $qaService
    ): JsonResponse {
        $answer = $qaService->createAnswer($request->user(), $question, $request->validated());

        return ApiResponse::success(
            new CourseAnswerResource($answer),
            'Answer posted successfully.',
            201
        );
    }

    public function update(
        UpdateCourseAnswerRequest $request,
        CourseAnswer $answer,
        QaService $qaService
    ): JsonResponse {
        $updated = $qaService->updateAnswer($answer, $request->validated());

        return ApiResponse::success(
            new CourseAnswerResource($updated),
            'Answer updated successfully.'
        );
    }

    public function destroy(
        Request $request,
        CourseAnswer $answer,
        QaService $qaService
    ): JsonResponse {
        Gate::authorize('delete', $answer);

        $qaService->deleteAnswer($answer);

        return ApiResponse::success(null, 'Answer deleted successfully.');
    }
}
