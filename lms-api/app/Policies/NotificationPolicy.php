<?php

namespace App\Policies;

use App\Models\Notification;
use App\Models\User;

class NotificationPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Notification $notification): bool
    {
        return $this->owns($user, $notification);
    }

    public function markRead(User $user, Notification $notification): bool
    {
        return $this->owns($user, $notification);
    }

    public function markAllRead(User $user): bool
    {
        return true;
    }

    public function delete(User $user, Notification $notification): bool
    {
        return $this->owns($user, $notification);
    }

    private function owns(User $user, Notification $notification): bool
    {
        $type = (string) $notification->notifiable_type;

        return (int) $notification->notifiable_id === (int) $user->id
            && in_array($type, [$user->getMorphClass(), User::class], true);
    }
}
