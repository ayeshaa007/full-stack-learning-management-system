<?php

namespace App\Notifications;

use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base class for Eduvia in-app notifications.
 *
 * Every notification has a stable dedupe key used to derive a deterministic
 * UUID primary key, a structured database payload, and an optional email
 * representation. Email is only attached when explicitly configured.
 */
abstract class LmsNotification extends Notification
{
    abstract public function eventName(): string;

    abstract public function dedupeKey(User $notifiable): string;

    /**
     * @return array{
     *     category: string,
     *     title: string,
     *     message: string,
     *     actionLabel: string|null,
     *     actionUrl: string|null,
     *     metadata: array<string, mixed>
     * }
     */
    abstract public function payload(User $notifiable): array;

    public function shouldSendMail(User $notifiable): bool
    {
        return true;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (
            $notifiable instanceof User
            && NotificationService::emailConfigured()
            && $this->shouldSendMail($notifiable)
        ) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function databaseType(object $notifiable): string
    {
        return static::class;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return $this->buildData($notifiable);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->buildData($notifiable);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->buildData($notifiable);

        $message = (new MailMessage())
            ->subject($data['title'])
            ->greeting('Hello '.($notifiable instanceof User && $notifiable->name ? $notifiable->name : 'there').',')
            ->line($data['message']);

        $actionUrl = $data['actionUrl'];

        if (is_string($actionUrl) && str_starts_with($actionUrl, '/')) {
            $base = rtrim((string) config('notifications.frontend_url', ''), '/');
            $message->action($data['actionLabel'] ?: 'Open Eduvia', $base.$actionUrl);
        }

        $message->line('This is an automated message from Eduvia. You can manage notifications from your account.');

        return $message;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildData(object $notifiable): array
    {
        $payload = $notifiable instanceof User
            ? $this->payload($notifiable)
            : $this->payload(new User());

        return [
            'event' => $this->eventName(),
            'category' => $payload['category'],
            'title' => $payload['title'],
            'message' => $payload['message'],
            'actionLabel' => $payload['actionLabel'] ?? null,
            'actionUrl' => $this->safeInternalUrl($payload['actionUrl'] ?? null),
            'metadata' => $payload['metadata'] ?? [],
        ];
    }

    private function safeInternalUrl(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        return str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $url : null;
    }
}
