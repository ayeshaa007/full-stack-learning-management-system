<?php

namespace Tests\Feature\Api;

use App\Jobs\SendNotificationEmail;
use App\Models\Notification as AppNotification;
use App\Models\User;
use App\Notifications\EnrollmentConfirmedNotification;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class NotificationEmailTest extends TestCase
{
    use RefreshDatabase;

    private function configureMail(array $overrides = []): void
    {
        config(array_merge([
            'notifications.email.enabled' => true,
            'notifications.email.queue' => false,
            'notifications.frontend_url' => 'https://lms.example.test',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.test',
            'mail.mailers.smtp.port' => 2525,
            'mail.from.address' => 'notifications@example.test',
        ], $overrides));
    }

    private function enrollmentNotification(): EnrollmentConfirmedNotification
    {
        return new EnrollmentConfirmedNotification('course-1', 'Email Course', 'enrollment-1');
    }

    public function test_email_is_disabled_by_default_and_in_app_notifications_are_still_persisted(): void
    {
        $student = User::factory()->student()->create();

        config([
            'notifications.email.enabled' => false,
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.test',
            'mail.from.address' => 'notifications@example.test',
        ]);
        $this->assertFalse(NotificationService::emailConfigured());
        $this->assertSame(['database'], $this->enrollmentNotification()->via($student));

        NotificationFacade::fake();
        $result = app(NotificationService::class)->notify($student, $this->enrollmentNotification());

        $this->assertTrue($result);
        NotificationFacade::assertSentTo(
            $student,
            EnrollmentConfirmedNotification::class,
            fn (EnrollmentConfirmedNotification $notification, array $channels): bool => $channels === ['database'],
        );
        NotificationFacade::assertNotSentTo(
            $student,
            EnrollmentConfirmedNotification::class,
            fn (EnrollmentConfirmedNotification $notification, array $channels): bool => in_array('mail', $channels, true),
        );
    }

    public function test_unconfigured_or_non_delivering_mailers_never_add_a_mail_channel(): void
    {
        $student = User::factory()->student()->create();

        $scenarios = [
            ['notifications.email.enabled' => false, 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.test', 'mail.from.address' => 'notifications@example.test'],
            ['notifications.email.enabled' => true, 'mail.default' => 'log', 'mail.from.address' => 'notifications@example.test'],
            ['notifications.email.enabled' => true, 'mail.default' => 'array', 'mail.from.address' => 'notifications@example.test'],
            ['notifications.email.enabled' => true, 'mail.default' => 'null', 'mail.from.address' => 'notifications@example.test'],
            ['notifications.email.enabled' => true, 'mail.default' => '', 'mail.from.address' => 'notifications@example.test'],
            ['notifications.email.enabled' => true, 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => '', 'mail.from.address' => 'notifications@example.test'],
            ['notifications.email.enabled' => true, 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.test', 'mail.from.address' => ''],
        ];

        foreach ($scenarios as $scenario) {
            config($scenario);
            $this->assertFalse(NotificationService::emailConfigured(), 'Expected mail transport to be unconfigured.');
            $this->assertSame(['database'], $this->enrollmentNotification()->via($student));
        }

        // Even with the opt-in flag on but the mailer at "log", only the in-app row is stored.
        config([
            'notifications.email.enabled' => true,
            'notifications.email.queue' => false,
            'mail.default' => 'log',
            'mail.from.address' => 'notifications@example.test',
        ]);

        $this->assertTrue(app(NotificationService::class)->notify($student, $this->enrollmentNotification()));
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => $student->getMorphClass(),
            'notifiable_id' => $student->id,
        ]);
        $this->assertNull(AppNotification::query()->firstOrFail()->read_at);
    }

    public function test_configured_smtp_adds_an_optional_mail_channel_with_a_safe_frontend_link(): void
    {
        $this->configureMail();
        $student = User::factory()->student()->create(['name' => 'Email Student']);

        $this->assertTrue(NotificationService::emailConfigured());

        $notification = $this->enrollmentNotification();
        $this->assertSame(['database', 'mail'], $notification->via($student));

        NotificationFacade::fake();
        $this->assertTrue(app(NotificationService::class)->notify($student, $notification));

        NotificationFacade::assertSentTo(
            $student,
            EnrollmentConfirmedNotification::class,
            fn (EnrollmentConfirmedNotification $sent, array $channels): bool => $channels === ['database', 'mail'],
        );
        NotificationFacade::assertSentTo(
            $student,
            EnrollmentConfirmedNotification::class,
            function (EnrollmentConfirmedNotification $sent) use ($student): bool {
                $mail = $sent->toMail($student);

                return $mail->subject === 'Enrollment confirmed'
                    && $mail->actionText === 'Open course'
                    && $mail->actionUrl === 'https://lms.example.test/courseplayer?course=course-1'
                    && str_contains(implode(' ', $mail->introLines), 'Email Course');
            },
        );
    }

    public function test_configured_queued_email_keeps_in_app_persistence_and_dispatches_only_the_mail_job(): void
    {
        $this->configureMail([
            'notifications.email.enabled' => true,
            'notifications.email.queue' => true,
        ]);
        Queue::fake();
        $student = User::factory()->student()->create();

        $result = app(NotificationService::class)->notify($student, $this->enrollmentNotification());

        $this->assertTrue($result);
        $this->assertDatabaseCount('notifications', 1);

        Queue::assertPushed(SendNotificationEmail::class, function (SendNotificationEmail $job) use ($student): bool {
            return (int) $job->recipient->id === (int) $student->id
                && $job->notification instanceof EnrollmentConfirmedNotification;
        });

        NotificationFacade::fake();
        $job = new SendNotificationEmail($student, $this->enrollmentNotification());
        $job->handle();

        NotificationFacade::assertSentTo(
            $student,
            EnrollmentConfirmedNotification::class,
            fn (EnrollmentConfirmedNotification $sent, array $channels): bool => $channels === ['mail'],
        );
    }

    public function test_queued_email_job_does_nothing_when_mail_is_unconfigured(): void
    {
        config([
            'notifications.email.enabled' => true,
            'notifications.email.queue' => true,
            'mail.default' => 'log',
            'mail.from.address' => 'notifications@example.test',
        ]);
        $student = User::factory()->student()->create();

        NotificationFacade::fake();
        (new SendNotificationEmail($student, $this->enrollmentNotification()))->handle();

        NotificationFacade::assertNothingSent();
        $this->assertDatabaseCount('notifications', 0);
    }
}
