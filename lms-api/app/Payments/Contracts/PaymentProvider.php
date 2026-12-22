<?php

namespace App\Payments\Contracts;

use App\Models\Order;
use App\Models\Payment;
use App\Payments\DTO\PaymentInitiationResult;
use App\Payments\DTO\PaymentVerificationResult;
use App\Payments\DTO\PaymentWebhookEvent;

interface PaymentProvider
{
    public function name(): string;

    public function initiate(Order $order, Payment $payment): PaymentInitiationResult;

    public function verifyPayment(Payment $payment, ?PaymentWebhookEvent $event = null): PaymentVerificationResult;

    public function verifyWebhook(string $payload, ?string $signature, ?string $timestamp): bool;

    public function parseWebhook(string $payload): PaymentWebhookEvent;
}
