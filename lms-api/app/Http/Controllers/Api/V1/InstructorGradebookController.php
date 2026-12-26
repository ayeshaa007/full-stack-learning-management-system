<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\SaveCourseGradeRequest;
use App\Models\Course;
use App\Models\Enrollment;
use App\Services\GradebookService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class InstructorGradebookController extends Controller
{
    public function show(Course $course, GradebookService $gradebook): JsonResponse
    {
        Gate::authorize('update', $course);

        return ApiResponse::success(
            $gradebook->gradebookFor($course),
            'Gradebook retrieved successfully.'
        );
    }

    public function saveGrade(
        SaveCourseGradeRequest $request,
        Course $course,
        Enrollment $enrollment,
        GradebookService $gradebook,
    ): JsonResponse {
        Gate::authorize('update', $course);

        if ((int) $enrollment->course_id !== (int) $course->id) {
            abort(404);
        }

        $data = $request->validated();
        $grade = $gradebook->saveCourseGrade($enrollment, $data, $request->user());

        return ApiResponse::success(
            $gradebook->serializeGrade($grade),
            ! empty($data['finalize']) ? 'Course grade finalized successfully.' : 'Course grade draft saved successfully.'
        );
    }
}
