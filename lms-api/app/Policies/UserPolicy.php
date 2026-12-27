<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Only administrators may list users. Demo administrators only see the
     * shared demonstration accounts (enforced by AdminUserController).
     */
    public function viewAny(User $actor): bool
    {
        return $actor->isAdmin();
    }

    /**
     * Only administrators may inspect another user's safe details. The demo
     * administrator is restricted to shared demonstration accounts.
     */
    public function view(User $actor, User $target): bool
    {
        if (! $actor->isAdmin()) {
            return false;
        }

        return ! $actor->isDemoAdmin() || $target->isDemoAccount();
    }

    /**
     * Only administrators may manage another user account. Demo accounts are
     * public demonstration data and remain read-only.
     */
    public function manage(User $actor, User $target): bool
    {
        return $actor->isAdmin() && ! $actor->isDemoAdmin();
    }

    /**
     * Only administrators may activate or deactivate accounts. The shared demo
     * administrator is read-only. Self-protection and last-active-administrator
     * safeguards are enforced transactionally in AdminUserService with
     * validation feedback.
     */
    public function changeStatus(User $actor, User $target): bool
    {
        return $actor->isAdmin() && ! $actor->isDemoAdmin();
    }
}
