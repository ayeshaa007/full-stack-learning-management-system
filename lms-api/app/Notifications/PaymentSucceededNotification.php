<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Support\NotificationDestinations;

class PaymentSucceededNotification extends LmsNotification
{
    public function __construct(
        public string $orderId,
        public string $orderReference,
        public string $paymentId,
        public int $totalCents,
        public string $currency,
        public ?string $courseTitle = null,
    ) {}

    public static function fromModels(Order $order, Payment $payment, ?string $courseTitle = null): self
    {
        return new self(
            (string) $order->public_id,
            (string) $order->order_reference,
            (string) $payment->public_id,
            (int) $order->total_cents,
            (string) $order->currency,
            $courseTitle,
        );
    }

    public function eventName(): string
    {
        return 'payment.succeeded';
    }

    public function dedupeKey(User $notifiable): string
    {
        return 'payment:succeeded:'.$this->paymentId;
    }

    public function payload(User $notifiable): array
    {
        $amount = number_format($this->totalCents / 100, 2, '.', '').' '.$this->currency;
        $courseLine = $this->courseTitle ? ' for "'.$this->courseTitle.'"' : '';

        return [
            'category' => 'payment',
            'title' => 'Payment successful',
            'message' => 'Your payment of '.$amount.$courseLine.' was confirmed for order '.$this->orderReference.'. Your enrollment is active.',
            'actionLabel' => 'View order',
            'actionUrl' => NotificationDestinations::studentOrders(),
            'metadata' => [
                'orderId' => $this->orderId,
                'orderReference' => $this->orderReference,
                'paymentId' => $this->paymentId,
                'amountCents' => $this->totalCents,
                'currency' => $this->currency,
                'courseTitle' => $this->courseTitle,
            ],
        ];
    }
}
