<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AcademicPlanningService;
use App\Services\AttendanceService;
use App\Services\GradebookService;
use App\Services\LearningService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentAcademicController extends Controller
{
    public function workspace(
        Request $request,
        AcademicPlanningService $planning,
        LearningService $learning,
    ): JsonResponse {
        return ApiResponse::success(
            $planning->workspace($request->user(), $learning),
            'Academic workspace retrieved successfully.'
        );
    }

    public function timetable(Request $request, AcademicPlanningService $planning): JsonResponse
    {
        return ApiResponse::success(
            $planning->timetable($request->user()),
            'Timetable retrieved successfully.'
        );
    }

    public function calendar(Request $request, AcademicPlanningService $planning): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return ApiResponse::success(
            $planning->calendar($request->user(), $filters['from'] ?? null, $filters['to'] ?? null),
            'Academic calendar retrieved successfully.'
        );
    }

    public function performance(Request $request, GradebookService $gradebook): JsonResponse
    {
        return ApiResponse::success(
            $gradebook->performanceFor($request->user()),
            'Academic performance retrieved successfully.'
        );
    }

    public function announcements(Request $request, AcademicPlanningService $planning): JsonResponse
    {
        return ApiResponse::success(
            $planning->announcements($request->user()),
            'Announcements retrieved successfully.'
        );
    }

    public function attendance(Request $request, AttendanceService $attendance): JsonResponse
    {
        return ApiResponse::success(
            $attendance->studentSummary($request->user()),
            'Attendance summary retrieved successfully.'
        );
    }
}
