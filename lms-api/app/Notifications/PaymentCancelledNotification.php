<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Support\NotificationDestinations;

class PaymentCancelledNotification extends LmsNotification
{
    public function __construct(
        public string $orderId,
        public string $orderReference,
        public string $paymentId,
    ) {}

    public static function fromModels(Order $order, Payment $payment): self
    {
        return new self(
            (string) $order->public_id,
            (string) $order->order_reference,
            (string) $payment->public_id,
        );
    }

    public function eventName(): string
    {
        return 'payment.cancelled';
    }

    public function dedupeKey(User $notifiable): string
    {
        return 'payment:cancelled:'.$this->paymentId;
    }

    public function payload(User $notifiable): array
    {
        return [
            'category' => 'payment',
            'title' => 'Payment cancelled',
            'message' => 'The payment for order '.$this->orderReference.' was cancelled. No course access was granted.',
            'actionLabel' => 'View order',
            'actionUrl' => NotificationDestinations::studentOrders(),
            'metadata' => [
                'orderId' => $this->orderId,
                'orderReference' => $this->orderReference,
                'paymentId' => $this->paymentId,
            ],
        ];
    }
}
