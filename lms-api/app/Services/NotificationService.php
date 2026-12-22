<?php

namespace App\Services;

use App\Jobs\SendNotificationEmail;
use App\Models\Notification;
use App\Models\User;
use App\Notifications\LmsNotification;
use Illuminate\Database\QueryException;
use Ramsey\Uuid\Uuid;
use Throwable;

/**
 * Central notification dispatcher.
 *
 * In-app notifications use Laravel's notification pipeline (Notification
 * classes, DatabaseChannel and the Notifiable trait) with deterministic UUIDs
 * derived from a per-event dedupe key. The notifications.id primary key then
 * enforces duplicate prevention even if an operation is retried.
 *
 * Email is optional and opt-in. It is only attempted when email is explicitly
 * enabled AND a real mail transport is configured; in-app storage never depends
 * on mail configuration or successful delivery.
 */
class NotificationService
{
    public function notify(User $recipient, LmsNotification $notification): bool
    {
        if (! $recipient->exists) {
            return false;
        }

        $dedupeKey = $notification->dedupeKey($recipient);
        $id = self::notificationId($dedupeKey);
        $notification->id = $id;

        if (Notification::query()->whereKey($id)->exists()) {
            return false;
        }

        $mailWanted = $this->shouldAttemptEmail($recipient, $notification);

        if ($mailWanted && (bool) config('notifications.email.queue', false)) {
            try {
                $recipient->notifyNow($notification, ['database']);
            } catch (QueryException $exception) {
                if (Notification::query()->whereKey($id)->exists()) {
                    return false;
                }

                throw $exception;
            }

            try {
                SendNotificationEmail::dispatch($recipient, $notification)->afterCommit();
            } catch (Throwable $exception) {
                // Queued email is best-effort; the in-app notification is
                // already persisted and the business operation must succeed.
                report($exception);
            }

            return true;
        }

        $channels = $mailWanted ? ['database', 'mail'] : ['database'];

        try {
            $recipient->notifyNow($notification, $channels);
        } catch (QueryException $exception) {
            // A concurrent/retried dispatch already persisted this exact event.
            if (Notification::query()->whereKey($id)->exists()) {
                return false;
            }

            throw $exception;
        } catch (Throwable $exception) {
            // Email delivery must never undo or block the in-app notification
            // or the business operation that triggered it.
            if (Notification::query()->whereKey($id)->exists()) {
                report($exception);

                return true;
            }

            throw $exception;
        }

        return true;
    }

    public static function notificationId(string $dedupeKey): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'lms:notification:'.$dedupeKey)->toString();
    }

    private function shouldAttemptEmail(User $recipient, LmsNotification $notification): bool
    {
        return self::emailConfigured()
            && trim((string) $recipient->email) !== ''
            && $notification->shouldSendMail($recipient);
    }

    /**
     * Email is considered configured only when explicitly enabled and backed by
     * a real mail transport. The default "log", "array" and "null" mailers do
     * not deliver mail and are treated as unconfigured.
     */
    public static function emailConfigured(): bool
    {
        if (! (bool) config('notifications.email.enabled', false)) {
            return false;
        }

        $mailer = strtolower(trim((string) config('mail.default', '')));

        if ($mailer === '' || in_array($mailer, ['log', 'array', 'null'], true)) {
            return false;
        }

        $fromAddress = trim((string) config('mail.from.address', ''));

        if ($fromAddress === '') {
            return false;
        }

        if ($mailer === 'smtp') {
            $host = trim((string) config('mail.mailers.smtp.host', ''));

            if ($host === '') {
                return false;
            }
        }

        return true;
    }
}
