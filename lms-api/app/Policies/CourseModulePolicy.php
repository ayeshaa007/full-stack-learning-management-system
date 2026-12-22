<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\User;

class CourseModulePolicy
{
    public function create(User $user, Course $course): bool
    {
        return $user->isInstructor() && $course->instructor_id === $user->id;
    }

    public function update(User $user, CourseModule $module): bool
    {
        return $this->owns($user, $module);
    }

    public function delete(User $user, CourseModule $module): bool
    {
        return $this->owns($user, $module);
    }

    public function reorder(User $user, Course $course): bool
    {
        return $user->isInstructor() && $course->instructor_id === $user->id;
    }

    private function owns(User $user, CourseModule $module): bool
    {
        $course = $module->course;

        return $user->isInstructor()
            && $course !== null
            && $course->instructor_id === $user->id;
    }
}
