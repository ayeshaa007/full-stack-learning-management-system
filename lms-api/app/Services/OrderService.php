<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\OrderCancelledNotification;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(
        private readonly CouponService $couponService,
        private readonly NotificationService $notifications,
    ) {}

    public function cancel(User $student, Order $order): Order
    {
        return DB::transaction(function () use ($student, $order): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ((int) $locked->user_id !== (int) $student->id) {
                abort(403);
            }

            if ($locked->status === OrderStatus::Paid) {
                abort(409, 'Paid orders cannot be cancelled.');
            }

            if ($locked->status === OrderStatus::Failed) {
                abort(409, 'Failed orders cannot be cancelled.');
            }

            if ($locked->status === OrderStatus::Cancelled) {
                return $this->loadForResponse($locked);
            }

            $locked->status = OrderStatus::Cancelled;
            $locked->cancelled_at = now();
            $locked->save();

            $pendingPayments = Payment::query()
                ->where('order_id', $locked->id)
                ->where('status', PaymentStatus::Pending)
                ->lockForUpdate()
                ->get();

            foreach ($pendingPayments as $payment) {
                $payment->status = PaymentStatus::Cancelled;
                $payment->cancelled_at = now();
                $payment->save();
            }

            $this->couponService->releaseForOrder($locked, 'order_cancelled');

            $student = User::query()->find($locked->user_id);

            if ($student !== null) {
                $this->notifications->notify($student, OrderCancelledNotification::fromModel($locked));
            }

            return $this->loadForResponse($locked->fresh());
        });
    }

    public function loadForResponse(Order $order): Order
    {
        return $order->load(['items', 'payments', 'coupon']);
    }
}
