<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Course;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_reference' => 'ORD-'.Str::ulid(),
            'user_id' => User::factory()->student(),
            'course_id' => Course::factory()->published()->state(['price_cents' => 4999]),
            'coupon_id' => null,
            'idempotency_key' => null,
            'status' => OrderStatus::Pending,
            'currency' => 'USD',
            'subtotal_cents' => 4999,
            'discount_cents' => 0,
            'total_cents' => 4999,
            'coupon_code' => null,
            'customer_name' => 'Test Student',
            'customer_email' => 'student@example.test',
            'paid_at' => null,
            'failed_at' => null,
            'cancelled_at' => null,
            'fulfilled_at' => null,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::Paid,
            'paid_at' => now(),
            'fulfilled_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::Failed,
            'failed_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::Cancelled,
            'cancelled_at' => now(),
        ]);
    }
}
