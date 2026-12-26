<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\SyncPrerequisitesRequest;
use App\Models\Lesson;
use App\Services\CourseContentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InstructorPrerequisiteController extends Controller
{
    public function index(Request $request, Lesson $lesson): JsonResponse
    {
        $lesson->loadMissing('module.course');
        if ($lesson->module?->course === null) {
            abort(404);
        }
        Gate::authorize('update', $lesson);

        $lesson->load(['prerequisites' => fn ($query) => $query->orderBy('position')->orderBy('id')]);

        return ApiResponse::success([
            'lessonId' => $lesson->public_id,
            'prerequisites' => $lesson->prerequisites->map(fn (Lesson $prerequisite): array => [
                'id' => $prerequisite->public_id,
                'title' => $prerequisite->title,
            ])->values()->all(),
        ], 'Lesson prerequisites retrieved successfully.');
    }

    public function sync(
        SyncPrerequisitesRequest $request,
        Lesson $lesson,
        CourseContentService $content,
    ): JsonResponse {
        $prerequisites = $content->syncPrerequisites(
            $lesson,
            array_values($request->validated()['prerequisite_ids']),
            $request->user(),
        );

        return ApiResponse::success([
            'lessonId' => $lesson->public_id,
            'prerequisites' => $prerequisites,
        ], 'Lesson prerequisites updated successfully.');
    }
}
