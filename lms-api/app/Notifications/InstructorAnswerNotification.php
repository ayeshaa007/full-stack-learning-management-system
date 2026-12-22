<?php

namespace App\Notifications;

use App\Models\Course;
use App\Models\CourseAnswer;
use App\Models\CourseQuestion;
use App\Models\User;
use App\Support\NotificationDestinations;
use Illuminate\Support\Str;

class InstructorAnswerNotification extends LmsNotification
{
    public function __construct(
        public string $answerId,
        public string $questionId,
        public string $courseId,
        public string $courseTitle,
        public string $instructorName,
        public ?string $questionTitle,
        public string $answerExcerpt,
    ) {}

    public static function fromModels(
        CourseAnswer $answer,
        CourseQuestion $question,
        Course $course,
        User $instructor,
    ): self {
        return new self(
            (string) $answer->public_id,
            (string) $question->public_id,
            (string) $course->public_id,
            (string) $course->title,
            (string) $instructor->name,
            $question->title,
            Str::limit((string) $answer->content, 160),
        );
    }

    public function eventName(): string
    {
        return 'answer.created';
    }

    public function dedupeKey(User $notifiable): string
    {
        return 'answer:created:'.$this->answerId;
    }

    public function payload(User $notifiable): array
    {
        return [
            'category' => 'answer',
            'title' => 'Instructor answered your question',
            'message' => $this->instructorName.' answered your question on "'.$this->courseTitle.'": '.$this->answerExcerpt,
            'actionLabel' => 'View answer',
            'actionUrl' => NotificationDestinations::courseDetail($this->courseId, 'qa'),
            'metadata' => [
                'answerId' => $this->answerId,
                'questionId' => $this->questionId,
                'courseId' => $this->courseId,
                'courseTitle' => $this->courseTitle,
                'instructorName' => $this->instructorName,
            ],
        ];
    }
}
