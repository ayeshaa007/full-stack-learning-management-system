<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DecideEnrollmentRequest;
use App\Models\Enrollment;
use App\Services\AcademicAdminService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminEnrollmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('adminViewAny', Enrollment::class);

        $filters = $request->validate([
            'approval_status' => ['nullable', 'string', 'in:all,pending,approved,rejected'],
            'status' => ['nullable', 'string', 'in:all,active,completed'],
            'course' => ['nullable', 'string', 'max:64'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Enrollment::query()
            ->with([
                'user:id,name,email,academic_identifier',
                'approver:id,name,email',
                'course:id,public_id,title,course_code,price_cents,requires_enrollment_approval,instructor_id,program_id,semester_id',
                'course.instructor:id,name',
                'course.program:id,public_id,name',
                'course.semester:id,public_id,name',
            ]);

        $approval = $filters['approval_status'] ?? 'all';
        if ($approval !== 'all') {
            $query->where('approval_status', $approval);
        }
        if (isset($filters['status']) && $filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['course']) && $filters['course'] !== null) {
            $query->whereHas('course', fn ($courseQuery) => $courseQuery->where('public_id', $filters['course']));
        }
        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $search = '%'.trim((string) $filters['search']).'%';
            $query->where(function ($builder) use ($search): void {
                $builder->whereHas('user', function ($userQuery) use ($search): void {
                    $userQuery->where('name', 'like', $search)
                        ->orWhere('email', 'like', $search)
                        ->orWhere('academic_identifier', 'like', $search);
                })->orWhereHas('course', function ($courseQuery) use ($search): void {
                    $courseQuery->where('title', 'like', $search)
                        ->orWhere('course_code', 'like', $search);
                });
            });
        }

        $paginator = $query
            ->orderByRaw("CASE WHEN approval_status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('enrolled_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString();

        $items = collect($paginator->items())
            ->map(fn (Enrollment $enrollment): array => $this->serialize($enrollment))
            ->values()
            ->all();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
            'counts' => [
                'pending' => Enrollment::query()->where('approval_status', 'pending')->count(),
                'approved' => Enrollment::query()->where('approval_status', 'approved')->count(),
                'rejected' => Enrollment::query()->where('approval_status', 'rejected')->count(),
            ],
        ], 'Enrollments retrieved successfully.');
    }

    public function show(Enrollment $enrollment): JsonResponse
    {
        Gate::authorize('adminView', $enrollment);

        $enrollment->load([
            'user:id,name,email,academic_identifier,faculty_id,department_id,program_id',
            'user.faculty:id,public_id,name,code',
            'user.department:id,public_id,name,code',
            'user.program:id,public_id,name,code',
            'approver:id,name,email',
            'course:id,public_id,title,course_code,price_cents,credit_units,requires_enrollment_approval,instructor_id,program_id,semester_id,faculty_id,department_id',
            'course.instructor:id,name,email',
            'course.faculty:id,public_id,name,code',
            'course.department:id,public_id,name,code',
            'course.program:id,public_id,name,code',
            'course.semester:id,public_id,name,academic_session_id',
            'course.semester.academicSession:id,public_id,name',
            'courseGrade',
        ]);

        return ApiResponse::success($this->serialize($enrollment, true), 'Enrollment retrieved successfully.');
    }

    public function decide(
        DecideEnrollmentRequest $request,
        Enrollment $enrollment,
        AcademicAdminService $admin,
    ): JsonResponse {
        $data = $request->validated();
        $updated = $admin->decideEnrollment(
            $enrollment,
            (string) $data['decision'],
            $data['note'] ?? null,
            $request->user(),
        );
        $updated->load([
            'user:id,name,email,academic_identifier',
            'approver:id,name,email',
            'course:id,public_id,title,course_code,price_cents,requires_enrollment_approval',
        ]);

        $message = $updated->approval_status === 'approved'
            ? 'Enrollment approved successfully.'
            : 'Enrollment rejected successfully.';

        return ApiResponse::success($this->serialize($updated), $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Enrollment $enrollment, bool $detailed = false): array
    {
        $status = $enrollment->status instanceof \App\Enums\EnrollmentStatus
            ? $enrollment->status->value
            : (string) $enrollment->status;

        $data = [
            'id' => $enrollment->public_id,
            'status' => $status,
            'approvalStatus' => $enrollment->approval_status ?? 'approved',
            'enrolledAt' => $enrollment->enrolled_at?->toISOString(),
            'completedAt' => $enrollment->completed_at?->toISOString(),
            'lastAccessedAt' => $enrollment->last_accessed_at?->toISOString(),
            'approvedAt' => $enrollment->approved_at?->toISOString(),
            'decisionNote' => $enrollment->decision_note,
            'student' => $enrollment->user !== null ? [
                'id' => $enrollment->user->public_id,
                'name' => $enrollment->user->name,
                'email' => $enrollment->user->email,
                'academicIdentifier' => $enrollment->user->academic_identifier,
            ] : null,
            'approvedBy' => $enrollment->approver !== null ? [
                'id' => $enrollment->approver->public_id,
                'name' => $enrollment->approver->name,
            ] : null,
            'course' => $enrollment->course !== null ? [
                'id' => $enrollment->course->public_id,
                'title' => $enrollment->course->title,
                'courseCode' => $enrollment->course->course_code,
                'priceCents' => (int) $enrollment->course->price_cents,
                'requiresEnrollmentApproval' => (bool) $enrollment->course->requires_enrollment_approval,
                'instructor' => $enrollment->course->instructor !== null ? [
                    'id' => $enrollment->course->instructor->public_id,
                    'name' => $enrollment->course->instructor->name,
                ] : null,
                'program' => $enrollment->course->program !== null ? [
                    'id' => $enrollment->course->program->public_id,
                    'name' => $enrollment->course->program->name,
                ] : null,
                'semester' => $enrollment->course->semester !== null ? [
                    'id' => $enrollment->course->semester->public_id,
                    'name' => $enrollment->course->semester->name,
                ] : null,
            ] : null,
        ];

        if ($detailed) {
            if ($enrollment->relationLoaded('user') && $enrollment->user !== null) {
                $data['student']['faculty'] = $enrollment->user->faculty !== null ? [
                    'id' => $enrollment->user->faculty->public_id,
                    'name' => $enrollment->user->faculty->name,
                ] : null;
                $data['student']['department'] = $enrollment->user->department !== null ? [
                    'id' => $enrollment->user->department->public_id,
                    'name' => $enrollment->user->department->name,
                ] : null;
                $data['student']['program'] = $enrollment->user->program !== null ? [
                    'id' => $enrollment->user->program->public_id,
                    'name' => $enrollment->user->program->name,
                ] : null;
            }
            if ($enrollment->relationLoaded('course') && $enrollment->course !== null) {
                $data['course']['creditUnits'] = $enrollment->course->credit_units !== null
                    ? (int) $enrollment->course->credit_units
                    : null;
                $data['course']['faculty'] = $enrollment->course->faculty !== null ? [
                    'id' => $enrollment->course->faculty->public_id,
                    'name' => $enrollment->course->faculty->name,
                ] : null;
                $data['course']['department'] = $enrollment->course->department !== null ? [
                    'id' => $enrollment->course->department->public_id,
                    'name' => $enrollment->course->department->name,
                ] : null;
                $data['course']['semester'] = $enrollment->course->semester !== null ? [
                    'id' => $enrollment->course->semester->public_id,
                    'name' => $enrollment->course->semester->name,
                    'session' => $enrollment->course->semester->academicSession !== null ? [
                        'id' => $enrollment->course->semester->academicSession->public_id,
                        'name' => $enrollment->course->semester->academicSession->name,
                    ] : null,
                ] : null;
            }
            $data['grade'] = $enrollment->courseGrade !== null ? [
                'id' => $enrollment->courseGrade->public_id,
                'status' => $enrollment->courseGrade->status,
                'letterGrade' => $enrollment->courseGrade->letter_grade,
                'scorePercent' => $enrollment->courseGrade->score_percent !== null
                    ? round((float) $enrollment->courseGrade->score_percent, 2)
                    : null,
                'gradePoints' => $enrollment->courseGrade->grade_points !== null
                    ? round((float) $enrollment->courseGrade->grade_points, 2)
                    : null,
            ] : null;
        }

        return $data;
    }
}
