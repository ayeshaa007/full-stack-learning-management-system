<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Course;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Notifications\PaymentCancelledNotification;
use App\Notifications\PaymentFailedNotification;
use App\Notifications\PaymentSucceededNotification;
use App\Payments\Contracts\PaymentProvider;
use App\Payments\DTO\PaymentWebhookEvent;
use App\Payments\Exceptions\PaymentVerificationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentService
{
    public function __construct(
        private readonly EnrollmentService $enrollmentService,
        private readonly CouponService $couponService,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Process a verified, signed provider webhook idempotently.
     *
     * @return array{received: bool, duplicate: bool, processed: bool}
     */
    public function processWebhookEvent(
        PaymentProvider $provider,
        PaymentWebhookEvent $event,
        string $rawPayload,
    ): array {
        return DB::transaction(function () use ($provider, $event, $rawPayload): array {
            $inserted = DB::table('payment_events')->insertOrIgnore([
                'public_id' => (string) Str::ulid(),
                'payment_id' => null,
                'order_id' => null,
                'provider' => $provider->name(),
                'provider_event_id' => $event->eventId,
                'event_type' => $event->type->value,
                'payload' => $rawPayload,
                'signature_verified' => true,
                'processed_at' => null,
                'processing_error' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $paymentEvent = PaymentEvent::query()
                ->where('provider', $provider->name())
                ->where('provider_event_id', $event->eventId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($inserted === 0) {
                return [
                    'received' => true,
                    'duplicate' => true,
                    'processed' => $paymentEvent->processed_at !== null && $paymentEvent->processing_error === null,
                ];
            }

            $payment = Payment::query()
                ->where('provider', $provider->name())
                ->where('provider_payment_id', $event->providerPaymentId)
                ->lockForUpdate()
                ->first();

            if ($payment === null) {
                return $this->finishEvent($paymentEvent, 'Unknown payment reference.');
            }

            $paymentEvent->payment_id = $payment->id;
            $paymentEvent->order_id = $payment->order_id;

            $order = Order::query()->lockForUpdate()->find($payment->order_id);

            if ($order === null) {
                return $this->finishEvent($paymentEvent, 'Order not found.');
            }

            try {
                $verification = $provider->verifyPayment($payment, $event);
            } catch (PaymentVerificationException $exception) {
                return $this->finishEvent($paymentEvent, $exception->getMessage());
            }

            if ($verification->status !== $event->status()) {
                return $this->finishEvent($paymentEvent, 'Payment status verification mismatch.');
            }

            return match ($verification->status) {
                PaymentStatus::Pending => $this->finishEvent($paymentEvent),
                PaymentStatus::Succeeded => $this->applySuccess($payment, $order, $paymentEvent),
                PaymentStatus::Failed => $this->applyFailure($payment, $order, $paymentEvent),
                PaymentStatus::Cancelled => $this->applyCancellation($payment, $order, $paymentEvent),
            };
        });
    }

    /**
     * @return array{received: bool, duplicate: bool, processed: bool}
     */
    private function applySuccess(Payment $payment, Order $order, PaymentEvent $event): array
    {
        if ($payment->status === PaymentStatus::Succeeded) {
            return $this->finishEvent($event);
        }

        if ($payment->status !== PaymentStatus::Pending) {
            return $this->finishEvent($event, 'Payment cannot be completed in its current state.');
        }

        if ($order->status !== OrderStatus::Pending) {
            return $this->finishEvent($event, 'Order cannot be completed in its current state.');
        }

        $payment->status = PaymentStatus::Succeeded;
        $payment->paid_at = now();
        $payment->failure_message = null;
        $payment->save();

        $order->status = OrderStatus::Paid;
        $order->paid_at = now();
        $order->save();

        $enrollment = $this->enrollmentService->enrollForPaidOrder($order);

        if ($enrollment === null) {
            $order->fulfillment_error = 'The course is no longer available for enrollment.';
            $order->fulfilled_at = null;
        } else {
            $order->fulfillment_error = null;
            $order->fulfilled_at = now();
        }

        $order->save();

        $student = User::query()->find($order->user_id);

        if ($student !== null) {
            $courseTitle = Course::query()->whereKey($order->course_id)->value('title');

            $this->notifications->notify(
                $student,
                PaymentSucceededNotification::fromModels(
                    $order,
                    $payment,
                    is_string($courseTitle) ? $courseTitle : null,
                ),
            );
        }

        return $this->finishEvent($event);
    }

    /**
     * @return array{received: bool, duplicate: bool, processed: bool}
     */
    private function applyFailure(Payment $payment, Order $order, PaymentEvent $event): array
    {
        if ($payment->status === PaymentStatus::Failed) {
            return $this->finishEvent($event);
        }

        if ($payment->status !== PaymentStatus::Pending) {
            return $this->finishEvent($event, 'Payment cannot be failed in its current state.');
        }

        if ($order->status !== OrderStatus::Pending) {
            return $this->finishEvent($event, 'Order is not awaiting payment.');
        }

        $payment->status = PaymentStatus::Failed;
        $payment->failed_at = now();
        $payment->failure_message = 'The payment failed.';
        $payment->save();

        $order->status = OrderStatus::Failed;
        $order->failed_at = now();
        $order->save();

        $this->couponService->releaseForOrder($order, 'payment_failed');

        $student = User::query()->find($order->user_id);

        if ($student !== null) {
            $this->notifications->notify($student, PaymentFailedNotification::fromModels($order, $payment));
        }

        return $this->finishEvent($event);
    }

    /**
     * @return array{received: bool, duplicate: bool, processed: bool}
     */
    private function applyCancellation(Payment $payment, Order $order, PaymentEvent $event): array
    {
        if ($payment->status === PaymentStatus::Cancelled) {
            return $this->finishEvent($event);
        }

        if ($payment->status !== PaymentStatus::Pending) {
            return $this->finishEvent($event, 'Payment cannot be cancelled in its current state.');
        }

        if ($order->status !== OrderStatus::Pending) {
            return $this->finishEvent($event, 'Order is not awaiting payment.');
        }

        $payment->status = PaymentStatus::Cancelled;
        $payment->cancelled_at = now();
        $payment->save();

        $order->status = OrderStatus::Cancelled;
        $order->cancelled_at = now();
        $order->save();

        $this->couponService->releaseForOrder($order, 'payment_cancelled');

        $student = User::query()->find($order->user_id);

        if ($student !== null) {
            $this->notifications->notify($student, PaymentCancelledNotification::fromModels($order, $payment));
        }

        return $this->finishEvent($event);
    }

    /**
     * @return array{received: bool, duplicate: bool, processed: bool}
     */
    private function finishEvent(PaymentEvent $event, ?string $error = null): array
    {
        $event->processed_at = now();
        $event->processing_error = $error === null ? null : Str::limit($error, 250, '');
        $event->save();

        return [
            'received' => true,
            'duplicate' => false,
            'processed' => $error === null,
        ];
    }
}
