<?php

namespace App\Policies;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Enrollment;
use App\Models\User;

class AssessmentPolicy
{
    public function view(User $user, Assessment $assessment): bool
    {
        if ($this->manage($user, $assessment)) {
            return true;
        }

        return $this->attempt($user, $assessment);
    }

    public function manage(User $user, Assessment $assessment): bool
    {
        $assessment->loadMissing('course');

        return $user->isInstructor()
            && $assessment->course !== null
            && (int) $assessment->course->instructor_id === (int) $user->id;
    }

    public function attempt(User $user, Assessment $assessment): bool
    {
        if (! $user->isStudent() || $assessment->status !== 'published') {
            return false;
        }

        $assessment->loadMissing('course');
        if ($assessment->course === null || ! $assessment->course->isPublished()) {
            return false;
        }

        return Enrollment::query()
            ->where('user_id', $user->id)
            ->where('course_id', $assessment->course_id)
            ->approved()
            ->exists();
    }

    public function viewAttempt(User $user, AssessmentAttempt $attempt): bool
    {
        if ($user->isStudent() && (int) $attempt->user_id === (int) $user->id) {
            return true;
        }

        $attempt->loadMissing('assessment');

        return $attempt->assessment !== null && $this->manage($user, $attempt->assessment);
    }

    public function gradeAttempt(User $user, AssessmentAttempt $attempt): bool
    {
        $attempt->loadMissing('assessment');

        return $attempt->assessment !== null && $this->manage($user, $attempt->assessment);
    }
}
