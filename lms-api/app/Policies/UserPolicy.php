<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Only administrators may list users.
     */
    public function viewAny(User $actor): bool
    {
        return $actor->isAdmin();
    }

    /**
     * Only administrators may inspect another user's safe details.
     */
    public function view(User $actor, User $target): bool
    {
        return $actor->isAdmin();
    }

    /**
     * Only administrators may manage another user account.
     */
    public function manage(User $actor, User $target): bool
    {
        return $actor->isAdmin();
    }

    /**
     * Only administrators may activate or deactivate accounts. Self-protection
     * and last-active-administrator safeguards are enforced transactionally in
     * AdminUserService with validation feedback.
     */
    public function changeStatus(User $actor, User $target): bool
    {
        return $actor->isAdmin();
    }
}
