<?php

namespace App\Payments\DTO;

final readonly class PaymentInitiationResult
{
    /**
     * @param  array<string, mixed>  $clientData
     */
    public function __construct(
        public string $providerReference,
        public ?string $checkoutUrl = null,
        public array $clientData = [],
    ) {}
}
