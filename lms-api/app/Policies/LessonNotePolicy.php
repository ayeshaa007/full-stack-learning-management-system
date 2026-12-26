<?php

namespace App\Policies;

use App\Models\Enrollment;
use App\Models\LessonNote;
use App\Models\User;

class LessonNotePolicy
{
    public function update(User $user, LessonNote $note): bool
    {
        return $this->ownsAndCanAccess($user, $note);
    }

    public function delete(User $user, LessonNote $note): bool
    {
        return $this->ownsAndCanAccess($user, $note);
    }

    private function ownsAndCanAccess(User $user, LessonNote $note): bool
    {
        if (! $user->isStudent() || $note->user_id !== $user->id) {
            return false;
        }

        $note->loadMissing('lesson.module.course');
        $course = $note->lesson?->module?->course;

        return $course !== null
            && $course->isPublished()
            && Enrollment::query()
                ->where('user_id', $user->id)
                ->where('course_id', $course->id)
                ->approved()
                ->exists();
    }
}
