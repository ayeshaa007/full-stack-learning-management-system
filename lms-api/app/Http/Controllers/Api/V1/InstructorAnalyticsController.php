<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\EnrollmentStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Services\AcademicPlanningService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InstructorAnalyticsController extends Controller
{
    public function show(Request $request, AcademicPlanningService $planning): JsonResponse
    {
        $instructor = $request->user();

        $courses = Course::query()
            ->where('instructor_id', $instructor->id)
            ->with(['category', 'faculty', 'department', 'program', 'semester.academicSession'])
            ->withCount(['modules as modules_count', 'lessons as lessons_count'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $courseIds = $courses->pluck('id')->all();
        $currency = strtoupper((string) config('commerce.currency', 'USD'));

        $revenueByCourse = [];
        if ($courseIds !== []) {
            $revenueByCourse = Payment::query()
                ->join('orders', 'orders.id', '=', 'payments.order_id')
                ->where('payments.status', PaymentStatus::Succeeded->value)
                ->where('payments.currency', $currency)
                ->whereIn('orders.course_id', $courseIds)
                ->groupBy('orders.course_id')
                ->selectRaw('orders.course_id as course_id, COALESCE(SUM(payments.amount_cents), 0) as revenue_cents')
                ->pluck('revenue_cents', 'course_id')
                ->map(fn ($value): int => (int) $value)
                ->all();
        }

        $enrollments = $courseIds === []
            ? collect()
            : Enrollment::query()
                ->whereIn('course_id', $courseIds)
                ->with(['user:id,name,email', 'course:id,title'])
                ->withCount('lessonCompletions')
                ->orderByDesc('enrolled_at')
                ->orderByDesc('id')
                ->get();

        $lessonsByCourse = $courses->pluck('lessons_count', 'id');
        $enrollmentStats = [];
        foreach ($enrollments as $enrollment) {
            $courseId = (int) $enrollment->course_id;
            $enrollmentStats[$courseId] ??= [
                'total' => 0,
                'active' => 0,
                'completed' => 0,
                'completionSum' => 0,
            ];

            $totalLessons = (int) ($lessonsByCourse[$courseId] ?? 0);
            $completedLessons = (int) ($enrollment->lesson_completions_count ?? 0);
            $percent = $totalLessons > 0 ? (int) round(min(1, $completedLessons / $totalLessons) * 100) : 0;
            $status = $enrollment->status instanceof EnrollmentStatus
                ? $enrollment->status->value
                : (string) $enrollment->status;

            $enrollmentStats[$courseId]['total']++;
            $enrollmentStats[$courseId]['completionSum'] += $percent;
            if ($status === EnrollmentStatus::Completed->value) {
                $enrollmentStats[$courseId]['completed']++;
            } else {
                $enrollmentStats[$courseId]['active']++;
            }
        }

        $courseItems = $courses->map(function (Course $course) use ($enrollmentStats, $revenueByCourse): array {
            $stats = $enrollmentStats[$course->id] ?? ['total' => 0, 'active' => 0, 'completed' => 0, 'completionSum' => 0];
            $status = $course->status instanceof \App\Enums\CourseStatus
                ? $course->status->value
                : (string) $course->status;

            return [
                'id' => $course->public_id,
                'title' => $course->title,
                'status' => $status,
                'priceCents' => (int) $course->price_cents,
                'currency' => strtoupper((string) config('commerce.currency', 'USD')),
                'category' => $course->category !== null ? [
                    'id' => $course->category->id,
                    'name' => $course->category->name,
                    'slug' => $course->category->slug,
                ] : null,
                'modulesCount' => (int) $course->modules_count,
                'lessonsCount' => (int) $course->lessons_count,
                'averageRating' => round((float) ($course->rating_average ?? 0), 2),
                'reviewsCount' => (int) ($course->reviews_count ?? 0),
                'enrollmentsCount' => $stats['total'],
                'activeEnrollments' => $stats['active'],
                'completedEnrollments' => $stats['completed'],
                'averageProgressPercent' => $stats['total'] > 0 ? (int) round($stats['completionSum'] / $stats['total']) : 0,
                'revenueCents' => (int) ($revenueByCourse[$course->id] ?? 0),
                'courseCode' => $course->course_code,
                'creditUnits' => $course->credit_units !== null ? (int) $course->credit_units : null,
                'faculty' => $course->faculty !== null ? ['id' => $course->faculty->public_id, 'name' => $course->faculty->name, 'code' => $course->faculty->code] : null,
                'department' => $course->department !== null ? ['id' => $course->department->public_id, 'name' => $course->department->name, 'code' => $course->department->code] : null,
                'program' => $course->program !== null ? ['id' => $course->program->public_id, 'name' => $course->program->name, 'code' => $course->program->code] : null,
                'semester' => $course->semester !== null ? [
                    'id' => $course->semester->public_id,
                    'name' => $course->semester->name,
                    'sequence' => (int) $course->semester->sequence,
                    'session' => $course->semester->academicSession !== null
                        ? ['id' => $course->semester->academicSession->public_id, 'name' => $course->semester->academicSession->name]
                        : null,
                ] : null,
            ];
        })->values()->all();

        $students = $enrollments->map(function (Enrollment $enrollment) use ($lessonsByCourse): array {
            $courseId = (int) $enrollment->course_id;
            $totalLessons = (int) ($lessonsByCourse[$courseId] ?? 0);
            $completedLessons = (int) ($enrollment->lesson_completions_count ?? 0);
            $status = $enrollment->status instanceof EnrollmentStatus
                ? $enrollment->status->value
                : (string) $enrollment->status;

            return [
                'enrollmentId' => $enrollment->public_id,
                'studentName' => $enrollment->user?->name ?? 'Student',
                'studentEmail' => $enrollment->user?->email ?? '',
                'courseId' => $enrollment->course?->public_id,
                'courseTitle' => $enrollment->course?->title ?? 'Course',
                'enrolledAt' => $enrollment->enrolled_at?->toISOString(),
                'completedAt' => $enrollment->completed_at?->toISOString(),
                'status' => $status,
                'completedLessons' => $completedLessons,
                'totalLessons' => $totalLessons,
                'progressPercent' => $totalLessons > 0
                    ? (int) round(min(1, $completedLessons / $totalLessons) * 100)
                    : 0,
            ];
        })->values()->all();

        $uniqueStudents = $enrollments->pluck('user_id')->unique()->count();
        $totalEnrollments = count($students);
        $totalRevenueCents = array_sum(array_map(fn (array $course): int => $course['revenueCents'], $courseItems));

        return ApiResponse::success([
            'stats' => [
                'totalCourses' => count($courseItems),
                'publishedCourses' => count(array_filter($courseItems, fn (array $course): bool => $course['status'] === 'published')),
                'draftCourses' => count(array_filter($courseItems, fn (array $course): bool => $course['status'] === 'draft')),
                'totalModules' => array_sum(array_map(fn (array $course): int => $course['modulesCount'], $courseItems)),
                'totalLessons' => array_sum(array_map(fn (array $course): int => $course['lessonsCount'], $courseItems)),
                'totalEnrollments' => $totalEnrollments,
                'uniqueStudents' => $uniqueStudents,
                'completedEnrollments' => count(array_filter($students, fn (array $student): bool => $student['status'] === 'completed')),
                'totalRevenueCents' => (int) $totalRevenueCents,
                'currency' => $currency,
            ],
            'courses' => $courseItems,
            'students' => $students,
            'recentStudents' => array_slice($students, 0, 8),
            'academics' => $planning->instructorAcademicOverview($instructor),
        ], 'Instructor analytics retrieved successfully.');
    }
}
