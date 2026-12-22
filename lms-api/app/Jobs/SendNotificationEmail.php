<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\LmsNotification;
use App\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendNotificationEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Number of queue attempts before the job is marked failed.
     */
    public int $tries = 3;

    /**
     * Seconds to wait before each retry attempt.
     *
     * @var array<int, int>
     */
    public array $backoff = [60, 300, 900];

    public function __construct(
        public User $recipient,
        public LmsNotification $notification,
    ) {}

    public function handle(): void
    {
        if (! NotificationService::emailConfigured()) {
            return;
        }

        // Let the queue worker retry and record failed deliveries. In-app
        // notifications are persisted before this queued job is dispatched.
        $this->recipient->notifyNow($this->notification, ['mail']);
    }
}
