<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\StoreScheduleRequest;
use App\Http\Requests\Instructor\UpdateScheduleRequest;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Services\CourseContentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class InstructorScheduleController extends Controller
{
    public function index(Course $course, CourseContentService $content): JsonResponse
    {
        Gate::authorize('update', $course);

        $schedules = $course->schedules()
            ->with(['course:id,public_id,title,course_code', 'instructor:id,name', 'semester:id,public_id,name'])
            ->get()
            ->map(fn (ClassSchedule $schedule): array => $content->serializeSchedule($schedule))
            ->values()
            ->all();

        return ApiResponse::success(['items' => $schedules], 'Class schedules retrieved successfully.');
    }

    public function store(
        StoreScheduleRequest $request,
        Course $course,
        CourseContentService $content,
    ): JsonResponse {
        Gate::authorize('update', $course);

        $schedule = $content->createSchedule($course, $request->user(), $request->validated());

        return ApiResponse::success(
            $content->serializeSchedule($schedule),
            'Class schedule created successfully.',
            201
        );
    }

    public function update(
        UpdateScheduleRequest $request,
        ClassSchedule $schedule,
        CourseContentService $content,
    ): JsonResponse {
        $schedule = $content->updateSchedule($schedule, $request->validated());

        return ApiResponse::success(
            $content->serializeSchedule($schedule),
            'Class schedule updated successfully.'
        );
    }

    public function destroy(ClassSchedule $schedule, CourseContentService $content): JsonResponse
    {
        $schedule->loadMissing('course');
        if ($schedule->course === null) {
            abort(404);
        }
        Gate::authorize('update', $schedule->course);

        $content->deleteSchedule($schedule);

        return ApiResponse::success(null, 'Class schedule deleted successfully.');
    }
}
