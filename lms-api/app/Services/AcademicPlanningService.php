<?php

namespace App\Services;

use App\Models\AcademicCalendarEvent;
use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\AttendanceRecord;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AcademicPlanningService
{
    public function __construct(
        private readonly GradebookService $gradebook,
        private readonly AttendanceService $attendance,
    ) {}

    /**
     * Student semester academic workspace grouped by term.
     *
     * @return array<string, mixed>
     */
    public function workspace(User $student, LearningService $learning): array
    {
        $session = \App\Models\AcademicSession::query()
            ->where('is_current', true)
            ->with(['semesters' => fn ($query) => $query->orderBy('sequence')])
            ->first();
        $semester = $session?->semesters->firstWhere('is_current', true)
            ?? \App\Models\Semester::query()->where('is_current', true)->with('academicSession')->first();

        $enrollments = Enrollment::query()
            ->where('user_id', $student->id)
            ->approved()
            ->with([
                'course.category', 'course.instructor', 'course.faculty', 'course.department',
                'course.program', 'course.semester.academicSession',
            ])
            ->orderByDesc('enrolled_at')
            ->orderByDesc('id')
            ->get();

        $terms = [];
        $allRows = [];
        foreach ($enrollments as $enrollment) {
            $course = $enrollment->course;
            if ($course === null) {
                continue;
            }

            $progress = $learning->progressFor($enrollment, false);
            $credits = (int) ($course->credit_units ?: config('academics.default_credit_units', 3));
            $sem = $course->semester;
            $termKey = $sem?->id ? (string) $sem->id : 'unassigned';
            $termLabel = $sem !== null
                ? trim(($sem->academicSession?->name ? $sem->academicSession->name.' · ' : '').$sem->name)
                : 'Unassigned term';

            if (! isset($terms[$termKey])) {
                $terms[$termKey] = [
                    'key' => $termKey,
                    'label' => $termLabel,
                    'sessionName' => $sem?->academicSession?->name,
                    'semesterName' => $sem?->name,
                    'startsOn' => $sem?->starts_on?->format('Y-m-d'),
                    'endsOn' => $sem?->ends_on?->format('Y-m-d'),
                    'isCurrent' => (bool) ($sem?->is_current || ($session !== null && $sem?->academic_session_id === $session->id && $sem?->is_current)),
                    'sortKey' => $sem?->starts_on?->format('Y-m-d') ?? '9999-12-31',
                    'courses' => [],
                    'creditUnits' => 0,
                    'progressSum' => 0,
                ];
            }

            $row = [
                'enrollmentId' => $enrollment->public_id,
                'enrolledAt' => $enrollment->enrolled_at?->toISOString(),
                'completedAt' => $enrollment->completed_at?->toISOString(),
                'status' => $enrollment->status instanceof \App\Enums\EnrollmentStatus
                    ? $enrollment->status->value
                    : (string) $enrollment->status,
                'course' => [
                    'id' => $course->public_id,
                    'title' => $course->title,
                    'courseCode' => $course->course_code,
                    'creditUnits' => $credits,
                    'thumbnail' => $course->thumbnail,
                    'instructor' => $course->instructor !== null ? [
                        'id' => $course->instructor->public_id,
                        'name' => $course->instructor->name,
                    ] : null,
                    'faculty' => $course->faculty?->name,
                    'department' => $course->department?->name,
                    'program' => $course->program?->name,
                    'semester' => $sem !== null ? [
                        'id' => $sem->public_id,
                        'name' => $sem->name,
                        'session' => $sem->academicSession?->name,
                    ] : null,
                ],
                'progressPercent' => (int) ($progress['progressPercent'] ?? 0),
                'completedLessons' => (int) ($progress['completedLessons'] ?? 0),
                'totalLessons' => (int) ($progress['totalLessons'] ?? 0),
            ];

            $terms[$termKey]['courses'][] = $row;
            $terms[$termKey]['creditUnits'] += $credits;
            $terms[$termKey]['progressSum'] += $row['progressPercent'];
            $allRows[] = $row;
        }

        $termRows = [];
        foreach ($terms as $term) {
            $count = count($term['courses']);
            $term['coursesCount'] = $count;
            $term['averageProgressPercent'] = $count > 0 ? (int) round($term['progressSum'] / $count) : 0;
            unset($term['sortKey'], $term['progressSum']);
            $termRows[] = $term;
        }
        usort($termRows, fn (array $a, array $b): int => strcmp((string) ($b['startsOn'] ?? ''), (string) ($a['startsOn'] ?? '')));

        $totalCredits = array_sum(array_map(fn (array $row): int => (int) $row['course']['creditUnits'], $allRows));
        $totalProgress = count($allRows) > 0
            ? (int) round(array_sum(array_map(fn (array $row): int => (int) $row['progressPercent'], $allRows)) / count($allRows))
            : 0;
        $completedCourses = collect($allRows)->filter(fn (array $row): bool => $row['status'] === 'completed' || $row['progressPercent'] >= 100)->count();

        return [
            'student' => [
                'id' => $student->public_id,
                'name' => $student->name,
                'academicIdentifier' => $student->academic_identifier,
            ],
            'currentSession' => $session !== null ? [
                'id' => $session->public_id,
                'name' => $session->name,
                'startsOn' => $session->starts_on?->format('Y-m-d'),
                'endsOn' => $session->ends_on?->format('Y-m-d'),
            ] : null,
            'currentSemester' => $semester !== null ? [
                'id' => $semester->public_id,
                'name' => $semester->name,
                'sequence' => (int) $semester->sequence,
                'startsOn' => $semester->starts_on?->format('Y-m-d'),
                'endsOn' => $semester->ends_on?->format('Y-m-d'),
                'sessionName' => $semester->academicSession?->name,
            ] : null,
            'summary' => [
                'courses' => count($allRows),
                'terms' => count($termRows),
                'totalCredits' => $totalCredits,
                'completedCourses' => $completedCourses,
                'averageProgressPercent' => $totalProgress,
            ],
            'terms' => $termRows,
        ];
    }

    /**
     * Weekly timetable and next occurrences for a student's approved courses.
     *
     * @return array<string, mixed>
     */
    public function timetable(User $student): array
    {
        $courseIds = $this->approvedCourseIds($student);
        $schedules = ClassSchedule::query()
            ->whereIn('course_id', $courseIds)
            ->with(['course:id,public_id,title,course_code', 'instructor:id,name', 'semester:id,public_id,name'])
            ->orderBy('day_of_week')
            ->orderBy('starts_at')
            ->get();

        $days = [];
        for ($day = 1; $day <= 7; $day++) {
            $days[] = [
                'dayOfWeek' => $day,
                'label' => $this->dayLabel($day),
                'classes' => $schedules
                    ->where('day_of_week', $day)
                    ->map(fn (ClassSchedule $schedule): array => $this->serializeSchedule($schedule))
                    ->values()
                    ->all(),
            ];
        }

        return [
            'days' => $days,
            'upcomingClasses' => $this->upcomingClasses($student),
            'scheduledCourses' => $schedules->pluck('course_id')->unique()->count(),
            'hasSchedule' => $schedules->isNotEmpty(),
        ];
    }

    /**
     * Calendar-feed of academic events, assignment deadlines and assessments.
     *
     * @return array<string, mixed>
     */
    public function calendar(User $student, ?string $from = null, ?string $to = null): array
    {
        $rangeStart = $from !== null && $from !== ''
            ? Carbon::parse($from)->startOfDay()
            : Carbon::now()->startOfMonth();
        $rangeEnd = $to !== null && $to !== ''
            ? Carbon::parse($to)->endOfDay()
            : Carbon::now()->endOfMonth();

        if ($rangeEnd->lessThan($rangeStart)) {
            [$rangeStart, $rangeEnd] = [$rangeEnd->copy()->startOfDay(), $rangeStart->copy()->endOfDay()];
        }

        $courseIds = $this->approvedCourseIds($student);
        $courseTitles = Course::query()->whereIn('id', $courseIds)->pluck('title', 'id');

        $events = collect();

        AcademicCalendarEvent::query()
            ->where('is_published', true)
            ->where(function ($audience): void {
                $audience->whereNull('audience')->orWhereIn('audience', ['all', 'students']);
            })
            ->where(function ($query) use ($courseIds, $rangeStart, $rangeEnd): void {
                $query->whereNull('course_id')->orWhereIn('course_id', $courseIds);
            })
            ->where(function ($query) use ($rangeStart, $rangeEnd): void {
                $query->whereBetween('starts_at', [$rangeStart, $rangeEnd])
                    ->orWhereBetween('ends_at', [$rangeStart, $rangeEnd]);
            })
            ->orderBy('starts_at')
            ->get()
            ->each(function (AcademicCalendarEvent $event) use ($events, $courseTitles): void {
                $events->push([
                    'id' => $event->public_id,
                    'title' => $event->title,
                    'description' => $event->description,
                    'type' => $event->type,
                    'startsAt' => $event->starts_at?->toISOString(),
                    'endsAt' => $event->ends_at?->toISOString(),
                    'allDay' => (bool) $event->all_day,
                    'location' => $event->location,
                    'courseId' => $event->course_id !== null ? Course::query()->whereKey($event->course_id)->value('public_id') : null,
                    'courseTitle' => $event->course_id !== null ? ($courseTitles[$event->course_id] ?? null) : null,
                    'source' => 'calendar',
                ]);
            });

        Assignment::query()
            ->whereIn('course_id', $courseIds)
            ->where('is_published', true)
            ->whereBetween('due_at', [$rangeStart, $rangeEnd])
            ->orderBy('due_at')
            ->get()
            ->each(function (Assignment $assignment) use ($events, $courseTitles): void {
                $coursePublicId = Course::query()->whereKey($assignment->course_id)->value('public_id');
                $events->push([
                    'id' => 'assignment-'.$assignment->public_id,
                    'title' => 'Due: '.$assignment->title,
                    'description' => $assignment->instructions,
                    'type' => 'deadline',
                    'startsAt' => $assignment->due_at?->toISOString(),
                    'endsAt' => $assignment->due_at?->toISOString(),
                    'allDay' => false,
                    'location' => null,
                    'courseId' => $coursePublicId,
                    'courseTitle' => $courseTitles[$assignment->course_id] ?? null,
                    'source' => 'assignment',
                    'referenceId' => $assignment->public_id,
                ]);
            });

        Assessment::query()
            ->whereIn('course_id', $courseIds)
            ->where('status', 'published')
            ->where(function ($query) use ($rangeStart, $rangeEnd): void {
                $query->whereBetween('starts_at', [$rangeStart, $rangeEnd])
                    ->orWhereBetween('ends_at', [$rangeStart, $rangeEnd])
                    ->orWhere(function ($inner) use ($rangeStart, $rangeEnd): void {
                        $inner->whereNull('starts_at')->whereNull('ends_at');
                    });
            })
            ->orderByRaw('COALESCE(starts_at, ends_at) asc')
            ->get()
            ->each(function (Assessment $assessment) use ($events, $courseTitles): void {
                $coursePublicId = Course::query()->whereKey($assessment->course_id)->value('public_id');
                $events->push([
                    'id' => 'assessment-'.$assessment->public_id,
                    'title' => ($assessment->type === 'exam' ? 'Exam: ' : 'Quiz: ').$assessment->title,
                    'description' => $assessment->instructions,
                    'type' => $assessment->type === 'exam' ? 'exam' : 'quiz',
                    'startsAt' => ($assessment->starts_at ?? $assessment->ends_at)?->toISOString(),
                    'endsAt' => $assessment->ends_at?->toISOString(),
                    'allDay' => false,
                    'location' => null,
                    'courseId' => $coursePublicId,
                    'courseTitle' => $courseTitles[$assessment->course_id] ?? null,
                    'source' => 'assessment',
                    'referenceId' => $assessment->public_id,
                ]);
            });

        return [
            'range' => [
                'from' => $rangeStart->format('Y-m-d'),
                'to' => $rangeEnd->format('Y-m-d'),
            ],
            'events' => $events->sortBy('startsAt')->values()->all(),
            'upcomingClasses' => $this->upcomingClasses($student),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function announcements(User $student): array
    {
        $courseIds = $this->approvedCourseIds($student);
        $institutionId = $this->gradebook->institutionIdForUser($student);
        $now = Carbon::now();

        $items = \App\Models\Announcement::query()
            ->with(['author:id,name', 'course:id,public_id,title'])
            ->where(function ($audience): void {
                $audience->whereNull('audience')->orWhere('audience', '!=', 'instructors');
            })
            ->where(function ($query) use ($now): void {
                $query->whereNull('published_at')->orWhere('published_at', '<=', $now);
            })
            ->where(function ($query) use ($courseIds, $institutionId): void {
                $query->whereIn('course_id', $courseIds);
                $query->orWhere(function ($global) use ($institutionId): void {
                    $global->whereNull('course_id');
                    if ($institutionId !== null) {
                        $global->where(function ($institution) use ($institutionId): void {
                            $institution->where('institution_id', $institutionId)->orWhereNull('institution_id');
                        });
                    } else {
                        $global->whereNull('institution_id');
                    }
                });
            })
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (\App\Models\Announcement $announcement): array => [
                'id' => $announcement->public_id,
                'title' => $announcement->title,
                'body' => $announcement->body,
                'isPinned' => (bool) $announcement->is_pinned,
                'audience' => $announcement->audience,
                'publishedAt' => $announcement->published_at?->toISOString(),
                'course' => $announcement->course !== null ? [
                    'id' => $announcement->course->public_id,
                    'title' => $announcement->course->title,
                ] : null,
                'author' => $announcement->author !== null ? [
                    'name' => $announcement->author->name,
                ] : null,
            ])->values()->all();

        return ['items' => $items];
    }

    /**
     * Additional instructor analytics for assessments, assignments and attendance.
     *
     * @return array<string, mixed>
     */
    public function instructorAcademicOverview(User $instructor): array
    {
        $courseIds = Course::query()->where('instructor_id', $instructor->id)->pluck('id');

        $attempts = \App\Models\AssessmentAttempt::query()
            ->whereHas('assessment', fn ($query) => $query->whereIn('course_id', $courseIds))
            ->whereIn('status', ['submitted', 'graded'])
            ->get();
        $gradedAttempts = $attempts->where('status', 'graded');

        $submissions = \App\Models\AssignmentSubmission::query()
            ->whereHas('assignment', fn ($query) => $query->whereIn('course_id', $courseIds))
            ->get();

        $attendanceStats = $this->attendance->calculate(
            AttendanceRecord::query()
                ->whereIn('enrollment_id', Enrollment::query()->whereIn('course_id', $courseIds)->select('id'))
                ->get()
        );

        return [
            'assessments' => [
                'published' => Assessment::query()->whereIn('course_id', $courseIds)->where('status', 'published')->count(),
                'totalAttempts' => $attempts->count(),
                'gradedAttempts' => $gradedAttempts->count(),
                'pendingManualGrading' => $attempts->where('status', 'submitted')->count(),
                'averagePercentage' => $gradedAttempts->isNotEmpty() ? round((float) $gradedAttempts->avg('percentage'), 2) : null,
                'passRate' => $gradedAttempts->isNotEmpty() ? round($gradedAttempts->where('passed', true)->count() / $gradedAttempts->count() * 100, 2) : null,
            ],
            'assignments' => [
                'published' => Assignment::query()->whereIn('course_id', $courseIds)->where('is_published', true)->count(),
                'totalSubmissions' => $submissions->count(),
                'gradedSubmissions' => $submissions->where('status', 'graded')->count(),
                'ungradedSubmissions' => $submissions->where('status', '!=', 'graded')->count(),
            ],
            'attendance' => $attendanceStats,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSchedule(ClassSchedule $schedule): array
    {
        return [
            'id' => $schedule->public_id,
            'courseId' => $schedule->course?->public_id,
            'courseTitle' => $schedule->course?->title,
            'courseCode' => $schedule->course?->course_code,
            'instructor' => $schedule->instructor?->name,
            'dayOfWeek' => (int) $schedule->day_of_week,
            'startsAt' => substr((string) $schedule->starts_at, 0, 5),
            'endsAt' => substr((string) $schedule->ends_at, 0, 5),
            'room' => $schedule->room,
            'building' => $schedule->building,
            'mode' => $schedule->mode,
            'notes' => $schedule->notes,
            'semester' => $schedule->semester !== null ? [
                'id' => $schedule->semester->public_id,
                'name' => $schedule->semester->name,
            ] : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function upcomingClasses(User $student): array
    {
        $courseIds = $this->approvedCourseIds($student);
        $schedules = ClassSchedule::query()
            ->whereIn('course_id', $courseIds)
            ->with(['course:id,public_id,title,course_code', 'instructor:id,name', 'semester:id,public_id,name'])
            ->get();

        $occurrences = [];
        $today = Carbon::now()->startOfDay();
        for ($offset = 0; $offset < 7; $offset++) {
            $date = $today->copy()->addDays($offset);
            $isoDay = $date->dayOfWeekIso;
            foreach ($schedules->where('day_of_week', $isoDay) as $schedule) {
                $startTime = substr((string) $schedule->starts_at, 0, 5);
                $startsAt = Carbon::parse($date->format('Y-m-d').' '.$startTime);
                if ($startsAt->lessThan(Carbon::now())) {
                    continue;
                }
                $occurrences[] = array_merge($this->serializeSchedule($schedule), [
                    'date' => $date->format('Y-m-d'),
                    'startsAtDateTime' => $startsAt->toISOString(),
                    'endsAtDateTime' => Carbon::parse($date->format('Y-m-d').' '.substr((string) $schedule->ends_at, 0, 5))->toISOString(),
                ]);
            }
        }

        usort($occurrences, fn (array $a, array $b): int => strcmp($a['startsAtDateTime'], $b['startsAtDateTime']));

        return array_slice($occurrences, 0, 12);
    }

    /**
     * @return list<int>
     */
    private function approvedCourseIds(User $student): array
    {
        return Enrollment::query()
            ->where('user_id', $student->id)
            ->approved()
            ->pluck('course_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    private function dayLabel(int $day): string
    {
        return match ($day) {
            1 => 'Monday',
            2 => 'Tuesday',
            3 => 'Wednesday',
            4 => 'Thursday',
            5 => 'Friday',
            6 => 'Saturday',
            default => 'Sunday',
        };
    }
}
