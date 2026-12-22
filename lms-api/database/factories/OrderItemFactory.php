<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    protected $model = OrderItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'course_id' => null,
            'instructor_id' => null,
            'course_public_id' => (string) Str::ulid(),
            'course_title' => fake()->sentence(4),
            'instructor_name' => fake()->name(),
            'course_level' => 'Beginner',
            'course_start_date' => now()->addDays(7)->toDateString(),
            'unit_price_cents' => 4999,
            'quantity' => 1,
            'line_total_cents' => 4999,
            'currency' => 'USD',
        ];
    }
}
