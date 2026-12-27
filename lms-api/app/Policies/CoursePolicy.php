<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;

class CoursePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isInstructor();
    }

    public function view(User $user, Course $course): bool
    {
        return $this->owns($user, $course);
    }

    public function create(User $user): bool
    {
        return $user->isInstructor();
    }

    public function update(User $user, Course $course): bool
    {
        return $this->owns($user, $course);
    }

    public function delete(User $user, Course $course): bool
    {
        return $this->owns($user, $course);
    }

    public function publish(User $user, Course $course): bool
    {
        return $this->owns($user, $course);
    }

    public function enroll(User $user, Course $course): bool
    {
        return $user->isStudent() && $course->isPublished();
    }

    public function learn(User $user, Course $course): bool
    {
        return $user->isStudent()
            && $course->isPublished()
            && Enrollment::query()
                ->where('user_id', $user->id)
                ->where('course_id', $course->id)
                ->approved()
                ->exists();
    }

    public function viewDiscussions(User $user, Course $course): bool
    {
        return $this->learn($user, $course);
    }

    public function createDiscussion(User $user, Course $course): bool
    {
        return $this->learn($user, $course);
    }

    public function review(User $user, Course $course): bool
    {
        return $this->learn($user, $course);
    }

    public function adminViewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function adminView(User $user, Course $course): bool
    {
        if (! $user->isAdmin()) {
            return false;
        }

        if (! $user->isDemoAdmin()) {
            return true;
        }

        $course->loadMissing('instructor');

        return (bool) $course->instructor?->isDemoAccount();
    }

    public function moderate(User $user, Course $course): bool
    {
        return $user->isAdmin() && ! $user->isDemoAdmin();
    }

    public function adminChangeStatus(User $user, Course $course): bool
    {
        return $user->isAdmin() && ! $user->isDemoAdmin();
    }

    public function askQuestion(User $user, Course $course): bool
    {
        return $this->learn($user, $course);
    }

    private function owns(User $user, Course $course): bool
    {
        return $user->isInstructor() && $course->instructor_id === $user->id;
    }
}
