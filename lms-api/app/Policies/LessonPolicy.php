<?php

namespace App\Policies;

use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\User;

class LessonPolicy
{
    public function create(User $user, CourseModule $module): bool
    {
        return $this->ownsModule($user, $module);
    }

    public function update(User $user, Lesson $lesson): bool
    {
        return $this->ownsLesson($user, $lesson);
    }

    public function delete(User $user, Lesson $lesson): bool
    {
        return $this->ownsLesson($user, $lesson);
    }

    public function reorder(User $user, CourseModule $module): bool
    {
        return $this->ownsModule($user, $module);
    }

    private function ownsLesson(User $user, Lesson $lesson): bool
    {
        $module = $lesson->module;

        return $module !== null && $this->ownsModule($user, $module);
    }

    private function ownsModule(User $user, CourseModule $module): bool
    {
        $course = $module->course;

        return $user->isInstructor()
            && $course !== null
            && $course->instructor_id === $user->id;
    }
}
