<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CourseStatus;
use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Faculty;
use App\Models\Institution;
use App\Models\Program;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class AcademicStructureController extends Controller
{
    public function index(): JsonResponse
    {
        $institution = Institution::query()
            ->with([
                'faculties' => fn ($query) => $query
                    ->withCount([
                        'courses',
                        'courses as published_courses_count' => fn ($courseQuery) => $courseQuery
                            ->where('status', CourseStatus::Published->value),
                    ])
                    ->orderBy('name'),
                'faculties.departments' => fn ($query) => $query
                    ->withCount([
                        'courses',
                        'courses as published_courses_count' => fn ($courseQuery) => $courseQuery
                            ->where('status', CourseStatus::Published->value),
                    ])
                    ->orderBy('name'),
                'faculties.departments.programs' => fn ($query) => $query
                    ->withCount([
                        'courses',
                        'courses as published_courses_count' => fn ($courseQuery) => $courseQuery
                            ->where('status', CourseStatus::Published->value),
                    ])
                    ->orderBy('name'),
                'academicSessions' => fn ($query) => $query->with('semesters')->orderByDesc('starts_on'),
            ])
            ->orderBy('id')
            ->first();

        $faculties = [];
        if ($institution !== null) {
            $faculties = $institution->faculties->map(function (Faculty $faculty): array {
                return [
                    'id' => $faculty->public_id,
                    'name' => $faculty->name,
                    'code' => $faculty->code,
                    'slug' => $faculty->slug,
                    'description' => $faculty->description,
                    'coursesCount' => (int) $faculty->courses_count,
                    'publishedCoursesCount' => (int) $faculty->published_courses_count,
                    'departments' => $faculty->departments->map(function (Department $department): array {
                        return [
                            'id' => $department->public_id,
                            'name' => $department->name,
                            'code' => $department->code,
                            'slug' => $department->slug,
                            'description' => $department->description,
                            'coursesCount' => (int) $department->courses_count,
                            'publishedCoursesCount' => (int) $department->published_courses_count,
                            'programs' => $department->programs->map(fn (Program $program): array => [
                                'id' => $program->public_id,
                                'name' => $program->name,
                                'code' => $program->code,
                                'slug' => $program->slug,
                                'degreeType' => $program->degree_type,
                                'durationYears' => $program->duration_years,
                                'description' => $program->description,
                                'coursesCount' => (int) $program->courses_count,
                                'publishedCoursesCount' => (int) $program->published_courses_count,
                            ])->all(),
                        ];
                    })->all(),
                ];
            })->all();
        }

        $sessions = $institution !== null
            ? $institution->academicSessions->map(fn (AcademicSession $session): array => [
                'id' => $session->public_id,
                'name' => $session->name,
                'startsOn' => $session->starts_on?->format('Y-m-d'),
                'endsOn' => $session->ends_on?->format('Y-m-d'),
                'status' => $session->status,
                'isCurrent' => (bool) $session->is_current,
                'semesters' => $session->semesters->map(fn ($semester): array => [
                    'id' => $semester->public_id,
                    'name' => $semester->name,
                    'sequence' => (int) $semester->sequence,
                    'startsOn' => $semester->starts_on?->format('Y-m-d'),
                    'endsOn' => $semester->ends_on?->format('Y-m-d'),
                    'isCurrent' => (bool) $semester->is_current,
                ])->all(),
            ])->all()
            : [];

        $publishedCourses = Course::query()->where('status', CourseStatus::Published->value);
        $averageRating = (float) (clone $publishedCourses)
            ->where('reviews_count', '>', 0)
            ->avg('rating_average');

        $summary = [
            'publishedCourses' => (clone $publishedCourses)->count(),
            'totalCourses' => Course::query()->count(),
            'instructors' => User::query()->where('role', 'instructor')->count(),
            'students' => User::query()->where('role', 'student')->count(),
            'enrollments' => Enrollment::query()->count(),
            'faculties' => count($faculties),
            'departments' => array_sum(array_map(
                fn (array $faculty): int => count($faculty['departments']),
                $faculties,
            )),
            'programs' => array_sum(array_map(
                fn (array $faculty): int => array_sum(array_map(
                    fn (array $department): int => count($department['programs']),
                    $faculty['departments'],
                )),
                $faculties,
            )),
            'averageRating' => round($averageRating, 2),
        ];

        $currentSession = collect($sessions)->firstWhere('isCurrent', true) ?? ($sessions[0] ?? null);

        return ApiResponse::success([
            'institution' => $institution !== null ? [
                'id' => $institution->public_id,
                'name' => $institution->name,
                'shortName' => $institution->short_name,
                'slug' => $institution->slug,
                'email' => $institution->email,
                'website' => $institution->website,
                'timezone' => $institution->timezone,
            ] : null,
            'summary' => $summary,
            'currentSession' => $currentSession,
            'faculties' => $faculties,
            'sessions' => $sessions,
        ], 'Academic structure retrieved successfully.');
    }
}
