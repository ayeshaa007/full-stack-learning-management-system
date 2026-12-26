<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\AssessmentAttempt;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\Course;
use App\Models\CourseGrade;
use App\Models\Enrollment;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AcademicAnalyticsService
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly GradebookService $gradebook,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $enrollments = Enrollment::query()->get(['id', 'approval_status', 'course_id', 'user_id']);
        $approved = $enrollments->where('approval_status', 'approved');
        $courseGrades = CourseGrade::query()->with('course:id,public_id,title,course_code,credit_units')->get();
        $finalized = $courseGrades->where('status', 'finalized');
        $gradedCredits = $finalized->sum(fn (CourseGrade $grade): int => (int) $grade->credit_units);
        $qualityPoints = $finalized->sum(fn (CourseGrade $grade): float => (float) $grade->grade_points * (int) $grade->credit_units);

        $attempts = AssessmentAttempt::query()
            ->with('assessment:id,course_id,public_id')
            ->whereIn('status', ['submitted', 'graded'])
            ->get();
        $gradedAttempts = $attempts->where('status', 'graded');

        $submissions = AssignmentSubmission::query()->get();
        $attendanceAll = AttendanceRecord::query()->get(['status']);
        $attendanceStats = $this->attendance->calculate($attendanceAll);

        $recordsByEnrollment = AttendanceRecord::query()->get(['enrollment_id', 'status'])->groupBy('enrollment_id');
        $threshold = (float) config('academics.attendance.warning_threshold', 75.0);
        $warningStudents = 0;
        foreach ($recordsByEnrollment as $records) {
            $stats = $this->attendance->calculate($records);
            if ($stats['percentage'] !== null && $stats['percentage'] < $threshold) {
                $warningStudents++;
            }
        }

        $enrollmentByProgram = Program::query()
            ->with('department:id,name,faculty_id')
            ->orderBy('name')
            ->get()
            ->map(function (Program $program) use ($enrollments): array {
                $courseIds = Course::query()->where('program_id', $program->id)->pluck('id');
                $programEnrollments = $enrollments->whereIn('course_id', $courseIds);

                return [
                    'programId' => $program->public_id,
                    'program' => $program->name,
                    'code' => $program->code,
                    'department' => $program->department?->name,
                    'approved' => $programEnrollments->where('approval_status', 'approved')->count(),
                    'pending' => $programEnrollments->where('approval_status', 'pending')->count(),
                    'rejected' => $programEnrollments->where('approval_status', 'rejected')->count(),
                ];
            })->values()->all();

        $coursePerformance = Course::query()
            ->with(['program:id,name', 'semester:id,name'])
            ->orderBy('title')
            ->get()
            ->map(function (Course $course) use ($approved, $finalized, $gradedAttempts, $submissions): array {
                $courseApproved = $approved->where('course_id', $course->id)->count();
                $courseGradesFinalized = $finalized->where('course_id', $course->id);
                $courseAttempts = $gradedAttempts->filter(fn (AssessmentAttempt $attempt): bool => (int) ($attempt->assessment?->course_id ?? 0) === $course->id);

                $courseAttendance = $this->attendance->calculate(
                    AttendanceRecord::query()
                        ->whereIn('enrollment_id', Enrollment::query()->where('course_id', $course->id)->select('id'))
                        ->get()
                );

                $publishedAssignments = $course->assignments()->where('is_published', true)->count();
                $assignmentSubmissions = AssignmentSubmission::query()
                    ->whereHas('assignment', fn ($query) => $query->where('course_id', $course->id))
                    ->get();

                return [
                    'courseId' => $course->public_id,
                    'course' => $course->title,
                    'courseCode' => $course->course_code,
                    'program' => $course->program?->name,
                    'semester' => $course->semester?->name,
                    'approvedEnrollments' => $courseApproved,
                    'gradedCount' => $courseGradesFinalized->count(),
                    'averageScore' => $courseGradesFinalized->isNotEmpty() ? round((float) $courseGradesFinalized->avg('score_percent'), 2) : null,
                    'averageGpaPoints' => $courseGradesFinalized->isNotEmpty() ? round((float) $courseGradesFinalized->avg('grade_points'), 2) : null,
                    'attendancePercent' => $courseAttendance['percentage'],
                    'assignmentCompletionPercent' => $courseApproved > 0 && $publishedAssignments > 0
                        ? round(min(100, ($assignmentSubmissions->count() / ($courseApproved * $publishedAssignments)) * 100), 2)
                        : null,
                    'assessmentAveragePercent' => $courseAttempts->isNotEmpty() ? round((float) $courseAttempts->avg('percentage'), 2) : null,
                    'assessmentPassRate' => $courseAttempts->isNotEmpty()
                        ? round($courseAttempts->where('passed', true)->count() / $courseAttempts->count() * 100, 2)
                        : null,
                ];
            })->values()->all();

        $gradeDistribution = $finalized
            ->groupBy('letter_grade')
            ->map(fn ($rows, $letter): array => ['letter' => (string) $letter, 'count' => $rows->count()])
            ->sortBy('letter')
            ->values()
            ->all();

        return [
            'structure' => [
                'faculties' => Faculty::query()->count(),
                'departments' => \App\Models\Department::query()->count(),
                'programs' => Program::query()->count(),
                'sessions' => AcademicSession::query()->count(),
                'semesters' => Semester::query()->count(),
            ],
            'users' => [
                'students' => User::query()->where('role', 'student')->count(),
                'instructors' => User::query()->where('role', 'instructor')->count(),
                'admins' => User::query()->where('role', 'admin')->count(),
            ],
            'courses' => [
                'total' => Course::query()->count(),
                'published' => Course::query()->where('status', 'published')->count(),
                'allocatedToProgram' => Course::query()->whereNotNull('program_id')->count(),
            ],
            'enrollments' => [
                'total' => $enrollments->count(),
                'approved' => $approved->count(),
                'pending' => $enrollments->where('approval_status', 'pending')->count(),
                'rejected' => $enrollments->where('approval_status', 'rejected')->count(),
            ],
            'grades' => [
                'finalized' => $finalized->count(),
                'draft' => $courseGrades->where('status', 'draft')->count(),
                'averageScore' => $finalized->isNotEmpty() ? round((float) $finalized->avg('score_percent'), 2) : null,
                'averageGpa' => $gradedCredits > 0 ? round($qualityPoints / $gradedCredits, 2) : null,
                'distribution' => $gradeDistribution,
            ],
            'attendance' => array_merge($attendanceStats, ['warningStudents' => $warningStudents]),
            'assignments' => [
                'published' => \App\Models\Assignment::query()->where('is_published', true)->count(),
                'submissions' => $submissions->count(),
                'graded' => $submissions->where('status', 'graded')->count(),
                'pendingGrading' => $submissions->where('status', '!=', 'graded')->count(),
            ],
            'assessments' => [
                'published' => \App\Models\Assessment::query()->where('status', 'published')->count(),
                'attempts' => $attempts->count(),
                'gradedAttempts' => $gradedAttempts->count(),
                'pendingManualGrading' => $attempts->where('status', 'submitted')->count(),
                'averagePercentage' => $gradedAttempts->isNotEmpty() ? round((float) $gradedAttempts->avg('percentage'), 2) : null,
                'passRate' => $gradedAttempts->isNotEmpty() ? round($gradedAttempts->where('passed', true)->count() / $gradedAttempts->count() * 100, 2) : null,
            ],
            'enrollmentByProgram' => $enrollmentByProgram,
            'coursePerformance' => $coursePerformance,
        ];
    }

    /**
     * @return array{headers: list<string>, rows: list<list<mixed>>, filename: string}
     */
    public function reportRows(string $type): array
    {
        return match ($type) {
            'enrollments' => $this->enrollmentReport(),
            'grades' => $this->gradeReport(),
            'attendance' => $this->attendanceReport(),
            'assessments' => $this->assessmentReport(),
            default => throw \Illuminate\Validation\ValidationException::withMessages([
                'type' => 'Report type must be enrollments, grades, attendance, or assessments.',
            ]),
        };
    }

    /**
     * @return array{headers: list<string>, rows: list<list<mixed>>, filename: string}
     */
    private function enrollmentReport(): array
    {
        $rows = DB::table('enrollments')
            ->join('users', 'users.id', '=', 'enrollments.user_id')
            ->join('courses', 'courses.id', '=', 'enrollments.course_id')
            ->leftJoin('programs', 'programs.id', '=', 'courses.program_id')
            ->leftJoin('semesters', 'semesters.id', '=', 'courses.semester_id')
            ->orderByDesc('enrollments.id')
            ->get([
                'users.name as student', 'users.email', 'users.academic_identifier',
                'courses.course_code', 'courses.title as course', 'programs.name as program',
                'semesters.name as semester', 'enrollments.approval_status',
                'enrollments.status', 'enrollments.enrolled_at',
            ]);

        return [
            'headers' => ['Student', 'Email', 'Academic ID', 'Course Code', 'Course', 'Program', 'Semester', 'Approval Status', 'Enrollment Status', 'Enrolled At'],
            'rows' => $rows->map(fn ($row): array => array_values((array) $row))->all(),
            'filename' => 'academic-enrollments-'.now()->format('Y-m-d').'.csv',
        ];
    }

    /**
     * @return array{headers: list<string>, rows: list<list<mixed>>, filename: string}
     */
    private function gradeReport(): array
    {
        $rows = DB::table('course_grades')
            ->join('users', 'users.id', '=', 'course_grades.user_id')
            ->join('courses', 'courses.id', '=', 'course_grades.course_id')
            ->orderByDesc('course_grades.id')
            ->get([
                'users.name as student', 'users.email', 'courses.course_code', 'courses.title as course',
                'course_grades.score_percent', 'course_grades.letter_grade', 'course_grades.grade_points',
                'course_grades.credit_units', 'course_grades.status', 'course_grades.finalized_at',
            ]);

        return [
            'headers' => ['Student', 'Email', 'Course Code', 'Course', 'Score %', 'Letter', 'Grade Points', 'Credit Units', 'Status', 'Finalized At'],
            'rows' => $rows->map(fn ($row): array => array_values((array) $row))->all(),
            'filename' => 'academic-grades-'.now()->format('Y-m-d').'.csv',
        ];
    }

    /**
     * @return array{headers: list<string>, rows: list<list<mixed>>, filename: string}
     */
    private function attendanceReport(): array
    {
        $rows = DB::table('attendance_records')
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->join('users', 'users.id', '=', 'attendance_records.user_id')
            ->join('courses', 'courses.id', '=', 'attendance_sessions.course_id')
            ->orderByDesc('attendance_sessions.session_date')
            ->get([
                'users.name as student', 'users.email', 'courses.course_code', 'courses.title as course',
                'attendance_sessions.session_date', 'attendance_sessions.topic',
                'attendance_records.status', 'attendance_records.remarks',
            ]);

        return [
            'headers' => ['Student', 'Email', 'Course Code', 'Course', 'Date', 'Topic', 'Status', 'Remarks'],
            'rows' => $rows->map(fn ($row): array => array_values((array) $row))->all(),
            'filename' => 'academic-attendance-'.now()->format('Y-m-d').'.csv',
        ];
    }

    /**
     * @return array{headers: list<string>, rows: list<list<mixed>>, filename: string}
     */
    private function assessmentReport(): array
    {
        $rows = DB::table('assessment_attempts')
            ->join('users', 'users.id', '=', 'assessment_attempts.user_id')
            ->join('assessments', 'assessments.id', '=', 'assessment_attempts.assessment_id')
            ->join('courses', 'courses.id', '=', 'assessments.course_id')
            ->orderByDesc('assessment_attempts.id')
            ->get([
                'users.name as student', 'users.email', 'courses.course_code', 'courses.title as course',
                'assessments.title as assessment', 'assessments.type', 'assessment_attempts.attempt_number',
                'assessment_attempts.status', 'assessment_attempts.score', 'assessment_attempts.max_score',
                'assessment_attempts.percentage', 'assessment_attempts.passed', 'assessment_attempts.submitted_at',
            ]);

        return [
            'headers' => ['Student', 'Email', 'Course Code', 'Course', 'Assessment', 'Type', 'Attempt', 'Status', 'Score', 'Max Score', 'Percentage', 'Passed', 'Submitted At'],
            'rows' => $rows->map(fn ($row): array => array_values((array) $row))->all(),
            'filename' => 'assessment-attempts-'.now()->format('Y-m-d').'.csv',
        ];
    }
}
