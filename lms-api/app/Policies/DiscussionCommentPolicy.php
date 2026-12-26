<?php

namespace App\Policies;

use App\Models\DiscussionComment;
use App\Models\Enrollment;
use App\Models\User;

class DiscussionCommentPolicy
{
    public function update(User $user, DiscussionComment $comment): bool
    {
        return $this->ownsAndCanAccess($user, $comment);
    }

    public function delete(User $user, DiscussionComment $comment): bool
    {
        return $this->ownsAndCanAccess($user, $comment);
    }

    private function ownsAndCanAccess(User $user, DiscussionComment $comment): bool
    {
        if (! $user->isStudent() || $comment->user_id !== $user->id) {
            return false;
        }

        $comment->loadMissing('course');
        $course = $comment->course;

        return $course !== null
            && $course->isPublished()
            && Enrollment::query()
                ->where('user_id', $user->id)
                ->where('course_id', $course->id)
                ->approved()
                ->exists();
    }
}
