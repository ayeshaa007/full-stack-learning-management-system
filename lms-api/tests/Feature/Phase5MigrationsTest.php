<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase5MigrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase_five_commerce_tables_exist_with_expected_columns(): void
    {
        foreach ([
            'coupons' => [
                'public_id', 'code', 'description', 'discount_type', 'percent_off', 'amount_off_cents',
                'currency', 'min_order_cents', 'usage_limit', 'usage_limit_per_user', 'is_active',
                'starts_at', 'expires_at', 'created_at', 'updated_at',
            ],
            'orders' => [
                'public_id', 'order_reference', 'user_id', 'course_id', 'coupon_id', 'idempotency_key',
                'status', 'currency', 'subtotal_cents', 'discount_cents', 'total_cents', 'coupon_code',
                'customer_name', 'customer_email', 'fulfillment_error', 'paid_at', 'failed_at',
                'cancelled_at', 'fulfilled_at', 'created_at', 'updated_at',
            ],
            'order_items' => [
                'public_id', 'order_id', 'course_id', 'instructor_id', 'course_public_id', 'course_title',
                'instructor_name', 'course_level', 'course_start_date', 'unit_price_cents', 'quantity',
                'line_total_cents', 'currency', 'created_at', 'updated_at',
            ],
            'payments' => [
                'public_id', 'order_id', 'user_id', 'provider', 'provider_payment_id', 'status',
                'currency', 'amount_cents', 'provider_checkout_url', 'failure_message', 'paid_at',
                'failed_at', 'cancelled_at', 'created_at', 'updated_at',
            ],
            'payment_events' => [
                'public_id', 'payment_id', 'order_id', 'provider', 'provider_event_id', 'event_type',
                'payload', 'signature_verified', 'processed_at', 'processing_error', 'created_at', 'updated_at',
            ],
            'coupon_redemptions' => [
                'public_id', 'coupon_id', 'user_id', 'order_id', 'discount_cents', 'currency',
                'redeemed_at', 'released_at', 'release_reason', 'created_at', 'updated_at',
            ],
        ] as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), "Expected table [{$table}] to exist.");

            foreach ($columns as $column) {
                $this->assertTrue(
                    Schema::hasColumn($table, $column),
                    "Expected column [{$table}.{$column}] to exist."
                );
            }
        }
    }
}
