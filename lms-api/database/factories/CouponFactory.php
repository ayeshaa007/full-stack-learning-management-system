<?php

namespace Database\Factories;

use App\Enums\DiscountType;
use App\Models\Coupon;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Coupon>
 */
class CouponFactory extends Factory
{
    protected $model = Coupon::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper('SAVE'.fake()->unique()->numerify('######').Str::upper(Str::random(2))),
            'description' => fake()->sentence(4),
            'discount_type' => DiscountType::Percentage,
            'percent_off' => 10,
            'amount_off_cents' => null,
            'currency' => 'USD',
            'min_order_cents' => null,
            'usage_limit' => null,
            'usage_limit_per_user' => null,
            'is_active' => true,
            'starts_at' => null,
            'expires_at' => null,
        ];
    }

    public function percentage(int $percent): static
    {
        return $this->state(fn (array $attributes) => [
            'discount_type' => DiscountType::Percentage,
            'percent_off' => $percent,
            'amount_off_cents' => null,
        ]);
    }

    public function fixed(int $cents): static
    {
        return $this->state(fn (array $attributes) => [
            'discount_type' => DiscountType::Fixed,
            'percent_off' => null,
            'amount_off_cents' => $cents,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subDay(),
        ]);
    }

    public function notStarted(): static
    {
        return $this->state(fn (array $attributes) => [
            'starts_at' => now()->addDay(),
        ]);
    }
}
