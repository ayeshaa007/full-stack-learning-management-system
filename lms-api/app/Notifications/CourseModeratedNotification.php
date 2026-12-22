<?php

namespace App\Notifications;

use App\Models\Course;
use App\Models\User;
use App\Support\NotificationDestinations;
use Illuminate\Support\Str;

class CourseModeratedNotification extends LmsNotification
{
    /**
     * @param  list<string>  $changedFields
     */
    public function __construct(
        public string $courseId,
        public string $courseTitle,
        public array $changedFields,
        public string $transitionId,
    ) {}

    /**
     * @param  list<string>  $changedFields
     */
    public static function fromModel(Course $course, array $changedFields, ?string $transitionId = null): self
    {
        return new self(
            (string) $course->public_id,
            (string) $course->title,
            array_values($changedFields),
            $transitionId ?? (string) Str::uuid(),
        );
    }

    public function eventName(): string
    {
        return 'course.moderated';
    }

    public function dedupeKey(User $notifiable): string
    {
        return 'course:moderated:'.$this->courseId.':'.$this->transitionId;
    }

    public function payload(User $notifiable): array
    {
        $fields = $this->changedFields === []
            ? 'course details'
            : implode(', ', $this->changedFields);

        return [
            'category' => 'course',
            'title' => 'Course updated by moderation',
            'message' => 'Your course "'.$this->courseTitle.'" was updated by platform moderation ('.$fields.').',
            'actionLabel' => 'Manage course',
            'actionUrl' => NotificationDestinations::instructorCourseEdit($this->courseId),
            'metadata' => [
                'courseId' => $this->courseId,
                'courseTitle' => $this->courseTitle,
                'changedFields' => $this->changedFields,
            ],
        ];
    }
}
