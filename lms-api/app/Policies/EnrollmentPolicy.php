<?php

namespace App\Policies;

use App\Models\Enrollment;
use App\Models\User;

class EnrollmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStudent();
    }

    public function view(User $user, Enrollment $enrollment): bool
    {
        return $user->isStudent() && $enrollment->user_id === $user->id;
    }

    public function approve(User $user, Enrollment $enrollment): bool
    {
        return $user->isAdmin() && ! $user->isDemoAdmin();
    }

    public function adminViewAny(User $user): bool
    {
        return $user->isAdmin() && ! $user->isDemoAdmin();
    }

    public function adminView(User $user, Enrollment $enrollment): bool
    {
        return $user->isAdmin() && ! $user->isDemoAdmin();
    }
}
