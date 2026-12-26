<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\MarkAttendanceRequest;
use App\Http\Requests\Instructor\StoreAttendanceSessionRequest;
use App\Http\Requests\Instructor\UpdateAttendanceSessionRequest;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Services\AttendanceService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InstructorAttendanceController extends Controller
{
    public function index(Request $request, AttendanceService $attendance): JsonResponse
    {
        $filters = $request->validate([
            'course' => ['nullable', 'string', 'max:64'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = AttendanceSession::query()
            ->whereHas('course', fn ($courseQuery) => $courseQuery->where('instructor_id', $request->user()->id))
            ->with(['course:id,public_id,title,course_code', 'records'])
            ->withCount('records');

        if (isset($filters['course']) && $filters['course'] !== null) {
            $query->whereHas('course', fn ($courseQuery) => $courseQuery->where('public_id', $filters['course']));
        }

        $paginator = $query
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString();

        $items = collect($paginator->items())->map(function (AttendanceSession $session) use ($attendance): array {
            return [
                'id' => $session->public_id,
                'courseId' => $session->course?->public_id,
                'courseTitle' => $session->course?->title,
                'courseCode' => $session->course?->course_code,
                'topic' => $session->topic,
                'sessionDate' => $session->session_date,
                'startsAt' => $session->starts_at,
                'endsAt' => $session->ends_at,
                'status' => $session->status,
                'recordsCount' => (int) $session->records_count,
                'summary' => $attendance->calculate($session->records),
            ];
        })->values()->all();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
        ], 'Attendance sessions retrieved successfully.');
    }

    public function course(Request $request, Course $course, AttendanceService $attendance): JsonResponse
    {
        Gate::authorize('update', $course);

        return ApiResponse::success(
            $attendance->courseSummary($course),
            'Course attendance retrieved successfully.'
        );
    }

    public function store(
        StoreAttendanceSessionRequest $request,
        Course $course,
        AttendanceService $attendance,
    ): JsonResponse {
        Gate::authorize('update', $course);

        $session = $attendance->createSession($course, $request->user(), $request->validated());
        $session->loadMissing('course');

        return ApiResponse::success(
            $attendance->sessionSummary($session),
            'Attendance session created successfully.',
            201
        );
    }

    public function show(AttendanceSession $session, AttendanceService $attendance): JsonResponse
    {
        Gate::authorize('manage', $session);

        return ApiResponse::success(
            $attendance->sessionSummary($session),
            'Attendance session retrieved successfully.'
        );
    }

    public function update(
        UpdateAttendanceSessionRequest $request,
        AttendanceSession $session,
        AttendanceService $attendance,
    ): JsonResponse {
        $session = $attendance->updateSession($session, $request->validated());

        return ApiResponse::success(
            $attendance->sessionSummary($session),
            'Attendance session updated successfully.'
        );
    }

    public function destroy(AttendanceSession $session, AttendanceService $attendance): JsonResponse
    {
        Gate::authorize('manage', $session);

        $attendance->deleteSession($session);

        return ApiResponse::success(null, 'Attendance session deleted successfully.');
    }

    public function mark(
        MarkAttendanceRequest $request,
        AttendanceSession $session,
        AttendanceService $attendance,
    ): JsonResponse {
        Gate::authorize('manage', $session);

        $summary = $attendance->markAttendance($session, $request->validated()['records'], $request->user());

        return ApiResponse::success($summary, 'Attendance marked successfully.');
    }
}
