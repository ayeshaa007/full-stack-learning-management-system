<?php

namespace App\Notifications;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\NotificationDestinations;
use Illuminate\Support\Str;

class AccountStatusChangedNotification extends LmsNotification
{
    public function __construct(
        public string $status,
        public string $role,
        public string $transitionId,
    ) {}

    public static function fromModel(User $target, string $status, ?string $transitionId = null): self
    {
        $role = $target->role instanceof UserRole ? $target->role->value : (string) $target->role;

        return new self(
            $status,
            $role,
            $transitionId ?? (string) Str::uuid(),
        );
    }

    public function eventName(): string
    {
        return 'account.status_changed';
    }

    public function dedupeKey(User $notifiable): string
    {
        return 'account:status:'.$notifiable->id.':'.$this->status.':'.$this->transitionId;
    }

    public function payload(User $notifiable): array
    {
        $active = $this->status === 'active';

        return [
            'category' => 'account',
            'title' => $active ? 'Account reactivated' : 'Account deactivated',
            'message' => $active
                ? 'Your account has been reactivated by an administrator. You can sign in and continue using Eduvia.'
                : 'Your account has been deactivated by an administrator. Contact support if you believe this is a mistake.',
            'actionLabel' => $active ? 'Open dashboard' : null,
            'actionUrl' => $active ? NotificationDestinations::dashboardForRole($this->role) : null,
            'metadata' => [
                'status' => $this->status,
            ],
        ];
    }
}
