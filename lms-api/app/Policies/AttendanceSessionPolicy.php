<?php

namespace App\Policies;

use App\Models\AttendanceSession;
use App\Models\User;

class AttendanceSessionPolicy
{
    public function manage(User $user, AttendanceSession $session): bool
    {
        $session->loadMissing('course');

        return $user->isInstructor()
            && $session->course !== null
            && (int) $session->course->instructor_id === (int) $user->id;
    }

    public function view(User $user, AttendanceSession $session): bool
    {
        return $this->manage($user, $session);
    }
}
