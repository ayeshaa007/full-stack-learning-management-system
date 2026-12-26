<?php

namespace App\Policies;

use App\Models\CourseResource;
use App\Models\Enrollment;
use App\Models\User;

class CourseResourcePolicy
{
    public function manage(User $user, CourseResource $resource): bool
    {
        $resource->loadMissing('course');

        return $user->isInstructor()
            && $resource->course !== null
            && (int) $resource->course->instructor_id === (int) $user->id;
    }

    public function view(User $user, CourseResource $resource): bool
    {
        if ($this->manage($user, $resource)) {
            return true;
        }

        if (! $user->isStudent()) {
            return false;
        }

        $resource->loadMissing('course');
        if ($resource->course === null || ! $resource->course->isPublished()) {
            return false;
        }

        return Enrollment::query()
            ->where('user_id', $user->id)
            ->where('course_id', $resource->course_id)
            ->approved()
            ->exists();
    }
}
