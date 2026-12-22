<?php

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\User;
use App\Notifications\CertificateIssuedNotification;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CertificateService
{
    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * Issue a certificate only when persisted lesson completions prove the
     * enrollment completed every lesson in the course. Duplicate issuance is
     * prevented by the unique enrollment_id index and a transaction lock.
     */
    public function issueIfEligible(Enrollment $enrollment): ?Certificate
    {
        return DB::transaction(function () use ($enrollment): ?Certificate {
            $locked = Enrollment::query()->lockForUpdate()->find($enrollment->id);

            if ($locked === null) {
                return null;
            }

            $existing = Certificate::query()
                ->where('enrollment_id', $locked->id)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $course = Course::query()->with('instructor')->find($locked->course_id);
            $student = User::query()->find($locked->user_id);

            if ($course === null || $student === null) {
                return null;
            }

            $lessonIds = Lesson::query()
                ->whereHas('module', fn ($query) => $query->where('course_id', $course->id))
                ->pluck('id')
                ->all();

            $required = count(array_unique($lessonIds));

            if ($required === 0) {
                return null;
            }

            $completed = LessonCompletion::query()
                ->where('enrollment_id', $locked->id)
                ->whereIn('lesson_id', $lessonIds)
                ->distinct()
                ->count('lesson_id');

            if ($completed !== $required) {
                return null;
            }

            // All lessons are verifiably complete. Synchronize the derived
            // completion timestamp before snapshotting the certificate.
            if ($locked->status !== EnrollmentStatus::Completed || $locked->completed_at === null) {
                $locked->status = EnrollmentStatus::Completed;
                $locked->completed_at = $locked->completed_at ?? now();
                $locked->save();
            }

            $certificate = new Certificate();
            $certificate->certificate_number = $this->uniqueCertificateNumber();
            $certificate->verification_code = $this->uniqueVerificationCode();
            $certificate->enrollment_id = $locked->id;
            $certificate->user_id = $student->id;
            $certificate->course_id = $course->id;
            $certificate->student_name = $student->name;
            $certificate->course_title = $course->title;
            $certificate->instructor_name = $course->instructor?->name ?? 'Instructor';
            $certificate->completed_at = $locked->completed_at;
            $certificate->issued_at = now();
            $certificate->save();

            $this->notifications->notify(
                $student,
                CertificateIssuedNotification::fromModels($certificate, $course),
            );

            return $certificate->fresh();
        });
    }

    /**
     * Ensure every eligible completed enrollment has its certificate.
     */
    public function issueEligibleForStudent(User $student): void
    {
        $enrollments = Enrollment::query()
            ->where('user_id', $student->id)
            ->whereNotIn('id', Certificate::query()
                ->where('user_id', $student->id)
                ->select('enrollment_id'))
            ->get();

        foreach ($enrollments as $enrollment) {
            $this->issueIfEligible($enrollment);
        }
    }

    public function verify(string $verificationCode): ?Certificate
    {
        $code = trim($verificationCode);

        if ($code === '') {
            return null;
        }

        return Certificate::query()
            ->where('verification_code', $code)
            ->first();
    }

    public function renderPdf(Certificate $certificate): string
    {
        $pdf = Pdf::loadView('certificates.pdf', [
            'certificate' => $certificate,
        ]);

        $pdf->setPaper('a4', 'landscape');

        return $pdf->output();
    }

    private function uniqueCertificateNumber(): string
    {
        do {
            $number = 'CERT-'.Str::ulid();
        } while (Certificate::query()->where('certificate_number', $number)->exists());

        return $number;
    }

    private function uniqueVerificationCode(): string
    {
        do {
            $code = bin2hex(random_bytes(24));
        } while (Certificate::query()->where('verification_code', $code)->exists());

        return $code;
    }
}
