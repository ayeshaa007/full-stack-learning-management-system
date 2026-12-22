<?php

namespace App\Policies;

use App\Models\CourseReview;
use App\Models\User;

class CourseReviewPolicy
{
    public function update(User $user, CourseReview $review): bool
    {
        return $this->owns($user, $review);
    }

    public function delete(User $user, CourseReview $review): bool
    {
        return $this->owns($user, $review);
    }

    private function owns(User $user, CourseReview $review): bool
    {
        if (! $user->isStudent() || (int) $review->user_id !== (int) $user->id) {
            return false;
        }

        $review->loadMissing('course');

        return $review->course !== null;
    }
}
