<?php

namespace App\Notifications;

use App\Models\Enrollment;
use App\Models\User;
use App\Support\NotificationDestinations;

class EnrollmentConfirmedNotification extends LmsNotification
{
    public function __construct(
        public string $courseId,
        public string $courseTitle,
        public string $enrollmentId,
    ) {}

    public static function fromModels(Enrollment $enrollment, \App\Models\Course $course): self
    {
        return new self(
            (string) $course->public_id,
            (string) $course->title,
            (string) $enrollment->public_id,
        );
    }

    public function eventName(): string
    {
        return 'enrollment.confirmed';
    }

    public function dedupeKey(User $notifiable): string
    {
        return 'enrollment:confirmed:'.$this->enrollmentId;
    }

    public function payload(User $notifiable): array
    {
        return [
            'category' => 'enrollment',
            'title' => 'Enrollment confirmed',
            'message' => 'You are now enrolled in "'.$this->courseTitle.'". Start learning from your dashboard.',
            'actionLabel' => 'Open course',
            'actionUrl' => NotificationDestinations::coursePlayer($this->courseId),
            'metadata' => [
                'courseId' => $this->courseId,
                'courseTitle' => $this->courseTitle,
                'enrollmentId' => $this->enrollmentId,
            ],
        ];
    }
}
