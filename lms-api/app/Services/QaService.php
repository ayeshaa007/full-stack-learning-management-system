<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseAnswer;
use App\Models\CourseQuestion;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\InstructorAnswerNotification;
use App\Notifications\NewCourseQuestionNotification;
use Illuminate\Support\Facades\DB;

class QaService
{
    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createQuestion(User $student, Course $course, array $data): CourseQuestion
    {
        return DB::transaction(function () use ($student, $course, $data): CourseQuestion {
            $lockedCourse = Course::query()->lockForUpdate()->findOrFail($course->id);

            if (! $lockedCourse->isPublished()) {
                abort(404);
            }

            $enrolled = Enrollment::query()
                ->where('user_id', $student->id)
                ->where('course_id', $lockedCourse->id)
                ->approved()
                ->exists();

            if (! $enrolled) {
                abort(403);
            }

            $question = new CourseQuestion();
            $question->course_id = $lockedCourse->id;
            $question->user_id = $student->id;
            $question->title = array_key_exists('title', $data) && $data['title'] !== null
                ? (string) $data['title']
                : null;
            $question->content = (string) $data['content'];
            $question->save();

            $instructor = User::query()->find($lockedCourse->instructor_id);

            if ($instructor !== null) {
                $this->notifications->notify(
                    $instructor,
                    NewCourseQuestionNotification::fromModels($question, $lockedCourse, $student),
                );
            }

            return $question->load(['course', 'user', 'answers.user']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateQuestion(CourseQuestion $question, array $data): CourseQuestion
    {
        return DB::transaction(function () use ($question, $data): CourseQuestion {
            $locked = CourseQuestion::query()->lockForUpdate()->findOrFail($question->id);

            if (array_key_exists('title', $data)) {
                $locked->title = $data['title'] !== null ? (string) $data['title'] : null;
            }

            if (array_key_exists('content', $data)) {
                $locked->content = (string) $data['content'];
            }

            $locked->save();

            return $locked->load(['course', 'user', 'answers.user']);
        });
    }

    public function deleteQuestion(CourseQuestion $question): void
    {
        DB::transaction(function () use ($question): void {
            $locked = CourseQuestion::query()->lockForUpdate()->find($question->id);

            if ($locked !== null) {
                $locked->delete();
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createAnswer(User $instructor, CourseQuestion $question, array $data): CourseAnswer
    {
        return DB::transaction(function () use ($instructor, $question, $data): CourseAnswer {
            $locked = CourseQuestion::query()->with('course')->lockForUpdate()->findOrFail($question->id);
            $course = $locked->course;

            if (! $instructor->isInstructor() || $course === null || (int) $course->instructor_id !== (int) $instructor->id) {
                abort(403);
            }

            $answer = new CourseAnswer();
            $answer->question_id = $locked->id;
            $answer->user_id = $instructor->id;
            $answer->content = (string) $data['content'];
            $answer->save();

            $student = User::query()->find($locked->user_id);

            if ($student !== null && (int) $student->id !== (int) $instructor->id) {
                $this->notifications->notify(
                    $student,
                    InstructorAnswerNotification::fromModels($answer, $locked, $course, $instructor),
                );
            }

            return $answer->load(['question.course', 'user']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAnswer(CourseAnswer $answer, array $data): CourseAnswer
    {
        return DB::transaction(function () use ($answer, $data): CourseAnswer {
            $locked = CourseAnswer::query()->with('question.course')->lockForUpdate()->findOrFail($answer->id);

            if (array_key_exists('content', $data)) {
                $locked->content = (string) $data['content'];
            }

            $locked->save();

            return $locked->load(['question.course', 'user']);
        });
    }

    public function deleteAnswer(CourseAnswer $answer): void
    {
        DB::transaction(function () use ($answer): void {
            $locked = CourseAnswer::query()->lockForUpdate()->find($answer->id);

            if ($locked !== null) {
                $locked->delete();
            }
        });
    }
}
