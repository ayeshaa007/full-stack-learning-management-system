<?php

namespace App\Payments\Providers\Sandbox;

use App\Enums\PaymentEventType;
use App\Models\Order;
use App\Models\Payment;
use App\Payments\Contracts\PaymentProvider;
use App\Payments\DTO\PaymentInitiationResult;
use App\Payments\DTO\PaymentVerificationResult;
use App\Payments\DTO\PaymentWebhookEvent;
use App\Payments\Exceptions\PaymentVerificationException;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Clearly separated sandbox/test payment adapter.
 *
 * It never marks a payment as successful on its own. Payment initiation only
 * creates a pending provider reference. State transitions require a signed
 * webhook event (verified with the configured test secret) whose reference,
 * amount and currency match the stored payment. Live payments are not enabled.
 */
final class SandboxPaymentProvider implements PaymentProvider
{
    public function __construct(
        private readonly string $webhookSecret,
        private readonly int $toleranceSeconds = 300,
    ) {
        if (trim($this->webhookSecret) === '') {
            throw new \InvalidArgumentException('Sandbox webhook secret must not be empty.');
        }
    }

    public function name(): string
    {
        return 'sandbox';
    }

    public function initiate(Order $order, Payment $payment): PaymentInitiationResult
    {
        if (strtolower((string) $payment->provider) !== $this->name()) {
            throw new \InvalidArgumentException('Payment does not belong to the sandbox provider.');
        }

        // No success is implied here; the payment stays pending until a
        // verified signed webhook event is processed server-side.
        return new PaymentInitiationResult(
            providerReference: 'sbx_'.Str::ulid(),
            checkoutUrl: null,
            clientData: [
                'mode' => 'sandbox',
                'message' => 'Sandbox payment awaiting a verified signed webhook event.',
            ],
        );
    }

    public function verifyWebhook(string $payload, ?string $signature, ?string $timestamp): bool
    {
        if ($signature === null || $timestamp === null) {
            return false;
        }

        $signature = trim($signature);
        $timestamp = trim($timestamp);

        if ($signature === '' || $timestamp === '' || ! ctype_digit($timestamp)) {
            return false;
        }

        $tolerance = max(1, $this->toleranceSeconds);
        if (abs(now()->timestamp - (int) $timestamp) > $tolerance) {
            return false;
        }

        $provided = str_starts_with($signature, 'sha256=')
            ? substr($signature, 7)
            : $signature;

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $this->webhookSecret);

        return hash_equals($expected, strtolower($provided));
    }

    public function parseWebhook(string $payload): PaymentWebhookEvent
    {
        try {
            $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidArgumentException('The webhook payload is not valid JSON.');
        }

        if (! is_array($decoded)) {
            throw new InvalidArgumentException('The webhook payload must be a JSON object.');
        }

        $eventId = $decoded['id'] ?? null;
        $type = $decoded['type'] ?? null;
        $data = $decoded['data'] ?? null;

        if (! is_string($eventId) || trim($eventId) === '' || strlen($eventId) > 191) {
            throw new InvalidArgumentException('The webhook event id is invalid.');
        }

        if (! is_string($type)) {
            throw new InvalidArgumentException('The webhook event type is invalid.');
        }

        $eventType = PaymentEventType::tryFrom($type);
        if ($eventType === null) {
            throw new InvalidArgumentException('The webhook event type is not supported.');
        }

        if (! is_array($data)) {
            throw new InvalidArgumentException('The webhook event data is invalid.');
        }

        $providerPaymentId = $data['payment_id'] ?? null;
        $amountCents = $data['amount_cents'] ?? null;
        $currency = $data['currency'] ?? null;

        if (! is_string($providerPaymentId) || trim($providerPaymentId) === '' || strlen($providerPaymentId) > 191) {
            throw new InvalidArgumentException('The webhook payment reference is invalid.');
        }

        if (! is_int($amountCents) || $amountCents < 0) {
            throw new InvalidArgumentException('The webhook amount is invalid.');
        }

        if (! is_string($currency) || ! preg_match('/^[A-Za-z]{3}$/', $currency)) {
            throw new InvalidArgumentException('The webhook currency is invalid.');
        }

        return new PaymentWebhookEvent(
            eventId: $eventId,
            type: $eventType,
            providerPaymentId: $providerPaymentId,
            amountCents: $amountCents,
            currency: strtoupper($currency),
        );
    }

    public function verifyPayment(Payment $payment, ?PaymentWebhookEvent $event = null): PaymentVerificationResult
    {
        if (strtolower((string) $payment->provider) !== $this->name()) {
            throw new PaymentVerificationException('Payment provider mismatch.');
        }

        if ($payment->provider_payment_id === null || $payment->provider_payment_id === '') {
            throw new PaymentVerificationException('Payment has no provider reference.');
        }

        if ($event === null) {
            return new PaymentVerificationResult(
                status: $payment->status,
                amountCents: (int) $payment->amount_cents,
                currency: strtoupper((string) $payment->currency),
                providerReference: $payment->provider_payment_id,
            );
        }

        if (! hash_equals((string) $payment->provider_payment_id, $event->providerPaymentId)) {
            throw new PaymentVerificationException('Payment reference mismatch.');
        }

        if ((int) $payment->amount_cents !== $event->amountCents) {
            throw new PaymentVerificationException('Payment amount mismatch.');
        }

        if (strtoupper((string) $payment->currency) !== $event->currency) {
            throw new PaymentVerificationException('Payment currency mismatch.');
        }

        return new PaymentVerificationResult(
            status: $event->status(),
            amountCents: $event->amountCents,
            currency: $event->currency,
            providerReference: $payment->provider_payment_id,
        );
    }
}
