<?php

namespace App\Services;

use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Order;
use App\Models\User;
use App\Notifications\EnrollmentConfirmedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EnrollmentService
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function enroll(User $student, Course $course): Enrollment
    {
        if ($course->status !== CourseStatus::Published) {
            abort(404);
        }

        $this->assertFreeCourse($course);

        return DB::transaction(function () use ($student, $course): Enrollment {
            $locked = Course::query()->lockForUpdate()->findOrFail($course->id);

            if ($locked->status !== CourseStatus::Published) {
                abort(404);
            }

            $this->assertFreeCourse($locked);

            $alreadyEnrolled = Enrollment::query()
                ->where('user_id', $student->id)
                ->where('course_id', $locked->id)
                ->exists();

            if ($alreadyEnrolled) {
                abort(409, 'You are already enrolled in this course.');
            }

            $enrollment = new Enrollment();
            $enrollment->user_id = $student->id;
            $enrollment->course_id = $locked->id;
            $enrollment->status = EnrollmentStatus::Active;
            $enrollment->enrolled_at = now();
            $enrollment->completed_at = null;
            $enrollment->last_accessed_at = now();

            if ((bool) $locked->requires_enrollment_approval) {
                // Administrators review the request before content access opens.
                $enrollment->approval_status = 'pending';
                $enrollment->approved_by = null;
                $enrollment->approved_at = null;
                $enrollment->decision_note = null;
                $enrollment->save();

                return $enrollment;
            }

            $enrollment->approval_status = 'approved';
            $enrollment->approved_at = now();
            $enrollment->save();

            $this->notifications->notify(
                $student,
                EnrollmentConfirmedNotification::fromModels($enrollment, $locked),
            );

            return $enrollment;
        });
    }

    public function enrollForPaidOrder(Order $order): ?Enrollment
    {
        $course = Course::query()->find($order->course_id);

        if ($course === null) {
            return null;
        }

        return DB::transaction(function () use ($order, $course): Enrollment {
            $existing = Enrollment::query()
                ->where('user_id', $order->user_id)
                ->where('course_id', $course->id)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $enrollment = new Enrollment();
            $enrollment->user_id = $order->user_id;
            $enrollment->course_id = $course->id;
            $enrollment->status = EnrollmentStatus::Active;
            $enrollment->enrolled_at = now();
            $enrollment->completed_at = null;
            $enrollment->last_accessed_at = now();
            $enrollment->approval_status = 'approved';
            $enrollment->approved_at = now();
            $enrollment->save();

            $student = User::query()->find($order->user_id);

            if ($student !== null) {
                $this->notifications->notify(
                    $student,
                    EnrollmentConfirmedNotification::fromModels($enrollment, $course),
                );
            }

            return $enrollment;
        });
    }

    private function assertFreeCourse(Course $course): void
    {
        if ((int) $course->price_cents > 0) {
            throw ValidationException::withMessages([
                'course' => 'Paid course enrollment is not available yet. Purchase the course through checkout to enroll after payment is verified.',
            ]);
        }
    }
}
