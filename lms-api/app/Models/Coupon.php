<?php

namespace App\Models;

use App\Enums\DiscountType;
use App\Models\Concerns\HasPublicId;
use Database\Factories\CouponFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code',
    'description',
    'discount_type',
    'percent_off',
    'amount_off_cents',
    'currency',
    'min_order_cents',
    'usage_limit',
    'usage_limit_per_user',
    'is_active',
    'starts_at',
    'expires_at',
])]
class Coupon extends Model
{
    /** @use HasFactory<CouponFactory> */
    use HasFactory, HasPublicId;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discount_type' => DiscountType::class,
            'percent_off' => 'integer',
            'amount_off_cents' => 'integer',
            'min_order_cents' => 'integer',
            'usage_limit' => 'integer',
            'usage_limit_per_user' => 'integer',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<CouponRedemption, $this>
     */
    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
