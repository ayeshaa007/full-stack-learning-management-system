<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Support\NotificationDestinations;

class PaymentFailedNotification extends LmsNotification
{
    public function __construct(
        public string $orderId,
        public string $orderReference,
        public string $paymentId,
        public ?string $failureMessage = null,
    ) {}

    public static function fromModels(Order $order, Payment $payment): self
    {
        return new self(
            (string) $order->public_id,
            (string) $order->order_reference,
            (string) $payment->public_id,
            $payment->failure_message,
        );
    }

    public function eventName(): string
    {
        return 'payment.failed';
    }

    public function dedupeKey(User $notifiable): string
    {
        return 'payment:failed:'.$this->paymentId;
    }

    public function payload(User $notifiable): array
    {
        $detail = $this->failureMessage ? ' '.$this->failureMessage : '';

        return [
            'category' => 'payment',
            'title' => 'Payment failed',
            'message' => 'The payment for order '.$this->orderReference.' failed.'.$detail.' No course access was granted.',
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
