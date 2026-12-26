<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EnrollmentResource;
use App\Models\Enrollment;
use App\Services\LearningService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StudentDashboardController extends Controller
{
    public function show(Request $request, LearningService $learningService): JsonResponse
    {
        Gate::authorize('viewAny', Enrollment::class);

        $enrollments = Enrollment::query()
            ->where('user_id', $request->user()->id)
            ->with(['course.category', 'course.instructor', 'course.faculty', 'course.department', 'course.program', 'course.semester.academicSession'])
            ->orderByDesc('enrolled_at')
            ->orderByDesc('id')
            ->get();

        $items = [];
        $stats = [
            'totalEnrollments' => 0,
            'activeEnrollments' => 0,
            'completedEnrollments' => 0,
            'completedLessons' => 0,
            'totalLessons' => 0,
            'overallProgressPercent' => 0,
        ];

        foreach ($enrollments as $enrollment) {
            $progress = $learningService->progressFor($enrollment);
            $items[] = (new EnrollmentResource($enrollment, $progress))->resolve($request);

            $stats['totalEnrollments']++;
            if ($progress['status'] === 'completed') {
                $stats['completedEnrollments']++;
            } else {
                $stats['activeEnrollments']++;
            }
            $stats['completedLessons'] += $progress['completedLessons'];
            $stats['totalLessons'] += $progress['totalLessons'];
        }

        if ($stats['totalLessons'] > 0) {
            $stats['overallProgressPercent'] = (int) round(
                ($stats['completedLessons'] / $stats['totalLessons']) * 100
            );
        }

        return ApiResponse::success([
            'stats' => $stats,
            'enrollments' => $items,
        ], 'Student dashboard retrieved successfully.');
    }
}
