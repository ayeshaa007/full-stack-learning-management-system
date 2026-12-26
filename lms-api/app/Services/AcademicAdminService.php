<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Faculty;
use App\Models\Institution;
use App\Models\Program;
use App\Models\RolePermission;
use App\Models\Semester;
use App\Models\User;
use App\Notifications\EnrollmentConfirmedNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AcademicAdminService
{
    public function __construct(
        private readonly ActivityLogService $activity,
        private readonly NotificationService $notifications,
    ) {}

    public const RESOURCES = ['faculties', 'departments', 'programs', 'sessions', 'semesters'];

    /**
     * @return class-string<Model>
     */
    public function modelFor(string $resource): string
    {
        return match ($resource) {
            'faculties' => Faculty::class,
            'departments' => Department::class,
            'programs' => Program::class,
            'sessions' => AcademicSession::class,
            'semesters' => Semester::class,
            default => throw ValidationException::withMessages(['resource' => 'Unsupported academic resource.']),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createUnit(string $resource, array $data, User $actor): Model
    {
        return DB::transaction(function () use ($resource, $data, $actor): Model {
            $institution = Institution::query()->orderBy('id')->first();
            if ($institution === null) {
                throw ValidationException::withMessages([
                    'institution' => 'Configure an institution before adding academic units.',
                ]);
            }

            return match ($resource) {
                'faculties' => $this->createFaculty($institution, $data, $actor),
                'departments' => $this->createDepartment($data, $actor),
                'programs' => $this->createProgram($data, $actor),
                'sessions' => $this->createSession($institution, $data, $actor),
                'semesters' => $this->createSemester($data, $actor),
            };
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateUnit(string $resource, string $publicId, array $data, User $actor): Model
    {
        return DB::transaction(function () use ($resource, $publicId, $data, $actor): Model {
            $modelClass = $this->modelFor($resource);
            $unit = $modelClass::query()->where('public_id', $publicId)->lockForUpdate()->firstOrFail();

            return match ($resource) {
                'faculties' => $this->updateFaculty($unit, $data, $actor),
                'departments' => $this->updateDepartment($unit, $data, $actor),
                'programs' => $this->updateProgram($unit, $data, $actor),
                'sessions' => $this->updateSession($unit, $data, $actor),
                'semesters' => $this->updateSemester($unit, $data, $actor),
            };
        });
    }

    public function deleteUnit(string $resource, string $publicId, User $actor): void
    {
        DB::transaction(function () use ($resource, $publicId, $actor): void {
            $modelClass = $this->modelFor($resource);
            $unit = $modelClass::query()->where('public_id', $publicId)->lockForUpdate()->firstOrFail();

            $blocked = match ($resource) {
                'faculties' => $unit->departments()->exists() || Course::query()->where('faculty_id', $unit->id)->exists() || User::query()->where('faculty_id', $unit->id)->exists(),
                'departments' => $unit->programs()->exists() || Course::query()->where('department_id', $unit->id)->exists() || User::query()->where('department_id', $unit->id)->exists(),
                'programs' => Course::query()->where('program_id', $unit->id)->exists() || User::query()->where('program_id', $unit->id)->exists(),
                'sessions' => $unit->semesters()->exists(),
                'semesters' => Course::query()->where('semester_id', $unit->id)->exists(),
            };

            if ($blocked) {
                throw ValidationException::withMessages([
                    'resource' => 'This academic unit is still referenced by other records and cannot be deleted.',
                ]);
            }

            $snapshot = ['id' => $unit->public_id, 'name' => $unit->name ?? null];
            $unit->delete();
            $this->activity->log($actor, 'academic.'.$resource.'.deleted', null, 'Academic unit deleted.', $snapshot);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function assignUserAcademic(User $target, array $data, User $actor): User
    {
        $programProvided = array_key_exists('program_id', $data);
        $departmentProvided = array_key_exists('department_id', $data);
        $facultyProvided = array_key_exists('faculty_id', $data);

        $program = $programProvided && $data['program_id'] !== null
            ? Program::query()->with('department.faculty')->find($this->resolveId(Program::class, $data['program_id']))
            : null;
        $department = $departmentProvided && $data['department_id'] !== null
            ? Department::query()->with('faculty')->find($this->resolveId(Department::class, $data['department_id']))
            : null;
        $faculty = $facultyProvided && $data['faculty_id'] !== null
            ? Faculty::query()->find($this->resolveId(Faculty::class, $data['faculty_id']))
            : null;

        if ($programProvided && $data['program_id'] !== null && $program === null) {
            throw ValidationException::withMessages(['program_id' => 'The selected program does not exist.']);
        }
        if ($departmentProvided && $data['department_id'] !== null && $department === null) {
            throw ValidationException::withMessages(['department_id' => 'The selected department does not exist.']);
        }
        if ($facultyProvided && $data['faculty_id'] !== null && $faculty === null) {
            throw ValidationException::withMessages(['faculty_id' => 'The selected faculty does not exist.']);
        }

        if ($program !== null && $department !== null && (int) $program->department_id !== (int) $department->id) {
            throw ValidationException::withMessages(['department_id' => 'The department must match the selected program.']);
        }
        if ($department !== null && $faculty !== null && (int) $department->faculty_id !== (int) $faculty->id) {
            throw ValidationException::withMessages(['faculty_id' => 'The faculty must match the selected department.']);
        }
        if ($program !== null && $faculty !== null && (int) $program->department?->faculty_id !== (int) $faculty->id) {
            throw ValidationException::withMessages(['faculty_id' => 'The faculty must match the selected program.']);
        }

        if ($programProvided) {
            $target->program_id = $program?->id;
            $target->department_id = $program?->department_id
                ?? ($departmentProvided ? $department?->id : null);
            $target->faculty_id = $program?->department?->faculty_id
                ?? ($department !== null ? $department->faculty_id : ($facultyProvided ? $faculty?->id : null));
            if ($program === null && ! $departmentProvided) {
                $target->department_id = $faculty !== null ? null : ($facultyProvided ? null : $target->department_id);
                $target->faculty_id = $facultyProvided ? $faculty?->id : $target->faculty_id;
            }
        } elseif ($departmentProvided) {
            $target->program_id = null;
            $target->department_id = $department?->id;
            $target->faculty_id = $department?->faculty_id ?? ($facultyProvided ? $faculty?->id : null);
        } elseif ($facultyProvided) {
            $target->program_id = null;
            $target->department_id = null;
            $target->faculty_id = $faculty?->id;
        }

        if (array_key_exists('academic_identifier', $data)) {
            $identifier = $data['academic_identifier'];
            $target->academic_identifier = $identifier !== null && trim((string) $identifier) !== ''
                ? strtoupper(trim((string) $identifier))
                : null;
        }

        $target->save();
        $this->activity->log($actor, 'academic.user_assigned', $target, 'User academic assignment updated.', [
            'userId' => $target->public_id,
            'programId' => $program?->public_id,
            'departmentId' => $department?->public_id,
            'facultyId' => $faculty?->public_id,
        ]);

        return $target->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function allocateCourse(Course $course, array $data, User $actor): Course
    {
        return DB::transaction(function () use ($course, $data, $actor): Course {
            $locked = Course::query()->lockForUpdate()->findOrFail($course->id);
            $program = Program::query()->with('department')->findOrFail($this->resolveId(Program::class, $data['program_id']));
            $semester = Semester::query()->findOrFail($this->resolveId(Semester::class, $data['semester_id']));

            $locked->program_id = $program->id;
            $locked->department_id = $program->department_id;
            $locked->faculty_id = $program->department?->faculty_id;
            $locked->semester_id = $semester->id;
            $locked->course_code = isset($data['course_code']) && trim((string) $data['course_code']) !== ''
                ? strtoupper(trim((string) $data['course_code']))
                : null;
            $locked->credit_units = (int) $data['credit_units'];
            $locked->requires_enrollment_approval = filter_var($data['requires_enrollment_approval'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $locked->save();

            $this->activity->log($actor, 'academic.course_allocated', $locked, 'Course allocated to a program and semester.', [
                'courseId' => $locked->public_id,
                'programId' => $program->public_id,
                'semesterId' => $semester->public_id,
                'creditUnits' => (int) $locked->credit_units,
            ]);

            return $locked->fresh(['category', 'instructor', 'faculty', 'department', 'program', 'semester.academicSession']);
        });
    }

    public function decideEnrollment(Enrollment $enrollment, string $decision, ?string $note, User $admin): Enrollment
    {
        return DB::transaction(function () use ($enrollment, $decision, $note, $admin): Enrollment {
            $locked = Enrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
            $locked->load(['user', 'course']);

            if ($locked->approval_status !== 'pending') {
                throw ValidationException::withMessages([
                    'enrollment' => 'This enrollment request has already been processed.',
                ]);
            }

            if (! in_array($decision, ['approve', 'reject'], true)) {
                throw ValidationException::withMessages(['decision' => 'Decision must be approve or reject.']);
            }

            $locked->approval_status = $decision === 'approve' ? 'approved' : 'rejected';
            $locked->approved_by = $admin->id;
            $locked->approved_at = now();
            $locked->decision_note = $note !== null && trim($note) !== '' ? trim($note) : null;
            $locked->save();

            if ($decision === 'approve' && $locked->user !== null && $locked->course !== null) {
                $this->notifications->notify(
                    $locked->user,
                    EnrollmentConfirmedNotification::fromModels($locked, $locked->course),
                );
            }

            $this->activity->log(
                $admin,
                'enrollment.'.$locked->approval_status,
                $locked,
                'Enrollment request '.$locked->approval_status.'.',
                [
                    'studentId' => $locked->user?->public_id,
                    'courseId' => $locked->course?->public_id,
                    'note' => $locked->decision_note,
                ],
            );

            return $locked->fresh(['user', 'course']);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function permissionsMatrix(): array
    {
        $roles = array_map(fn (\App\Enums\UserRole $role): string => $role->value, \App\Enums\UserRole::cases());
        $catalog = \App\Services\PermissionService::catalog();
        $existing = RolePermission::query()->get()->keyBy(fn (RolePermission $row): string => $row->role.'|'.$row->permission);

        $matrix = [];
        foreach ($roles as $role) {
            $permissions = array_values(array_unique(array_merge(
                $catalog[$role] ?? [],
                $existing->filter(fn (RolePermission $row): bool => $row->role === $role)->keys()->map(fn ($key): string => explode('|', $key, 2)[1])->all(),
            )));
            sort($permissions);
            $matrix[$role] = array_map(function (string $permission) use ($existing, $role, $catalog): array {
                $key = $role.'|'.$permission;
                $row = $existing->get($key);

                return [
                    'permission' => $permission,
                    'allowed' => $row !== null ? (bool) $row->allowed : in_array($permission, $catalog[$role] ?? [], true),
                    'editable' => ! ($role === 'admin' && $permission === 'manage_roles'),
                ];
            }, $permissions);
        }

        return ['roles' => $matrix];
    }

    /**
     * @param  list<array{role: string, permission: string, allowed: bool}>  $rows
     * @return array<string, mixed>
     */
    public function updatePermissions(array $rows, User $actor): array
    {
        return DB::transaction(function () use ($rows, $actor): array {
            $catalog = \App\Services\PermissionService::catalog();
            $allPermissions = collect($catalog)->flatten()->unique()->values()->all();

            foreach ($rows as $index => $row) {
                $role = (string) $row['role'];
                $permission = (string) $row['permission'];
                $allowed = (bool) $row['allowed'];

                if (! in_array($role, array_map(fn (\App\Enums\UserRole $r): string => $r->value, \App\Enums\UserRole::cases()), true)) {
                    throw ValidationException::withMessages(["permissions.{$index}.role" => 'Unknown role.']);
                }
                if (! in_array($permission, $allPermissions, true)) {
                    throw ValidationException::withMessages(["permissions.{$index}.permission" => 'Unknown permission.']);
                }
                if ($role === 'admin' && $permission === 'manage_roles' && ! $allowed) {
                    throw ValidationException::withMessages([
                        "permissions.{$index}" => 'The administrator role must retain permission management access.',
                    ]);
                }

                RolePermission::query()->updateOrCreate(
                    ['role' => $role, 'permission' => $permission],
                    ['allowed' => $allowed],
                );
            }

            $this->activity->log($actor, 'permissions.updated', null, 'Role permissions updated.', [
                'changes' => $rows,
            ]);

            return $this->permissionsMatrix();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createFaculty(Institution $institution, array $data, User $actor): Faculty
    {
        $faculty = new Faculty();
        $faculty->institution_id = $institution->id;
        $faculty->name = trim((string) $data['name']);
        $faculty->code = strtoupper(trim((string) $data['code']));
        $faculty->slug = $this->uniqueSlug(Faculty::class, $faculty->name, 'institution_id', $institution->id);
        $faculty->description = $data['description'] ?? null;
        $faculty->save();
        $this->activity->log($actor, 'academic.faculties.created', $faculty, 'Faculty created.');

        return $faculty->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateFaculty(Faculty $faculty, array $data, User $actor): Faculty
    {
        if (array_key_exists('name', $data)) {
            $faculty->name = trim((string) $data['name']);
            $faculty->slug = $this->uniqueSlug(Faculty::class, $faculty->name, 'institution_id', $faculty->institution_id, $faculty->id);
        }
        if (array_key_exists('code', $data)) {
            $faculty->code = strtoupper(trim((string) $data['code']));
        }
        if (array_key_exists('description', $data)) {
            $faculty->description = $data['description'];
        }
        $faculty->save();
        $this->activity->log($actor, 'academic.faculties.updated', $faculty, 'Faculty updated.');

        return $faculty->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createDepartment(array $data, User $actor): Department
    {
        $faculty = Faculty::query()->findOrFail($this->resolveId(Faculty::class, $data['faculty_id']));
        $department = new Department();
        $department->faculty_id = $faculty->id;
        $department->name = trim((string) $data['name']);
        $department->code = strtoupper(trim((string) $data['code']));
        $department->slug = $this->uniqueSlug(Department::class, $department->name, 'faculty_id', $faculty->id);
        $department->description = $data['description'] ?? null;
        $department->save();
        $this->activity->log($actor, 'academic.departments.created', $department, 'Department created.', ['facultyId' => $faculty->public_id]);

        return $department->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateDepartment(Department $department, array $data, User $actor): Department
    {
        if (array_key_exists('faculty_id', $data) && $data['faculty_id'] !== null) {
            $department->faculty_id = $this->resolveId(Faculty::class, $data['faculty_id']);
        }
        if (array_key_exists('name', $data)) {
            $department->name = trim((string) $data['name']);
            $department->slug = $this->uniqueSlug(Department::class, $department->name, 'faculty_id', $department->faculty_id, $department->id);
        }
        if (array_key_exists('code', $data)) {
            $department->code = strtoupper(trim((string) $data['code']));
        }
        if (array_key_exists('description', $data)) {
            $department->description = $data['description'];
        }
        $department->save();
        $this->activity->log($actor, 'academic.departments.updated', $department, 'Department updated.');

        return $department->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createProgram(array $data, User $actor): Program
    {
        $department = Department::query()->findOrFail($this->resolveId(Department::class, $data['department_id']));
        $program = new Program();
        $program->department_id = $department->id;
        $program->name = trim((string) $data['name']);
        $program->code = strtoupper(trim((string) $data['code']));
        $program->slug = $this->uniqueSlug(Program::class, $program->name, 'department_id', $department->id);
        $program->degree_type = $data['degree_type'] ?? 'Bachelor';
        $program->duration_years = isset($data['duration_years']) && $data['duration_years'] !== null ? (int) $data['duration_years'] : null;
        $program->description = $data['description'] ?? null;
        $program->save();
        $this->activity->log($actor, 'academic.programs.created', $program, 'Program created.', ['departmentId' => $department->public_id]);

        return $program->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateProgram(Program $program, array $data, User $actor): Program
    {
        if (array_key_exists('department_id', $data) && $data['department_id'] !== null) {
            $program->department_id = $this->resolveId(Department::class, $data['department_id']);
        }
        if (array_key_exists('name', $data)) {
            $program->name = trim((string) $data['name']);
            $program->slug = $this->uniqueSlug(Program::class, $program->name, 'department_id', $program->department_id, $program->id);
        }
        if (array_key_exists('code', $data)) {
            $program->code = strtoupper(trim((string) $data['code']));
        }
        if (array_key_exists('degree_type', $data)) {
            $program->degree_type = (string) $data['degree_type'];
        }
        if (array_key_exists('duration_years', $data)) {
            $program->duration_years = $data['duration_years'] !== null ? (int) $data['duration_years'] : null;
        }
        if (array_key_exists('description', $data)) {
            $program->description = $data['description'];
        }
        $program->save();
        $this->activity->log($actor, 'academic.programs.updated', $program, 'Program updated.');

        return $program->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createSession(Institution $institution, array $data, User $actor): AcademicSession
    {
        $this->assertDateOrder($data['starts_on'], $data['ends_on']);
        $isCurrent = filter_var($data['is_current'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($isCurrent) {
            AcademicSession::query()->where('institution_id', $institution->id)->update(['is_current' => false]);
        }

        $session = new AcademicSession();
        $session->institution_id = $institution->id;
        $session->name = trim((string) $data['name']);
        $session->starts_on = $data['starts_on'];
        $session->ends_on = $data['ends_on'];
        $session->status = (string) ($data['status'] ?? 'active');
        $session->is_current = $isCurrent;
        $session->save();
        $this->activity->log($actor, 'academic.sessions.created', $session, 'Academic session created.');

        return $session->fresh('semesters');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateSession(AcademicSession $session, array $data, User $actor): AcademicSession
    {
        $startsOn = array_key_exists('starts_on', $data) ? (string) $data['starts_on'] : $session->starts_on?->format('Y-m-d');
        $endsOn = array_key_exists('ends_on', $data) ? (string) $data['ends_on'] : $session->ends_on?->format('Y-m-d');
        $this->assertDateOrder($startsOn, $endsOn);

        if (array_key_exists('name', $data)) {
            $session->name = trim((string) $data['name']);
        }
        if (array_key_exists('starts_on', $data)) {
            $session->starts_on = $data['starts_on'];
        }
        if (array_key_exists('ends_on', $data)) {
            $session->ends_on = $data['ends_on'];
        }
        if (array_key_exists('status', $data)) {
            $session->status = (string) $data['status'];
        }
        if (array_key_exists('is_current', $data)) {
            $isCurrent = filter_var($data['is_current'], FILTER_VALIDATE_BOOLEAN);
            if ($isCurrent) {
                AcademicSession::query()->where('id', '!=', $session->id)->update(['is_current' => false]);
            }
            $session->is_current = $isCurrent;
        }
        $session->save();
        $this->activity->log($actor, 'academic.sessions.updated', $session, 'Academic session updated.');

        return $session->fresh('semesters');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createSemester(array $data, User $actor): Semester
    {
        $session = AcademicSession::query()->findOrFail($this->resolveId(AcademicSession::class, $data['academic_session_id']));
        $this->assertDateOrder($data['starts_on'], $data['ends_on']);
        $isCurrent = filter_var($data['is_current'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($isCurrent) {
            Semester::query()->update(['is_current' => false]);
        }

        $semester = new Semester();
        $semester->academic_session_id = $session->id;
        $semester->name = trim((string) $data['name']);
        $semester->sequence = (int) $data['sequence'];
        $semester->starts_on = $data['starts_on'];
        $semester->ends_on = $data['ends_on'];
        $semester->is_current = $isCurrent;
        $semester->save();
        $this->activity->log($actor, 'academic.semesters.created', $semester, 'Semester created.', ['sessionId' => $session->public_id]);

        return $semester->fresh('academicSession');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateSemester(Semester $semester, array $data, User $actor): Semester
    {
        $startsOn = array_key_exists('starts_on', $data) ? (string) $data['starts_on'] : $semester->starts_on?->format('Y-m-d');
        $endsOn = array_key_exists('ends_on', $data) ? (string) $data['ends_on'] : $semester->ends_on?->format('Y-m-d');
        $this->assertDateOrder($startsOn, $endsOn);

        if (array_key_exists('academic_session_id', $data) && $data['academic_session_id'] !== null) {
            $semester->academic_session_id = $this->resolveId(AcademicSession::class, $data['academic_session_id']);
        }
        if (array_key_exists('name', $data)) {
            $semester->name = trim((string) $data['name']);
        }
        if (array_key_exists('sequence', $data)) {
            $semester->sequence = (int) $data['sequence'];
        }
        if (array_key_exists('starts_on', $data)) {
            $semester->starts_on = $data['starts_on'];
        }
        if (array_key_exists('ends_on', $data)) {
            $semester->ends_on = $data['ends_on'];
        }
        if (array_key_exists('is_current', $data)) {
            $isCurrent = filter_var($data['is_current'], FILTER_VALIDATE_BOOLEAN);
            if ($isCurrent) {
                Semester::query()->where('id', '!=', $semester->id)->update(['is_current' => false]);
            }
            $semester->is_current = $isCurrent;
        }
        $semester->save();
        $this->activity->log($actor, 'academic.semesters.updated', $semester, 'Semester updated.');

        return $semester->fresh('academicSession');
    }

    private function assertDateOrder(string $startsOn, string $endsOn): void
    {
        if (strtotime($endsOn) <= strtotime($startsOn)) {
            throw ValidationException::withMessages(['ends_on' => 'The end date must be after the start date.']);
        }
    }

    private function resolveId(string $modelClass, mixed $value): int
    {
        if (is_numeric($value)) {
            $model = $modelClass::query()->find((int) $value);
        } else {
            $model = $modelClass::query()->where('public_id', (string) $value)->first();
        }

        if ($model === null) {
            throw ValidationException::withMessages(['reference' => 'The selected academic reference does not exist.']);
        }

        return (int) $model->id;
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function uniqueSlug(string $modelClass, string $name, string $scopeColumn, int $scopeId, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'unit';
        $slug = $base;
        $suffix = 1;

        while ($modelClass::query()
            ->where($scopeColumn, $scopeId)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->where('slug', $slug)
            ->exists()) {
            $slug = $base.'-'.(++$suffix);
        }

        return $slug;
    }
}
