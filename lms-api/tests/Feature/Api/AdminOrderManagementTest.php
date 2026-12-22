<?php

namespace Tests\Feature\Api;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminOrderManagementTest extends TestCase
{
    use RefreshDatabase;

    private function withUser(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test-token')->plainTextToken);
    }

    public function test_admin_can_list_search_filter_and_paginate_orders_with_safe_payment_summaries(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create(['name' => 'Buyer Student', 'email' => 'buyer@example.com']);
        $otherStudent = User::factory()->student()->create(['name' => 'Other Buyer', 'email' => 'other@example.com']);

        $paidOrder = Order::factory()->paid()->for($student, 'user')->create([
            'order_reference' => 'ORD-PAID-001',
            'customer_name' => 'Buyer Student',
            'customer_email' => 'buyer@example.com',
            'total_cents' => 4999,
        ]);
        OrderItem::factory()->for($paidOrder, 'order')->create([
            'course_title' => 'Purchased Course',
            'unit_price_cents' => 4999,
            'line_total_cents' => 4999,
        ]);
        $payment = Payment::factory()->for($paidOrder, 'order')->succeeded()->create([
            'user_id' => $student->id,
            'provider' => 'sandbox',
            'provider_payment_id' => 'sbx_PAID123456',
            'currency' => 'USD',
            'amount_cents' => 4999,
            'provider_checkout_url' => 'https://checkout.sandbox.test/session/secret-token',
        ]);

        $pendingOrder = Order::factory()->for($otherStudent, 'user')->create([
            'order_reference' => 'ORD-PENDING-002',
            'customer_name' => 'Other Buyer',
            'customer_email' => 'other@example.com',
        ]);
        Payment::factory()->for($pendingOrder, 'order')->create([
            'user_id' => $otherStudent->id,
            'provider_payment_id' => 'sbx_PENDING999',
        ]);

        $response = $this->withUser($admin)->getJson('/api/v1/admin/orders?per_page=1&page=1');

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Orders retrieved successfully.')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.pagination.currentPage', 1)
            ->assertJsonPath('data.pagination.lastPage', 2);

        $listJson = $response->getContent();
        $this->assertStringNotContainsString('checkout.sandbox.test', $listJson);
        $this->assertStringNotContainsString('provider_checkout_url', $listJson);
        $this->assertStringNotContainsString('checkoutUrl', $listJson);

        $this->withUser($admin)
            ->getJson('/api/v1/admin/orders?search=ORD-PAID-001')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.reference', 'ORD-PAID-001')
            ->assertJsonPath('data.items.0.status', 'paid')
            ->assertJsonPath('data.items.0.totalCents', 4999)
            ->assertJsonPath('data.items.0.payments.0.id', $payment->public_id)
            ->assertJsonPath('data.items.0.payments.0.providerPaymentId', 'sbx_PAID123456')
            ->assertJsonPath('data.items.0.items.0.courseTitle', 'Purchased Course');

        $this->withUser($admin)
            ->getJson('/api/v1/admin/orders?search=sbx_PENDING999')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.reference', 'ORD-PENDING-002');

        $this->withUser($admin)
            ->getJson('/api/v1/admin/orders?status=paid')
            ->assertOk()
            ->assertJsonCount(1, 'data.items');

        $this->withUser($admin)
            ->getJson('/api/v1/admin/orders?payment_status=succeeded')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.reference', 'ORD-PAID-001');

        $this->withUser($admin)
            ->getJson('/api/v1/admin/orders?status=bogus')
            ->assertStatus(422);
        $this->withUser($admin)
            ->getJson('/api/v1/admin/orders?payment_status=bogus')
            ->assertStatus(422);
        $this->withUser($admin)
            ->getJson('/api/v1/admin/orders?per_page=0')
            ->assertStatus(422);
    }

    public function test_admin_can_inspect_order_and_payment_details_without_private_payloads(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create(['name' => 'Buyer Student', 'email' => 'buyer@example.com']);
        $order = Order::factory()->paid()->for($student, 'user')->create([
            'order_reference' => 'ORD-DETAIL-001',
            'customer_email' => 'buyer@example.com',
        ]);
        OrderItem::factory()->for($order, 'order')->create([
            'course_title' => 'Detailed Course',
            'unit_price_cents' => 4999,
            'line_total_cents' => 4999,
        ]);
        $payment = Payment::factory()->for($order, 'order')->succeeded()->create([
            'user_id' => $student->id,
            'provider_payment_id' => 'sbx_DETAIL123',
            'provider_checkout_url' => 'https://checkout.sandbox.test/session/private',
        ]);
        $event = PaymentEvent::factory()->create([
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'provider_event_id' => 'evt_private_identifier',
            'event_type' => 'payment.succeeded',
            'payload' => '{"secret":"super-secret-payload"}',
            'signature_verified' => true,
            'processed_at' => now(),
        ]);

        $response = $this->withUser($admin)
            ->getJson('/api/v1/admin/orders/'.$order->public_id);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Order retrieved successfully.')
            ->assertJsonPath('data.id', $order->public_id)
            ->assertJsonPath('data.reference', 'ORD-DETAIL-001')
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.totalCents', 4999)
            ->assertJsonPath('data.customerEmail', 'buyer@example.com')
            ->assertJsonPath('data.student.name', 'Buyer Student')
            ->assertJsonPath('data.items.0.courseTitle', 'Detailed Course')
            ->assertJsonPath('data.payments.0.id', $payment->public_id)
            ->assertJsonPath('data.payments.0.status', 'succeeded')
            ->assertJsonPath('data.payments.0.amountCents', 4999)
            ->assertJsonPath('data.paymentEvents.0.id', $event->public_id)
            ->assertJsonPath('data.paymentEvents.0.eventType', 'payment.succeeded')
            ->assertJsonPath('data.paymentEvents.0.signatureVerified', true);

        $response
            ->assertJsonMissingPath('data.payments.0.checkoutUrl')
            ->assertJsonMissingPath('data.payments.0.provider_checkout_url')
            ->assertJsonMissingPath('data.paymentEvents.0.payload')
            ->assertJsonMissingPath('data.paymentEvents.0.providerEventId')
            ->assertJsonMissingPath('data.paymentEvents.0.provider_event_id');

        $raw = $response->getContent();
        $this->assertStringNotContainsString('checkout.sandbox.test', $raw);
        $this->assertStringNotContainsString('super-secret-payload', $raw);
        $this->assertStringNotContainsString('evt_private_identifier', $raw);
        $this->assertStringNotContainsString('password', $raw);

        $this->withUser($admin)
            ->getJson('/api/v1/admin/orders/01J00000000000000000000000')
            ->assertStatus(404)
            ->assertJsonPath('message', 'Resource not found.');
    }

    public function test_admin_order_and_payment_records_have_no_mutating_endpoints_and_remain_unchanged(): void
    {
        $admin = User::factory()->admin()->create();
        $order = Order::factory()->for(User::factory()->student(), 'user')->create([
            'total_cents' => 4999,
        ]);
        $payment = Payment::factory()->for($order, 'order')->create([
            'amount_cents' => 4999,
        ]);
        $before = [
            'order_status' => $order->status->value,
            'order_paid_at' => $order->paid_at,
            'payment_status' => $payment->status->value,
            'payment_provider_payment_id' => $payment->provider_payment_id,
            'payment_count' => Payment::query()->count(),
            'order_count' => Order::query()->count(),
        ];

        $attempts = [
            ['POST', '/api/v1/admin/orders', ['status' => 'paid']],
            ['PATCH', '/api/v1/admin/orders/'.$order->public_id, ['status' => 'paid']],
            ['PUT', '/api/v1/admin/orders/'.$order->public_id, ['status' => 'paid']],
            ['DELETE', '/api/v1/admin/orders/'.$order->public_id],
            ['POST', '/api/v1/admin/orders/'.$order->public_id.'/refund', []],
            ['PATCH', '/api/v1/admin/orders/'.$order->public_id.'/payments/'.$payment->public_id, ['status' => 'succeeded']],
            ['POST', '/api/v1/admin/payments', ['status' => 'succeeded', 'amount_cents' => 0]],
        ];

        foreach ($attempts as $attempt) {
            [$method, $url] = $attempt;
            $payload = $attempt[2] ?? [];
            $status = $this->withUser($admin)->json($method, $url, $payload)->getStatusCode();
            $this->assertContains($status, [404, 405], "Unexpected status {$status} for {$method} {$url}");
        }

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => $before['order_status'],
            'paid_at' => $before['order_paid_at'],
        ]);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => $before['payment_status'],
            'provider_payment_id' => $before['payment_provider_payment_id'],
        ]);
        $this->assertSame($before['payment_count'], Payment::query()->count());
        $this->assertSame($before['order_count'], Order::query()->count());
    }
}
