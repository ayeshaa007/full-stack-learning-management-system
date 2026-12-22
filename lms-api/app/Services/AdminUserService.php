<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\AccountStatusChangedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminUserService
{
    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * Safely activate or deactivate an account without deleting historical data.
     *
     * Deactivation revokes active API tokens and blocks future logins. An
     * administrator can never deactivate their own account, and the final
     * active administrator account is protected from deactivation.
     */
    public function updateStatus(User $actor, User $target, string $status): User
    {
        return DB::transaction(function () use ($actor, $target, $status): User {
            $locked = User::query()->lockForUpdate()->findOrFail($target->id);
            $activate = $status === 'active';
            $wasActive = $locked->isActive();

            if (! $activate) {
                if ((int) $locked->id === (int) $actor->id) {
                    throw ValidationException::withMessages([
                        'status' => 'You cannot deactivate your own account.',
                    ]);
                }

                if ($locked->isActive() && $locked->hasRole(UserRole::Admin)) {
                    $otherActiveAdmins = User::query()
                        ->where('role', UserRole::Admin->value)
                        ->where('is_active', true)
                        ->where('id', '!=', $locked->id)
                        ->count();

                    if ($otherActiveAdmins === 0) {
                        throw ValidationException::withMessages([
                            'status' => 'At least one active administrator must remain.',
                        ]);
                    }
                }
            }

            if ($activate) {
                $locked->is_active = true;
                $locked->deactivated_at = null;
            } else {
                $locked->is_active = false;
                $locked->deactivated_at = $locked->deactivated_at ?? now();
            }

            $locked->save();

            if (! $activate) {
                $locked->tokens()->delete();
            }

            if ($wasActive !== $activate) {
                $this->notifications->notify(
                    $locked,
                    AccountStatusChangedNotification::fromModel(
                        $locked,
                        $activate ? 'active' : 'inactive',
                    ),
                );
            }

            return $locked->fresh();
        });
    }
}
