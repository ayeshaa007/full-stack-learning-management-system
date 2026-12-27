<?php

namespace App\Support;

use App\Models\AcademicSession;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseAnswer;
use App\Models\CourseModule;
use App\Models\CourseQuestion;
use App\Models\CourseReview;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Faculty;
use App\Models\Institution;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;

final class DemoPortfolioReport
{
    /**
     * Safe, read-only environment snapshot for pre/post-seed verification.
     * No passwords, tokens or private configuration values are included.
     *
     * @return array<string, mixed>
     */
    public static function snapshot(): array
    {
        $demoEmails = User::demoEmails();
        $demoIds = User::demoAccountIds();
        $demoUsers = User::query()
            ->whereIn('email', $demoEmails)
            ->orderBy('email')
            ->get(['id', 'email', 'role', 'is_active'])
            ->map(fn (User $user): array => [
                'email' => $user->email,
                'role' => $user->role instanceof \App\Enums\UserRole ? $user->role->value : (string) $user->role,
                'active' => $user->isActive(),
            ])
            ->values()
            ->all();

        return [
            'users' => [
                'total' => User::query()->count(),
                'students' => User::query()->where('role', 'student')->count(),
                'instructors' => User::query()->where('role', 'instructor')->count(),
                'admins' => User::query()->where('role', 'admin')->count(),
                'demoAccounts' => $demoUsers,
            ],
            'categories' => Category::query()->count(),
            'courses' => [
                'total' => Course::query()->count(),
                'published' => Course::query()->where('status', 'published')->count(),
                'demo' => $demoIds === [] ? 0 : Course::query()->whereIn('instructor_id', $demoIds)->count(),
            ],
            'modules' => CourseModule::query()->count(),
            'lessons' => Lesson::query()->count(),
            'enrollments' => Enrollment::query()->count(),
            'lessonCompletions' => LessonCompletion::query()->count(),
            'reviews' => CourseReview::query()->count(),
            'questions' => CourseQuestion::query()->count(),
            'answers' => CourseAnswer::query()->count(),
            'orders' => Order::query()->count(),
            'payments' => Payment::query()->count(),
            'certificates' => Certificate::query()->count(),
            'academic' => [
                'institutions' => Institution::query()->count(),
                'faculties' => Faculty::query()->count(),
                'departments' => Department::query()->count(),
                'programs' => Program::query()->count(),
                'sessions' => AcademicSession::query()->count(),
                'semesters' => Semester::query()->count(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, mixed>
     */
    public static function delta(array $before, array $after): array
    {
        $delta = [];

        foreach ($after as $key => $value) {
            if (is_array($value) && isset($before[$key]) && is_array($before[$key]) && $key !== 'demoAccounts') {
                $delta[$key] = self::delta($before[$key], $value);
                continue;
            }

            if (is_int($value) && is_int($before[$key] ?? null)) {
                $delta[$key] = $value - $before[$key];
            }
        }

        return $delta;
    }
}
