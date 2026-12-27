<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AcademicUnitRequest;
use App\Http\Requests\Admin\AllocateCourseRequest;
use App\Http\Requests\Admin\AssignUserAcademicRequest;
use App\Http\Resources\AdminCourseResource;
use App\Http\Resources\AdminUserResource;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use App\Services\AcademicAdminService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminAcademicController extends Controller
{
    public function index(Request $request, string $resource, AcademicAdminService $admin): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $items = match ($resource) {
            'faculties' => Faculty::query()
                ->withCount('departments')
                ->orderBy('name')
                ->get()
                ->map(fn (Faculty $faculty): array => $this->serializeFaculty($faculty))
                ->values()
                ->all(),
            'departments' => Department::query()
                ->with('faculty:id,public_id,name,code')
                ->withCount('programs')
                ->orderBy('name')
                ->get()
                ->map(fn (Department $department): array => $this->serializeDepartment($department))
                ->values()
                ->all(),
            'programs' => Program::query()
                ->with('department:id,public_id,name,code,faculty_id', 'department.faculty:id,public_id,name,code')
                ->withCount($this->scopedCourseCount($request->user()))
                ->orderBy('name')
                ->get()
                ->map(fn (Program $program): array => $this->serializeProgram($program))
                ->values()
                ->all(),
            'sessions' => AcademicSession::query()
                ->with('semesters.academicSession:id,public_id,name')
                ->orderByDesc('starts_on')
                ->orderByDesc('id')
                ->get()
                ->map(fn (AcademicSession $session): array => $this->serializeSession($session))
                ->values()
                ->all(),
            'semesters' => Semester::query()
                ->with('academicSession:id,public_id,name')
                ->orderByDesc('starts_on')
                ->orderByDesc('id')
                ->get()
                ->map(fn (Semester $semester): array => $this->serializeSemester($semester))
                ->values()
                ->all(),
        };

        return ApiResponse::success([
            'resource' => $resource,
            'items' => $items,
            'institution' => Institution::query()->orderBy('id')->first(['id', 'public_id', 'name', 'short_name']),
        ], 'Academic units retrieved successfully.');
    }

    public function show(Request $request, string $resource, string $unit, AcademicAdminService $admin): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $model = $this->findUnit($resource, $unit);
        $model->load($this->relationsFor($resource));
        if ($model instanceof Department) {
            $model->loadCount('programs');
        } elseif ($model instanceof Faculty) {
            $model->loadCount('departments');
        } elseif ($model instanceof Program) {
            $model->loadCount($this->scopedCourseCount($request->user()));
        }

        return ApiResponse::success(
            $this->serializeUnit($resource, $model),
            'Academic unit retrieved successfully.'
        );
    }

    public function store(
        AcademicUnitRequest $request,
        string $resource,
        AcademicAdminService $admin,
    ): JsonResponse {
        $model = $admin->createUnit($resource, $request->validated(), $request->user());
        $model->load($this->relationsFor($resource));

        $payload = $this->serializeUnit($resource, $model);

        return ApiResponse::success($payload, 'Academic unit created successfully.', 201);
    }

    public function update(
        AcademicUnitRequest $request,
        string $resource,
        string $unit,
        AcademicAdminService $admin,
    ): JsonResponse {
        $model = $admin->updateUnit($resource, $unit, $request->validated(), $request->user());
        $model->load($this->relationsFor($resource));

        return ApiResponse::success(
            $this->serializeUnit($resource, $model),
            'Academic unit updated successfully.'
        );
    }

    public function destroy(
        Request $request,
        string $resource,
        string $unit,
        AcademicAdminService $admin,
    ): JsonResponse {
        Gate::authorize('viewAny', User::class);

        $admin->deleteUnit($resource, $unit, $request->user());

        return ApiResponse::success(null, 'Academic unit deleted successfully.');
    }

    public function allocate(
        AllocateCourseRequest $request,
        Course $course,
        AcademicAdminService $admin,
    ): JsonResponse {
        Gate::authorize('moderate', $course);

        $allocated = $admin->allocateCourse($course, $request->validated(), $request->user());
        $allocated->loadCount(['enrollments', 'orders']);

        return ApiResponse::success(
            new AdminCourseResource($allocated),
            'Course allocated successfully.'
        );
    }

    public function assignUserAcademic(
        AssignUserAcademicRequest $request,
        User $user,
        AcademicAdminService $admin,
    ): JsonResponse {
        $updated = $admin->assignUserAcademic($user, $request->validated(), $request->user());
        $updated->load(['faculty:id,public_id,name,code', 'department:id,public_id,name,code', 'program:id,public_id,name,code']);
        $updated->loadCount(['courses', 'enrollments', 'orders', 'certificates']);

        return ApiResponse::success(
            new AdminUserResource($updated),
            'User academic assignment updated successfully.'
        );
    }

    /**
     * Demo administrators only count shared demonstration courses.
     *
     * @return array<string, \Closure>
     */
    private function scopedCourseCount(User $actor): array
    {
        return [
            'courses as courses_count' => $this->scopedCourseCountClosure($actor),
        ];
    }

    private function scopedCourseCountClosure(User $actor): \Closure
    {
        return function ($builder) use ($actor): void {
            if ($actor->isDemoAdmin()) {
                $builder->whereIn('instructor_id', User::demoAccountIds());
            }
        };
    }

    /**
     * @return list<string>
     */
    private function relationsFor(string $resource): array
    {
        return match ($resource) {
            'faculties' => ['departments'],
            'departments' => ['faculty:id,public_id,name,code'],
            'programs' => ['department:id,public_id,name,code,faculty_id', 'department.faculty:id,public_id,name,code'],
            'sessions' => ['semesters.academicSession:id,public_id,name'],
            'semesters' => ['academicSession:id,public_id,name'],
            default => [],
        };
    }

    private function findUnit(string $resource, string $publicId): Model
    {
        $modelClass = match ($resource) {
            'faculties' => Faculty::class,
            'departments' => Department::class,
            'programs' => Program::class,
            'sessions' => AcademicSession::class,
            'semesters' => Semester::class,
            default => abort(404),
        };

        return $modelClass::query()->where('public_id', $publicId)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeUnit(string $resource, Model $model): array
    {
        return match ($resource) {
            'faculties' => $this->serializeFaculty($model),
            'departments' => $this->serializeDepartment($model),
            'programs' => $this->serializeProgram($model),
            'sessions' => $this->serializeSession($model),
            'semesters' => $this->serializeSemester($model),
            default => abort(404),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeFaculty(Faculty $faculty): array
    {
        return [
            'id' => $faculty->public_id,
            'name' => $faculty->name,
            'code' => $faculty->code,
            'slug' => $faculty->slug,
            'description' => $faculty->description,
            'departmentsCount' => $faculty->departments_count ?? ($faculty->relationLoaded('departments') ? $faculty->departments->count() : null),
            'createdAt' => $faculty->created_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDepartment(Department $department): array
    {
        return [
            'id' => $department->public_id,
            'name' => $department->name,
            'code' => $department->code,
            'slug' => $department->slug,
            'description' => $department->description,
            'faculty' => $department->faculty !== null ? [
                'id' => $department->faculty->public_id,
                'name' => $department->faculty->name,
                'code' => $department->faculty->code,
            ] : null,
            'facultyId' => $department->faculty?->public_id,
            'programsCount' => $department->programs_count ?? null,
            'createdAt' => $department->created_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeProgram(Program $program): array
    {
        return [
            'id' => $program->public_id,
            'name' => $program->name,
            'code' => $program->code,
            'slug' => $program->slug,
            'degreeType' => $program->degree_type,
            'durationYears' => $program->duration_years !== null ? (int) $program->duration_years : null,
            'description' => $program->description,
            'department' => $program->department !== null ? [
                'id' => $program->department->public_id,
                'name' => $program->department->name,
                'code' => $program->department->code,
                'faculty' => $program->department->faculty !== null ? [
                    'id' => $program->department->faculty->public_id,
                    'name' => $program->department->faculty->name,
                    'code' => $program->department->faculty->code,
                ] : null,
            ] : null,
            'departmentId' => $program->department?->public_id,
            'coursesCount' => $program->courses_count ?? null,
            'createdAt' => $program->created_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSession(AcademicSession $session): array
    {
        return [
            'id' => $session->public_id,
            'name' => $session->name,
            'startsOn' => $session->starts_on?->format('Y-m-d'),
            'endsOn' => $session->ends_on?->format('Y-m-d'),
            'status' => $session->status,
            'isCurrent' => (bool) $session->is_current,
            'semestersCount' => $session->relationLoaded('semesters') ? $session->semesters->count() : null,
            'semesters' => $session->relationLoaded('semesters')
                ? $session->semesters->map(fn (Semester $semester): array => $this->serializeSemester($semester))->values()->all()
                : [],
            'createdAt' => $session->created_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSemester(Semester $semester): array
    {
        return [
            'id' => $semester->public_id,
            'name' => $semester->name,
            'sequence' => (int) $semester->sequence,
            'startsOn' => $semester->starts_on?->format('Y-m-d'),
            'endsOn' => $semester->ends_on?->format('Y-m-d'),
            'isCurrent' => (bool) $semester->is_current,
            'academicSession' => $semester->academicSession !== null ? [
                'id' => $semester->academicSession->public_id,
                'name' => $semester->academicSession->name,
            ] : null,
            'academicSessionId' => $semester->academicSession?->public_id,
            'createdAt' => $semester->created_at?->toISOString(),
        ];
    }
}
