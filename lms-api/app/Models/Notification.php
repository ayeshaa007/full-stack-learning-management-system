<?php

namespace App\Models;

use Illuminate\Notifications\DatabaseNotification;

/**
 * Application model for Laravel database notifications. The table uses the
 * standard Laravel notifications shape (UUID primary key, morphs, JSON data
 * and nullable read_at), so Laravel's Notifiable/DatabaseChannel support is
 * used directly.
 *
 * @property string $id
 * @property string $type
 * @property string $notifiable_type
 * @property int|string $notifiable_id
 * @property array<string, mixed> $data
 * @property \Illuminate\Support\Carbon|null $read_at
 */
class Notification extends DatabaseNotification
{
    /**
     * Store microsecond timestamps so notifications created in the same second
     * retain a stable newest-first order for pagination.
     */
    protected $dateFormat = 'Y-m-d H:i:s.u';
}
