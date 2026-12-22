<?php

namespace App\Policies;

use App\Models\CourseQuestion;
use App\Models\User;

class CourseQuestionPolicy
{
    public function update(User $user, CourseQuestion $question): bool
    {
        return $this->owns($user, $question);
    }

    public function delete(User $user, CourseQuestion $question): bool
    {
        return $this->owns($user, $question);
    }

    public function answer(User $user, CourseQuestion $question): bool
    {
        if (! $user->isInstructor()) {
            return false;
        }

        $question->loadMissing('course');
        $course = $question->course;

        return $course !== null && (int) $course->instructor_id === (int) $user->id;
    }

    private function owns(User $user, CourseQuestion $question): bool
    {
        if (! $user->isStudent() || (int) $question->user_id !== (int) $user->id) {
            return false;
        }

        $question->loadMissing('course');

        return $question->course !== null;
    }
}
