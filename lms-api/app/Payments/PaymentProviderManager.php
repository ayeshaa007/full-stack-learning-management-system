<?php

namespace App\Payments;

use App\Payments\Contracts\PaymentProvider;
use App\Payments\Exceptions\PaymentProviderNotConfiguredException;
use App\Payments\Providers\Sandbox\SandboxPaymentProvider;

class PaymentProviderManager
{
    public function driver(?string $name = null): PaymentProvider
    {
        $provider = strtolower(trim((string) ($name ?? config('commerce.payment_provider', ''))));

        if ($provider === '') {
            throw new PaymentProviderNotConfiguredException('No payment provider is configured.');
        }

        return match ($provider) {
            'sandbox' => $this->sandbox(),
            default => throw new PaymentProviderNotConfiguredException('The configured payment provider is not supported.'),
        };
    }

    private function sandbox(): PaymentProvider
    {
        $secret = trim((string) config('commerce.providers.sandbox.webhook_secret', ''));

        if ($secret === '') {
            throw new PaymentProviderNotConfiguredException('The sandbox payment provider is not configured.');
        }

        $tolerance = max(1, (int) config('commerce.providers.sandbox.webhook_tolerance', 300));

        return new SandboxPaymentProvider($secret, $tolerance);
    }
}
