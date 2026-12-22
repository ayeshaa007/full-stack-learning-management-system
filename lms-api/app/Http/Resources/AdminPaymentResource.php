<?php

namespace App\Http\Resources;

use App\Enums\PaymentStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Read-only admin payment view. Provider checkout URLs are intentionally omitted.
 *
 * @mixin \App\Models\Payment
 */
class AdminPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'provider' => $this->provider,
            'providerPaymentId' => $this->provider_payment_id,
            'status' => $this->status instanceof PaymentStatus
                ? $this->status->value
                : (string) $this->status,
            'currency' => $this->currency,
            'amountCents' => (int) $this->amount_cents,
            'failureMessage' => $this->failure_message,
            'paidAt' => $this->paid_at?->toISOString(),
            'failedAt' => $this->failed_at?->toISOString(),
            'cancelledAt' => $this->cancelled_at?->toISOString(),
            'createdAt' => $this->created_at?->toISOString(),
        ];
    }
}
