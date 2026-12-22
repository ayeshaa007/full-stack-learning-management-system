<?php

namespace App\Enums;

enum PaymentEventType: string
{
    case PaymentPending = 'payment.pending';
    case PaymentSucceeded = 'payment.succeeded';
    case PaymentFailed = 'payment.failed';
    case PaymentCancelled = 'payment.cancelled';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function status(): PaymentStatus
    {
        return match ($this) {
            self::PaymentPending => PaymentStatus::Pending,
            self::PaymentSucceeded => PaymentStatus::Succeeded,
            self::PaymentFailed => PaymentStatus::Failed,
            self::PaymentCancelled => PaymentStatus::Cancelled,
        };
    }
}
