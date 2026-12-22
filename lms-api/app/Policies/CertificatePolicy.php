<?php

namespace App\Policies;

use App\Models\Certificate;
use App\Models\User;

class CertificatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStudent();
    }

    public function view(User $user, Certificate $certificate): bool
    {
        return $user->isStudent() && (int) $certificate->user_id === (int) $user->id;
    }

    public function download(User $user, Certificate $certificate): bool
    {
        return $this->view($user, $certificate);
    }
}
