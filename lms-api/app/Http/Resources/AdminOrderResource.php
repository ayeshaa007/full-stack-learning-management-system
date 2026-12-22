<?php

namespace App\Http\Resources;

use App\Enums\DiscountType;
use App\Enums\OrderStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Read-only administrative order view with payment and verified-event summaries.
 *
 * @mixin \App\Models\Order
 */
class AdminOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->public_id,
            'reference' => $this->order_reference,
            'status' => $this->status instanceof OrderStatus
                ? $this->status->value
                : (string) $this->status,
            'currency' => $this->currency,
            'subtotalCents' => (int) $this->subtotal_cents,
            'discountCents' => (int) $this->discount_cents,
            'totalCents' => (int) $this->total_cents,
            'couponCode' => $this->coupon_code,
            'customerName' => $this->customer_name,
            'customerEmail' => $this->customer_email,
            'paidAt' => $this->paid_at?->toISOString(),
            'failedAt' => $this->failed_at?->toISOString(),
            'cancelledAt' => $this->cancelled_at?->toISOString(),
            'fulfilledAt' => $this->fulfilled_at?->toISOString(),
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];

        if ($this->relationLoaded('items')) {
            $data['items'] = OrderItemResource::collection($this->items)->resolve($request);
        }

        if ($this->relationLoaded('payments')) {
            $data['payments'] = AdminPaymentResource::collection($this->payments)->resolve($request);
        }

        if ($this->relationLoaded('coupon') && $this->coupon !== null) {
            $data['coupon'] = [
                'code' => $this->coupon->code,
                'description' => $this->coupon->description,
                'discountType' => $this->coupon->discount_type instanceof DiscountType
                    ? $this->coupon->discount_type->value
                    : (string) $this->coupon->discount_type,
                'percentOff' => $this->coupon->percent_off,
                'amountOffCents' => $this->coupon->amount_off_cents,
            ];
        }

        if ($this->relationLoaded('user') && $this->user !== null) {
            $data['student'] = [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ];
        }

        if ($this->relationLoaded('paymentEvents')) {
            $data['paymentEvents'] = $this->paymentEvents
                ->map(fn ($event): array => [
                    'id' => $event->public_id,
                    'eventType' => $event->event_type,
                    'provider' => $event->provider,
                    'signatureVerified' => (bool) $event->signature_verified,
                    'processedAt' => $event->processed_at?->toISOString(),
                    'processingError' => $event->processing_error,
                    'createdAt' => $event->created_at?->toISOString(),
                ])
                ->values()
                ->all();
        }

        return $data;
    }
}
