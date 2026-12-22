<?php

namespace App\Payments\DTO;

use App\Enums\PaymentStatus;

final readonly class PaymentVerificationResult
{
    public function __construct(
        public PaymentStatus $status,
        public int $amountCents,
        public string $currency,
        public ?string $providerReference = null,
    ) {}
}
