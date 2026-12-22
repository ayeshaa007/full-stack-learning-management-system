<?php

namespace App\Notifications;

use App\Models\Course;
use App\Models\User;
use App\Support\NotificationDestinations;
use Illuminate\Support\Str;

class CourseUnpublishedNotification extends LmsNotification
{
    public function __construct(
        public string $courseId,
        public string $courseTitle,
        public string $transitionId,
    ) {}

    public static function fromModel(Course $course, ?string $transitionId = null): self
    {
        return new self(
            (string) $course->public_id,
            (string) $course->title,
            $transitionId ?? (string) Str::uuid(),
        );
    }

    public function eventName(): string
    {
        return 'course.unpublished';
    }

    public function dedupeKey(User $notifiable): string
    {
        return 'course:unpublished:'.$this->courseId.':'.$this->transitionId;
    }

    public function payload(User $notifiable): array
    {
        return [
            'category' => 'course',
            'title' => 'Course unpublished',
            'message' => 'Your course "'.$this->courseTitle.'" was unpublished and is no longer visible in the public catalog.',
            'actionLabel' => 'Manage course',
            'actionUrl' => NotificationDestinations::instructorCourseEdit($this->courseId),
            'metadata' => [
                'courseId' => $this->courseId,
                'courseTitle' => $this->courseTitle,
            ],
        ];
    }
}
