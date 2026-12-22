<?php

namespace App\Notifications;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\User;
use App\Support\NotificationDestinations;

class CertificateIssuedNotification extends LmsNotification
{
    public function __construct(
        public string $certificateId,
        public string $certificateNumber,
        public string $verificationCode,
        public string $courseId,
        public string $courseTitle,
    ) {}

    public static function fromModels(Certificate $certificate, Course $course): self
    {
        return new self(
            (string) $certificate->public_id,
            (string) $certificate->certificate_number,
            (string) $certificate->verification_code,
            (string) $course->public_id,
            (string) $course->title,
        );
    }

    public function eventName(): string
    {
        return 'certificate.issued';
    }

    public function dedupeKey(User $notifiable): string
    {
        return 'certificate:issued:'.$this->certificateId;
    }

    public function payload(User $notifiable): array
    {
        return [
            'category' => 'certificate',
            'title' => 'Certificate issued',
            'message' => 'Your certificate for completing "'.$this->courseTitle.'" is ready to view and download.',
            'actionLabel' => 'View certificates',
            'actionUrl' => NotificationDestinations::studentCertificates(),
            'metadata' => [
                'certificateId' => $this->certificateId,
                'certificateNumber' => $this->certificateNumber,
                'verificationCode' => $this->verificationCode,
                'courseId' => $this->courseId,
                'courseTitle' => $this->courseTitle,
            ],
        ];
    }
}
