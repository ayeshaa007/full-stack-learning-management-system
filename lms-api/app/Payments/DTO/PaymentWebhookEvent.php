<?php

namespace App\Payments\DTO;

use App\Enums\PaymentEventType;
use App\Enums\PaymentStatus;

final readonly class PaymentWebhookEvent
{
    public function __construct(
        public string $eventId,
        public PaymentEventType $type,
        public string $providerPaymentId,
        public int $amountCents,
        public string $currency,
    ) {}

    public function status(): PaymentStatus
    {
        return $this->type->status();
    }
}
