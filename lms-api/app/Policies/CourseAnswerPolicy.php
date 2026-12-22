<?php

namespace App\Policies;

use App\Models\CourseAnswer;
use App\Models\User;

class CourseAnswerPolicy
{
    public function update(User $user, CourseAnswer $answer): bool
    {
        return $this->ownsAnswerForOwnedCourse($user, $answer);
    }

    public function delete(User $user, CourseAnswer $answer): bool
    {
        return $this->ownsAnswerForOwnedCourse($user, $answer);
    }

    private function ownsAnswerForOwnedCourse(User $user, CourseAnswer $answer): bool
    {
        if (! $user->isInstructor() || (int) $answer->user_id !== (int) $user->id) {
            return false;
        }

        $answer->loadMissing('question.course');
        $course = $answer->question?->course;

        return $course !== null && (int) $course->instructor_id === (int) $user->id;
    }
}
