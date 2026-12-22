<?php

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'user_id' => User::factory()->student(),
            'provider' => 'sandbox',
            'provider_payment_id' => null,
            'status' => PaymentStatus::Pending,
            'currency' => 'USD',
            'amount_cents' => 4999,
            'provider_checkout_url' => null,
            'failure_message' => null,
            'paid_at' => null,
            'failed_at' => null,
            'cancelled_at' => null,
        ];
    }

    public function succeeded(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Succeeded,
            'provider_payment_id' => 'sbx_'.fake()->unique()->bothify('????????????'),
            'paid_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Failed,
            'failed_at' => now(),
            'failure_message' => 'Payment failed.',
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Cancelled,
            'cancelled_at' => now(),
        ]);
    }
}
