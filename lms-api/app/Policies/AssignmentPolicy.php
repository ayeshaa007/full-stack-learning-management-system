<?php

namespace App\Policies;

use App\Models\Assignment;
use App\Models\Enrollment;
use App\Models\User;

class AssignmentPolicy
{
    public function view(User $user, Assignment $assignment): bool
    {
        if ($this->manage($user, $assignment)) {
            return true;
        }

        return $this->submit($user, $assignment);
    }

    public function manage(User $user, Assignment $assignment): bool
    {
        $assignment->loadMissing('course');

        return $user->isInstructor()
            && $assignment->course !== null
            && (int) $assignment->course->instructor_id === (int) $user->id;
    }

    public function submit(User $user, Assignment $assignment): bool
    {
        if (! $user->isStudent()) {
            return false;
        }

        $assignment->loadMissing('course');
        if (! $assignment->is_published || $assignment->course === null || ! $assignment->course->isPublished()) {
            return false;
        }

        return Enrollment::query()
            ->where('user_id', $user->id)
            ->where('course_id', $assignment->course_id)
            ->approved()
            ->exists();
    }

    public function grade(User $user, Assignment $assignment): bool
    {
        return $this->manage($user, $assignment);
    }
}
