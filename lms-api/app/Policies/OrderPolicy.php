<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStudent();
    }

    public function view(User $user, Order $order): bool
    {
        return $user->isStudent() && (int) $order->user_id === (int) $user->id;
    }

    public function create(User $user): bool
    {
        return $user->isStudent();
    }

    public function cancel(User $user, Order $order): bool
    {
        return $this->view($user, $order);
    }

    public function adminViewAny(User $user): bool
    {
        return $user->isAdmin() && ! $user->isDemoAdmin();
    }

    public function adminView(User $user, Order $order): bool
    {
        return $user->isAdmin() && ! $user->isDemoAdmin();
    }

    /**
     * Financial records are never mutable through admin management endpoints.
     */
    public function modify(User $user, Order $order): bool
    {
        return false;
    }

    /**
     * Historical orders are retained for financial integrity.
     */
    public function delete(User $user, Order $order): bool
    {
        return false;
    }
}
