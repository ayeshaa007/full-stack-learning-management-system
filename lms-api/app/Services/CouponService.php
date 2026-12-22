<?php

namespace App\Services;

use App\Enums\DiscountType;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Order;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class CouponService
{
    public function normalizeCode(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        $normalized = strtoupper(trim($code));

        return $normalized === '' ? null : $normalized;
    }

    /**
     * Resolve and validate a coupon for a checkout inside the caller's transaction.
     * The coupon row is locked so usage limits cannot be exceeded concurrently.
     */
    public function resolveForCheckout(?string $code, int $subtotalCents, string $currency, User $user): ?Coupon
    {
        $normalized = $this->normalizeCode($code);

        if ($normalized === null) {
            return null;
        }

        $coupon = Coupon::query()
            ->where('code', $normalized)
            ->lockForUpdate()
            ->first();

        if ($coupon === null) {
            throw ValidationException::withMessages([
                'coupon_code' => 'Invalid coupon code.',
            ]);
        }

        $this->assertValidForCheckout($coupon, $subtotalCents, $currency, $user);

        return $coupon;
    }

    public function assertValidForCheckout(Coupon $coupon, int $subtotalCents, string $currency, User $user): void
    {
        $this->assertDiscountConfiguration($coupon);

        if (! $coupon->is_active) {
            throw ValidationException::withMessages([
                'coupon_code' => 'This coupon is no longer active.',
            ]);
        }

        $now = now();

        if ($coupon->starts_at !== null && $now->lt($coupon->starts_at)) {
            throw ValidationException::withMessages([
                'coupon_code' => 'This coupon is not active yet.',
            ]);
        }

        if ($coupon->expires_at !== null && $now->gt($coupon->expires_at)) {
            throw ValidationException::withMessages([
                'coupon_code' => 'This coupon has expired.',
            ]);
        }

        if (strtoupper((string) $coupon->currency) !== strtoupper($currency)) {
            throw ValidationException::withMessages([
                'coupon_code' => 'This coupon is not valid for this currency.',
            ]);
        }

        if ($coupon->min_order_cents !== null && $subtotalCents < (int) $coupon->min_order_cents) {
            throw ValidationException::withMessages([
                'coupon_code' => 'This order does not meet the minimum purchase requirement for this coupon.',
            ]);
        }

        $active = CouponRedemption::query()
            ->where('coupon_id', $coupon->id)
            ->whereNull('released_at');

        if ($coupon->usage_limit !== null && (clone $active)->count() >= (int) $coupon->usage_limit) {
            throw ValidationException::withMessages([
                'coupon_code' => 'This coupon has reached its usage limit.',
            ]);
        }

        if ($coupon->usage_limit_per_user !== null
            && (clone $active)->where('user_id', $user->id)->count() >= (int) $coupon->usage_limit_per_user) {
            throw ValidationException::withMessages([
                'coupon_code' => 'You have reached the usage limit for this coupon.',
            ]);
        }
    }

    public function calculateDiscount(Coupon $coupon, int $subtotalCents): int
    {
        $this->assertDiscountConfiguration($coupon);

        if ($subtotalCents <= 0) {
            return 0;
        }

        if ($coupon->discount_type === DiscountType::Percentage) {
            $discount = intdiv($subtotalCents * (int) $coupon->percent_off, 100);
        } else {
            $discount = min((int) $coupon->amount_off_cents, $subtotalCents);
        }

        return max(0, $discount);
    }

    public function reserve(Coupon $coupon, Order $order, User $user, int $discountCents, string $currency): CouponRedemption
    {
        $redemption = new CouponRedemption();
        $redemption->coupon_id = $coupon->id;
        $redemption->user_id = $user->id;
        $redemption->order_id = $order->id;
        $redemption->discount_cents = $discountCents;
        $redemption->currency = strtoupper($currency);
        $redemption->redeemed_at = now();
        $redemption->released_at = null;
        $redemption->release_reason = null;
        $redemption->save();

        return $redemption;
    }

    /**
     * Release a reservation without deleting the redemption record.
     */
    public function releaseForOrder(Order $order, string $reason): void
    {
        $redemption = CouponRedemption::query()
            ->where('order_id', $order->id)
            ->whereNull('released_at')
            ->lockForUpdate()
            ->first();

        if ($redemption === null) {
            return;
        }

        $redemption->released_at = now();
        $redemption->release_reason = $reason;
        $redemption->save();
    }

    private function assertDiscountConfiguration(Coupon $coupon): void
    {
        if ($coupon->discount_type === DiscountType::Percentage) {
            $valid = $coupon->percent_off !== null
                && (int) $coupon->percent_off >= 1
                && (int) $coupon->percent_off <= 100
                && $coupon->amount_off_cents === null;
        } else {
            $valid = $coupon->amount_off_cents !== null
                && (int) $coupon->amount_off_cents > 0
                && $coupon->percent_off === null;
        }

        if (! $valid) {
            throw ValidationException::withMessages([
                'coupon_code' => 'This coupon is not configured correctly.',
            ]);
        }
    }
}
