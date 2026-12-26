<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    public function __construct(private readonly ActivityLogService $activity) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createSession(Course $course, User $instructor, array $data): AttendanceSession
    {
        $session = new AttendanceSession();
        $session->course_id = $course->id;
        $session->created_by = $instructor->id;
        $session->topic = isset($data['topic']) && trim((string) $data['topic']) !== ''
            ? trim((string) $data['topic'])
            : null;
        $session->session_date = $data['session_date'];
        $session->starts_at = $data['starts_at'] ?? null;
        $session->ends_at = $data['ends_at'] ?? null;
        $session->status = $data['status'] ?? 'open';
        $session->save();

        $this->activity->log($instructor, 'attendance.session_created', $session, 'Attendance session created.', [
            'courseId' => $course->public_id,
            'date' => $data['session_date'],
        ]);

        return $session;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSession(AttendanceSession $session, array $data): AttendanceSession
    {
        foreach (['topic', 'session_date', 'starts_at', 'ends_at', 'status'] as $field) {
            if (array_key_exists($field, $data)) {
                $session->{$field} = $data[$field];
            }
        }
        $session->save();

        return $session->fresh();
    }

    public function deleteSession(AttendanceSession $session): void
    {
        $session->delete();
    }

    /**
     * Upsert attendance records for approved enrollments in the session's course.
     *
     * @param  list<array<string, mixed>>  $records
     * @return array<string, mixed>
     */
    public function markAttendance(AttendanceSession $session, array $records, User $instructor): array
    {
        return DB::transaction(function () use ($session, $records, $instructor): array {
            $locked = AttendanceSession::query()->lockForUpdate()->findOrFail($session->id);

            foreach ($records as $index => $record) {
                $status = (string) ($record['status'] ?? '');
                if (! in_array($status, AttendanceRecord::STATUSES, true)) {
                    throw ValidationException::withMessages([
                        "records.{$index}.status" => 'Attendance status must be present, absent, late, or excused.',
                    ]);
                }

                $enrollment = Enrollment::query()
                    ->where('course_id', $locked->course_id)
                    ->where('public_id', (string) ($record['enrollmentId'] ?? ''))
                    ->approved()
                    ->first();

                if ($enrollment === null) {
                    throw ValidationException::withMessages([
                        "records.{$index}.enrollmentId" => 'The selected enrollment is not an approved enrollment in this course.',
                    ]);
                }

                $row = AttendanceRecord::query()->firstOrNew([
                    'attendance_session_id' => $locked->id,
                    'enrollment_id' => $enrollment->id,
                ]);
                $row->user_id = $enrollment->user_id;
                $row->status = $status;
                $row->remarks = isset($record['remarks']) ? trim((string) $record['remarks']) ?: null : null;
                $row->recorded_by = $instructor->id;
                $row->recorded_at = now();
                $row->save();
            }

            $locked->status = 'completed';
            $locked->save();

            $this->activity->log($instructor, 'attendance.marked', $locked, 'Attendance records updated.', [
                'courseId' => $locked->course_id,
                'records' => count($records),
            ]);

            return $this->sessionSummary($locked->fresh());
        });
    }

    /**
     * Institutional rule: present = 1.0, late = 0.5, absent = 0, excused
     * sessions are excluded from the denominator.
     *
     * @param  iterable<AttendanceRecord>  $records
     * @return array<string, mixed>
     */
    public function calculate(iterable $records): array
    {
        $counts = array_fill_keys(AttendanceRecord::STATUSES, 0);
        foreach ($records as $record) {
            $status = $record->status;
            if (array_key_exists($status, $counts)) {
                $counts[$status]++;
            }
        }

        $presentWeight = (float) config('academics.attendance.present_weight', 1.0);
        $lateWeight = (float) config('academics.attendance.late_weight', 0.5);
        $absentWeight = (float) config('academics.attendance.absent_weight', 0.0);
        $threshold = (float) config('academics.attendance.warning_threshold', 75.0);

        $denominator = $counts['present'] + $counts['late'] + $counts['absent'];
        $percentage = $denominator > 0
            ? round((($counts['present'] * $presentWeight) + ($counts['late'] * $lateWeight) + ($counts['absent'] * $absentWeight)) / $denominator * 100, 2)
            : null;

        return [
            'present' => $counts['present'],
            'absent' => $counts['absent'],
            'late' => $counts['late'],
            'excused' => $counts['excused'],
            'totalSessions' => array_sum($counts),
            'percentage' => $percentage,
            'warning' => $percentage !== null && $percentage < $threshold,
            'warningThreshold' => $threshold,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function sessionSummary(AttendanceSession $session): array
    {
        $session->load(['records.student:id,name,email', 'course:id,public_id,title,course_code']);
        $records = $session->records;

        return [
            'id' => $session->public_id,
            'courseId' => $session->course?->public_id,
            'courseTitle' => $session->course?->title,
            'topic' => $session->topic,
            'sessionDate' => $session->session_date,
            'startsAt' => $session->starts_at,
            'endsAt' => $session->ends_at,
            'status' => $session->status,
            'summary' => $this->calculate($records),
            'records' => $records->map(fn (AttendanceRecord $record): array => [
                'id' => $record->id,
                'enrollmentId' => $record->enrollment?->public_id,
                'student' => $record->student !== null ? [
                    'id' => $record->student->public_id,
                    'name' => $record->student->name,
                    'email' => $record->student->email,
                ] : null,
                'status' => $record->status,
                'remarks' => $record->remarks,
                'recordedAt' => $record->recorded_at?->toISOString(),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function courseSummary(Course $course): array
    {
        $sessions = AttendanceSession::query()
            ->where('course_id', $course->id)
            ->with('records')
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->get();

        $enrollments = Enrollment::query()
            ->where('course_id', $course->id)
            ->approved()
            ->with('user:id,name,email')
            ->orderBy('id')
            ->get();

        $recordsByEnrollment = $sessions->flatMap->records->groupBy('enrollment_id');

        $students = $enrollments->map(function (Enrollment $enrollment) use ($recordsByEnrollment): array {
            $stats = $this->calculate($recordsByEnrollment->get($enrollment->id, collect()));

            return [
                'enrollmentId' => $enrollment->public_id,
                'student' => $enrollment->user !== null ? [
                    'id' => $enrollment->user->public_id,
                    'name' => $enrollment->user->name,
                    'email' => $enrollment->user->email,
                ] : null,
                'stats' => $stats,
            ];
        })->values()->all();

        $allRecords = $sessions->flatMap->records;

        return [
            'course' => [
                'id' => $course->public_id,
                'title' => $course->title,
                'courseCode' => $course->course_code,
            ],
            'sessionsCount' => $sessions->count(),
            'summary' => $this->calculate($allRecords),
            'students' => $students,
            'sessions' => $sessions->map(fn (AttendanceSession $session): array => [
                'id' => $session->public_id,
                'topic' => $session->topic,
                'sessionDate' => $session->session_date,
                'startsAt' => $session->starts_at,
                'endsAt' => $session->ends_at,
                'status' => $session->status,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function studentSummary(User $student): array
    {
        $enrollments = Enrollment::query()
            ->where('user_id', $student->id)
            ->approved()
            ->with(['course:id,public_id,title,course_code,credit_units'])
            ->orderBy('id')
            ->get();

        $records = AttendanceRecord::query()
            ->whereIn('enrollment_id', $enrollments->pluck('id'))
            ->with(['session:id,public_id,course_id,topic,session_date,starts_at,ends_at'])
            ->orderByDesc('id')
            ->get()
            ->groupBy('enrollment_id');

        $courses = $enrollments->map(function (Enrollment $enrollment) use ($records): array {
            $enrollmentRecords = $records->get($enrollment->id, collect());
            $stats = $this->calculate($enrollmentRecords);

            return [
                'enrollmentId' => $enrollment->public_id,
                'course' => $enrollment->course !== null ? [
                    'id' => $enrollment->course->public_id,
                    'title' => $enrollment->course->title,
                    'courseCode' => $enrollment->course->course_code,
                    'creditUnits' => $enrollment->course->credit_units,
                ] : null,
                'stats' => $stats,
                'history' => $enrollmentRecords->map(fn (AttendanceRecord $record): array => [
                    'id' => $record->id,
                    'sessionId' => $record->session?->public_id,
                    'topic' => $record->session?->topic,
                    'date' => $record->session?->session_date,
                    'status' => $record->status,
                    'remarks' => $record->remarks,
                ])->values()->all(),
            ];
        })->values()->all();

        $allRecords = $records->flatten();
        $warnings = collect($courses)
            ->filter(fn (array $course): bool => (bool) ($course['stats']['warning'] ?? false))
            ->map(fn (array $course): array => [
                'courseId' => $course['course']['id'] ?? null,
                'courseTitle' => $course['course']['title'] ?? null,
                'percentage' => $course['stats']['percentage'],
                'warningThreshold' => $course['stats']['warningThreshold'],
            ])->values()->all();

        return [
            'rule' => [
                'description' => 'Present counts fully, late counts half, absent counts zero and excused sessions are excluded.',
                'warningThreshold' => (float) config('academics.attendance.warning_threshold', 75.0),
            ],
            'overall' => $this->calculate($allRecords),
            'courses' => $courses,
            'warnings' => $warnings,
        ];
    }
}
