<?php

namespace App\Notifications;

use App\Models\Course;
use App\Models\CourseQuestion;
use App\Models\User;

class NewCourseQuestionNotification extends LmsNotification
{
    public function __construct(
        public string $questionId,
        public string $courseId,
        public string $courseTitle,
        public string $studentName,
        public ?string $questionTitle,
        public string $contentExcerpt,
    ) {}

    public static function fromModels(CourseQuestion $question, Course $course, User $student): self
    {
        return new self(
            (string) $question->public_id,
            (string) $course->public_id,
            (string) $course->title,
            (string) $student->name,
            $question->title,
            \Illuminate\Support\Str::limit((string) $question->content, 160),
        );
    }

    public function eventName(): string
    {
        return 'question.created';
    }

    public function dedupeKey(User $notifiable): string
    {
        return 'question:created:'.$this->questionId;
    }

    public function payload(User $notifiable): array
    {
        $preview = $this->questionTitle ? '"'.$this->questionTitle.'" — ' : '';

        return [
            'category' => 'question',
            'title' => 'New question on your course',
            'message' => $this->studentName.' asked a new question on "'.$this->courseTitle.'": '.$preview.$this->contentExcerpt,
            'actionLabel' => 'Review Q&A',
            'actionUrl' => \App\Support\NotificationDestinations::instructorQuestions(),
            'metadata' => [
                'questionId' => $this->questionId,
                'courseId' => $this->courseId,
                'courseTitle' => $this->courseTitle,
                'studentName' => $this->studentName,
            ],
        ];
    }
}
