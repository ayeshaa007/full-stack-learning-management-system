<?php

namespace Database\Factories;

use App\Models\PaymentEvent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PaymentEvent>
 */
class PaymentEventFactory extends Factory
{
    protected $model = PaymentEvent::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payment_id' => null,
            'order_id' => null,
            'provider' => 'sandbox',
            'provider_event_id' => 'evt_'.Str::ulid(),
            'event_type' => 'payment.pending',
            'payload' => '{}',
            'signature_verified' => true,
            'processed_at' => null,
            'processing_error' => null,
        ];
    }
}
