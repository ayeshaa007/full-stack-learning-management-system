<?php

namespace App\Services;

use App\Models\RolePermission;
use App\Models\User;

class PermissionService
{
    /**
     * The shared demo administrator is read-only and has no access to real
     * accounts, commerce records, governance settings or audit activity.
     *
     * @var list<string>
     */
    private const DEMO_ADMIN_PERMISSIONS = [
        'view_academics',
        'view_grades',
    ];

    /**
     * Check a persisted role permission. Missing rows fall back to the
     * built-in permission matrix so new permissions remain usable until an
     * administrator explicitly configures them.
     */
    public function allows(User $user, string $permission): bool
    {
        if ($user->isDemoAdmin()) {
            return in_array($permission, self::DEMO_ADMIN_PERMISSIONS, true);
        }

        $role = $user->role instanceof \App\Enums\UserRole ? $user->role->value : (string) $user->role;
        $row = RolePermission::query()
            ->where('role', $role)
            ->where('permission', $permission)
            ->first();

        if ($row !== null) {
            return (bool) $row->allowed;
        }

        return in_array($permission, self::defaultsFor($role), true);
    }

    /**
     * @return list<string>
     */
    public static function defaultsFor(string $role): array
    {
        return match ($role) {
            'student' => ['view_academics', 'submit_assignments', 'take_assessments', 'view_grades'],
            'instructor' => [
                'view_academics', 'manage_announcements', 'manage_assignments', 'grade_assignments',
                'manage_assessments', 'grade_assessments', 'manage_attendance', 'manage_gradebook',
                'upload_resources', 'manage_schedules', 'manage_curriculum', 'view_reports',
            ],
            'admin' => [
                'view_academics', 'manage_academics', 'allocate_courses', 'approve_enrollments',
                'manage_calendar', 'manage_roles', 'view_reports', 'view_activity', 'view_grades',
            ],
            default => [],
        };
    }

    /**
     * @return array<string, list<string>>
     */
    public static function catalog(): array
    {
        return [
            'student' => self::defaultsFor('student'),
            'instructor' => self::defaultsFor('instructor'),
            'admin' => self::defaultsFor('admin'),
        ];
    }
}
