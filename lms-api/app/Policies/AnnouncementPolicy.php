<?php

namespace App\Policies;

use App\Models\Announcement;
use App\Models\User;

class AnnouncementPolicy
{
    public function manage(User $user, Announcement $announcement): bool
    {
        $announcement->loadMissing('course');

        return $user->isInstructor()
            && $announcement->course !== null
            && (int) $announcement->course->instructor_id === (int) $user->id;
    }
}
