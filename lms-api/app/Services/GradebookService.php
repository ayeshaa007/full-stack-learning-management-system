<?php

namespace App\Services;

use App\Models\AssessmentAttempt;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\Course;
use App\Models\CourseGrade;
use App\Models\Enrollment;
use App\Models\GradeScaleEntry;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GradebookService
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly ActivityLogService $activity,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function gradeForScore(float $scorePercent, ?int $institutionId = null): array
    {
        $score = max(0, min(100, $scorePercent));
        $entries = $this->scaleEntries($institutionId);
        $matched = $entries->first(fn (GradeScaleEntry $entry): bool => $score >= (float) $entry->min_percent && $score <= (float) $entry->max_percent)
            ?? $entries->sortByDesc('min_percent')->first(fn (GradeScaleEntry $entry): bool => $score >= (float) $entry->min_percent)
            ?? $entries->last();

        return [
            'letter' => $matched?->letter ?? ($score >= 60 ? 'P' : 'F'),
            'points' => (float) ($matched?->grade_points ?? 0.0),
            'passing' => (bool) ($matched?->is_passing ?? $score >= 60),
        ];
    }

    /**
     * @return Collection<int, GradeScaleEntry>
     */
    public function scaleEntries(?int $institutionId = null): Collection
    {
        if ($institutionId !== null) {
            $specific = GradeScaleEntry::query()
                ->where('institution_id', $institutionId)
                ->orderBy('sort_order')
                ->orderByDesc('min_percent')
                ->get();
            if ($specific->isNotEmpty()) {
                return $specific;
            }
        }

        $global = GradeScaleEntry::query()
            ->whereNull('institution_id')
            ->orderBy('sort_order')
            ->orderByDesc('min_percent')
            ->get();

        if ($global->isNotEmpty()) {
            return $global;
        }

        return collect(config('academics.grade_boundaries', []))->map(function (array $row, int $index): GradeScaleEntry {
            $entry = new GradeScaleEntry();
            $entry->forceFill([
                'institution_id' => null,
                'letter' => $row['letter'],
                'min_percent' => $row['min'],
                'max_percent' => $row['max'],
                'grade_points' => $row['points'],
                'is_passing' => $row['passing'],
                'sort_order' => $index,
            ]);

            return $entry;
        });
    }

    public function institutionIdForUser(User $user): ?int
    {
        $user->loadMissing(['program.department.faculty', 'faculty', 'department.faculty']);

        return $user->program?->department?->faculty?->institution_id
            ?? $user->faculty?->institution_id
            ?? $user->department?->faculty?->institution_id;
    }

    /**
     * Persist an instructor's draft or finalized course grade.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveCourseGrade(Enrollment $enrollment, array $data, User $instructor): CourseGrade
    {
        return DB::transaction(function () use ($enrollment, $data, $instructor): CourseGrade {
            $locked = Enrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
            $locked->load(['course', 'user']);

            if (! $locked->isApproved()) {
                throw ValidationException::withMessages([
                    'enrollment' => 'Only approved enrollments can receive a course grade.',
                ]);
            }

            $existing = CourseGrade::query()->where('enrollment_id', $locked->id)->lockForUpdate()->first();
            if ($existing !== null && $existing->status === 'finalized') {
                throw ValidationException::withMessages([
                    'grade' => 'This course grade has been finalized and is locked.',
                ]);
            }

            $score = round((float) $data['score_percent'], 2);
            $institutionId = $this->institutionIdForUser($locked->user);
            $grade = $this->gradeForScore($score, $institutionId);
            $creditUnits = $locked->course?->credit_units
                ? (int) $locked->course->credit_units
                : (int) config('academics.default_credit_units', 3);
            $finalize = (bool) ($data['finalize'] ?? false);

            $courseGrade = $existing ?? new CourseGrade();
            $courseGrade->enrollment_id = $locked->id;
            $courseGrade->user_id = $locked->user_id;
            $courseGrade->course_id = $locked->course_id;
            $courseGrade->score_percent = $score;
            $courseGrade->letter_grade = $grade['letter'];
            $courseGrade->grade_points = $grade['points'];
            $courseGrade->credit_units = $creditUnits;
            $courseGrade->remarks = isset($data['remarks']) && trim((string) $data['remarks']) !== ''
                ? trim((string) $data['remarks'])
                : null;
            $courseGrade->graded_by = $instructor->id;
            $courseGrade->status = $finalize ? 'finalized' : 'draft';
            $courseGrade->finalized_by = $finalize ? $instructor->id : null;
            $courseGrade->finalized_at = $finalize ? now() : null;
            $courseGrade->save();

            $this->activity->log(
                $instructor,
                $finalize ? 'grade.finalized' : 'grade.drafted',
                $courseGrade,
                $finalize ? 'Course grade finalized.' : 'Course grade saved as draft.',
                [
                    'courseId' => $locked->course?->public_id,
                    'studentId' => $locked->user?->public_id,
                    'scorePercent' => $score,
                ],
            );

            return $courseGrade->fresh(['course', 'student', 'enrollment']);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeGrade(CourseGrade $grade): array
    {
        return [
            'id' => $grade->public_id,
            'enrollmentId' => $grade->enrollment?->public_id,
            'status' => $grade->status,
            'scorePercent' => $grade->score_percent !== null ? round((float) $grade->score_percent, 2) : null,
            'letterGrade' => $grade->letter_grade,
            'gradePoints' => $grade->grade_points !== null ? round((float) $grade->grade_points, 2) : null,
            'creditUnits' => (int) $grade->credit_units,
            'remarks' => $grade->remarks,
            'gradedBy' => $grade->grader?->name ?? null,
            'finalizedAt' => $grade->finalized_at?->toISOString(),
            'updatedAt' => $grade->updated_at?->toISOString(),
        ];
    }

    /**
     * Student academic performance: finalized grades drive GPA and credit
     * totals; pending grades are counted and listed without exposing drafts.
     *
     * @return array<string, mixed>
     */
    public function performanceFor(User $student): array
    {
        $institutionId = $this->institutionIdForUser($student);
        $enrollments = Enrollment::query()
            ->where('user_id', $student->id)
            ->approved()
            ->with(['course.semester.academicSession', 'courseGrade.grader'])
            ->orderBy('id')
            ->get();

        $courses = [];
        $terms = [];

        foreach ($enrollments as $enrollment) {
            $course = $enrollment->course;
            if ($course === null) {
                continue;
            }

            $grade = $enrollment->courseGrade;
            $finalized = $grade !== null && $grade->status === 'finalized' && $grade->score_percent !== null;
            $credits = $grade?->credit_units
                ? (int) $grade->credit_units
                : (int) ($course->credit_units ?: config('academics.default_credit_units', 3));
            $semester = $course->semester;
            $termKey = $semester?->id ? (string) $semester->id : 'unassigned';
            $termLabel = $semester !== null
                ? trim(($semester->academicSession?->name ? $semester->academicSession->name.' · ' : '').$semester->name)
                : 'Unassigned term';
            $termStartsOn = $semester?->starts_on?->format('Y-m-d') ?? '9999-12-31';

            if (! isset($terms[$termKey])) {
                $terms[$termKey] = [
                    'key' => $termKey,
                    'label' => $termLabel,
                    'startsOn' => $semester?->starts_on?->format('Y-m-d'),
                    'endsOn' => $semester?->ends_on?->format('Y-m-d'),
                    'sortKey' => $termStartsOn,
                    'courses' => [],
                ];
            }

            $row = [
                'enrollmentId' => $enrollment->public_id,
                'course' => [
                    'id' => $course->public_id,
                    'title' => $course->title,
                    'courseCode' => $course->course_code,
                    'creditUnits' => $credits,
                ],
                'term' => [
                    'key' => $termKey,
                    'label' => $termLabel,
                ],
                'enrollmentStatus' => $enrollment->status instanceof \App\Enums\EnrollmentStatus
                    ? $enrollment->status->value
                    : (string) $enrollment->status,
                'status' => $finalized ? 'finalized' : 'pending',
                'scorePercent' => $finalized ? round((float) $grade->score_percent, 2) : null,
                'letterGrade' => $finalized ? $grade->letter_grade : null,
                'gradePoints' => $finalized ? round((float) $grade->grade_points, 2) : null,
                'passing' => $finalized ? ($grade->grade_points > 0) : null,
                'remarks' => $finalized ? $grade->remarks : null,
                'finalizedAt' => $finalized ? $grade->finalized_at?->toISOString() : null,
            ];

            $courses[] = $row;
            $terms[$termKey]['courses'][] = $row;
        }

        $termRows = [];
        $totalCredits = 0;
        $gradedCredits = 0;
        $earnedCredits = 0;
        $qualityPoints = 0.0;
        $finalizedCount = 0;
        $pendingCount = 0;
        $scoreSum = 0.0;

        foreach ($courses as $courseRow) {
            $totalCredits += (int) $courseRow['course']['creditUnits'];
            if ($courseRow['status'] === 'finalized') {
                $finalizedCount++;
                $credits = (int) $courseRow['course']['creditUnits'];
                $points = (float) $courseRow['gradePoints'];
                $gradedCredits += $credits;
                $qualityPoints += $points * $credits;
                $scoreSum += (float) $courseRow['scorePercent'] * $credits;
                if ($points > 0) {
                    $earnedCredits += $credits;
                }
            } else {
                $pendingCount++;
            }
        }

        foreach ($terms as $term) {
            $termGraded = 0;
            $termCredits = 0;
            $termQuality = 0.0;
            $termScore = 0.0;
            foreach ($term['courses'] as $row) {
                if ($row['status'] === 'finalized') {
                    $termGraded++;
                    $credits = (int) $row['course']['creditUnits'];
                    $termCredits += $credits;
                    $termQuality += (float) $row['gradePoints'] * $credits;
                    $termScore += (float) $row['scorePercent'] * $credits;
                }
            }
            unset($term['sortKey']);
            $term['courseCount'] = count($term['courses']);
            $term['gradedCourses'] = $termGraded;
            $term['credits'] = $termCredits;
            $term['averageScore'] = $termCredits > 0 ? round($termScore / $termCredits, 2) : null;
            $term['gpa'] = $termCredits > 0 ? round($termQuality / $termCredits, 2) : null;
            $termRows[] = $term;
        }

        usort($termRows, fn (array $a, array $b): int => strcmp((string) ($a['startsOn'] ?? '9999-12-31'), (string) ($b['startsOn'] ?? '9999-12-31')));

        return [
            'gpaScale' => 4.0,
            'rules' => [
                'gpa' => 'Cumulative GPA = sum(grade points × credit units) ÷ sum(credit units) for finalized grades only.',
                'credits' => 'Courses without an explicit credit unit value use '.config('academics.default_credit_units', 3).' credits.',
                'visibility' => 'Draft grades stay hidden until the instructor finalizes them.',
            ],
            'summary' => [
                'cumulativeGpa' => $gradedCredits > 0 ? round($qualityPoints / $gradedCredits, 2) : null,
                'averageScore' => $gradedCredits > 0 ? round($scoreSum / $gradedCredits, 2) : null,
                'totalCredits' => $totalCredits,
                'gradedCredits' => $gradedCredits,
                'earnedCredits' => $earnedCredits,
                'qualityPoints' => round($qualityPoints, 2),
                'finalizedCourses' => $finalizedCount,
                'pendingCourses' => $pendingCount,
                'totalCourses' => count($courses),
            ],
            'gradeScale' => $this->scaleEntries($institutionId)->map(fn (GradeScaleEntry $entry): array => [
                'letter' => $entry->letter,
                'minPercent' => (float) $entry->min_percent,
                'maxPercent' => (float) $entry->max_percent,
                'gradePoints' => (float) $entry->grade_points,
                'isPassing' => (bool) $entry->is_passing,
            ])->values()->all(),
            'terms' => $termRows,
            'courses' => $courses,
            'trend' => collect($termRows)
                ->filter(fn (array $term): bool => $term['gpa'] !== null)
                ->map(fn (array $term): array => ['label' => $term['label'], 'value' => $term['gpa']])
                ->values()
                ->all(),
        ];
    }

    /**
     * Instructor gradebook with component summaries and suggested scores.
     *
     * @return array<string, mixed>
     */
    public function gradebookFor(Course $course): array
    {
        $course->loadMissing('semester.academicSession');
        $attendanceSummary = $this->attendance->courseSummary($course);
        $attendanceByEnrollment = collect($attendanceSummary['students'])->keyBy('enrollmentId');

        $enrollments = Enrollment::query()
            ->where('course_id', $course->id)
            ->approved()
            ->with(['user', 'courseGrade.grader'])
            ->orderBy('id')
            ->get();

        $assignments = $course->assignments()->with('submissions')->get();
        $assessments = $course->assessments()->with(['attempts' => function ($query): void {
            $query->where('status', 'graded');
        }])->get();

        $weights = config('academics.gradebook_weights', ['assignments' => 40, 'assessments' => 40, 'attendance' => 20]);

        $students = $enrollments->map(function (Enrollment $enrollment) use ($assignments, $assessments, $attendanceByEnrollment, $weights): array {
            $assignmentPercents = [];
            foreach ($assignments as $assignment) {
                $submission = $assignment->submissions->firstWhere('user_id', $enrollment->user_id);
                if ($submission !== null && $submission->score !== null && (float) $assignment->max_score > 0) {
                    $assignmentPercents[] = ((float) $submission->score / (float) $assignment->max_score) * 100;
                }
            }

            $assessmentPercents = [];
            foreach ($assessments as $assessment) {
                $attempts = $assessment->attempts->where('user_id', $enrollment->user_id);
                if ($attempts->isNotEmpty()) {
                    $assessmentPercents[] = (float) $attempts->max('percentage');
                }
            }

            $assignmentAverage = $assignmentPercents !== [] ? round(array_sum($assignmentPercents) / count($assignmentPercents), 2) : null;
            $assessmentAverage = $assessmentPercents !== [] ? round(array_sum($assessmentPercents) / count($assessmentPercents), 2) : null;
            $attendanceRow = $attendanceByEnrollment->get($enrollment->public_id);
            $attendancePercent = $attendanceRow['stats']['percentage'] ?? null;

            $components = [
                'assignments' => $assignmentAverage,
                'assessments' => $assessmentAverage,
                'attendance' => $attendancePercent,
            ];

            $weightedSum = 0.0;
            $weightTotal = 0.0;
            foreach ($components as $key => $value) {
                if ($value !== null) {
                    $weight = (float) ($weights[$key] ?? 0);
                    $weightedSum += (float) $value * $weight;
                    $weightTotal += $weight;
                }
            }
            $suggested = $weightTotal > 0 ? round($weightedSum / $weightTotal, 2) : null;

            return [
                'enrollmentId' => $enrollment->public_id,
                'student' => [
                    'id' => $enrollment->user?->public_id,
                    'name' => $enrollment->user?->name,
                    'email' => $enrollment->user?->email,
                ],
                'enrollmentStatus' => $enrollment->status instanceof \App\Enums\EnrollmentStatus
                    ? $enrollment->status->value
                    : (string) $enrollment->status,
                'components' => [
                    'assignmentsAverage' => $assignmentAverage,
                    'assessmentsAverage' => $assessmentAverage,
                    'attendancePercent' => $attendancePercent,
                    'suggestedScore' => $suggested,
                ],
                'grade' => $enrollment->courseGrade !== null
                    ? $this->serializeGrade($enrollment->courseGrade->setRelation('enrollment', $enrollment))
                    : null,
            ];
        })->values()->all();

        $finalized = collect($students)->filter(fn (array $row): bool => ($row['grade']['status'] ?? null) === 'finalized');

        return [
            'course' => [
                'id' => $course->public_id,
                'title' => $course->title,
                'courseCode' => $course->course_code,
                'creditUnits' => $course->credit_units ?: (int) config('academics.default_credit_units', 3),
            ],
            'weights' => $weights,
            'summary' => [
                'students' => count($students),
                'finalized' => $finalized->count(),
                'pending' => count($students) - $finalized->count(),
                'averageFinalizedScore' => $finalized->isNotEmpty()
                    ? round($finalized->avg(fn (array $row): float => (float) $row['grade']['scorePercent']), 2)
                    : null,
            ],
            'students' => $students,
        ];
    }
}
