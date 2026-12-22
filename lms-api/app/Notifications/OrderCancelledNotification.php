<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\User;
use App\Support\NotificationDestinations;

class OrderCancelledNotification extends LmsNotification
{
    public function __construct(
        public string $orderId,
        public string $orderReference,
    ) {}

    public static function fromModel(Order $order): self
    {
        return new self(
            (string) $order->public_id,
            (string) $order->order_reference,
        );
    }

    public function eventName(): string
    {
        return 'order.cancelled';
    }

    public function dedupeKey(User $notifiable): string
    {
        return 'order:cancelled:'.$this->orderId;
    }

    public function payload(User $notifiable): array
    {
        return [
            'category' => 'order',
            'title' => 'Order cancelled',
            'message' => 'Order '.$this->orderReference.' has been cancelled. No payment will be collected for it.',
            'actionLabel' => 'View orders',
            'actionUrl' => NotificationDestinations::studentOrders(),
            'metadata' => [
                'orderId' => $this->orderId,
                'orderReference' => $this->orderReference,
            ],
        ];
    }
}
