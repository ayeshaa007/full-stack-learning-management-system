<?php

namespace App\Services;

use App\Enums\DiscountType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentFailedNotification;
use App\Payments\Exceptions\PaymentProviderException;
use App\Payments\PaymentProviderManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CheckoutService
{
    public function __construct(
        private readonly CouponService $couponService,
        private readonly PaymentProviderManager $providers,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Validate a coupon against the current published course price for the
     * requesting student without creating an order or reserving usage.
     *
     * @return array<string, mixed>
     */
    public function previewCoupon(User $student, string $coursePublicId, string $couponCode): array
    {
        $currency = strtoupper((string) config('commerce.currency', 'USD'));

        return DB::transaction(function () use ($student, $coursePublicId, $couponCode, $currency): array {
            $course = Course::query()->where('public_id', $coursePublicId)->first();

            if ($course === null || ! $course->isPublished()) {
                abort(404);
            }

            $subtotalCents = (int) $course->price_cents;

            if ($subtotalCents <= 0) {
                throw ValidationException::withMessages([
                    'course_id' => 'Free courses do not require checkout or a coupon.',
                ]);
            }

            $coupon = $this->couponService->resolveForCheckout(
                $couponCode,
                $subtotalCents,
                $currency,
                $student,
            );

            if ($coupon === null) {
                throw ValidationException::withMessages([
                    'coupon_code' => 'A coupon code is required.',
                ]);
            }

            $discountCents = $this->couponService->calculateDiscount($coupon, $subtotalCents);

            if ($discountCents >= $subtotalCents) {
                throw ValidationException::withMessages([
                    'coupon_code' => 'This coupon cannot reduce the order total to zero.',
                ]);
            }

            return [
                'course' => [
                    'id' => $course->public_id,
                    'title' => $course->title,
                    'priceCents' => $subtotalCents,
                ],
                'currency' => $currency,
                'subtotalCents' => $subtotalCents,
                'discountCents' => $discountCents,
                'totalCents' => $subtotalCents - $discountCents,
                'coupon' => [
                    'code' => $coupon->code,
                    'description' => $coupon->description,
                    'discountType' => $coupon->discount_type instanceof DiscountType
                        ? $coupon->discount_type->value
                        : (string) $coupon->discount_type,
                    'percentOff' => $coupon->percent_off,
                    'amountOffCents' => $coupon->amount_off_cents,
                ],
            ];
        });
    }

    /**
     * @param  array{course_id?: string, coupon_code?: string|null, idempotency_key?: string|null}  $data
     * @return array{order: Order, payment: Payment, created: bool}
     */
    public function checkout(User $student, array $data): array
    {
        // Resolve the provider before creating any order so an unconfigured
        // payment environment cannot leave stray pending purchases behind.
        $provider = $this->providers->driver();

        $coursePublicId = (string) ($data['course_id'] ?? '');
        $couponCode = $this->couponService->normalizeCode($data['coupon_code'] ?? null);
        $rawKey = isset($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : '';
        $idempotencyKey = $rawKey === '' ? null : $rawKey;

        $result = DB::transaction(function () use ($student, $coursePublicId, $couponCode, $idempotencyKey, $provider): array {
            // Serialize checkouts for the same student and coupon checks.
            $lockedUser = User::query()->lockForUpdate()->findOrFail($student->id);

            $course = Course::query()
                ->where('public_id', $coursePublicId)
                ->lockForUpdate()
                ->first();

            if ($course === null || ! $course->isPublished()) {
                abort(404);
            }

            if ((int) $course->price_cents <= 0) {
                throw ValidationException::withMessages([
                    'course_id' => 'Free courses cannot be purchased through checkout. Use the free enrollment endpoint instead.',
                ]);
            }

            if ($idempotencyKey !== null) {
                $existing = Order::query()
                    ->where('user_id', $lockedUser->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    $sameCourse = (int) $existing->course_id === (int) $course->id;
                    $sameCoupon = $existing->coupon_code === $couponCode;

                    if (! $sameCourse || ! $sameCoupon) {
                        abort(409, 'This idempotency key was already used for a different checkout request.');
                    }

                    $existingPayment = Payment::query()
                        ->where('order_id', $existing->id)
                        ->orderByDesc('id')
                        ->first();

                    if ($existingPayment === null) {
                        abort(500, 'The existing order has no payment record.');
                    }

                    return [$existing, $existingPayment, false];
                }
            }

            $alreadyEnrolled = Enrollment::query()
                ->where('user_id', $lockedUser->id)
                ->where('course_id', $course->id)
                ->exists();

            if ($alreadyEnrolled) {
                abort(409, 'You are already enrolled in this course.');
            }

            $pendingOrder = Order::query()
                ->where('user_id', $lockedUser->id)
                ->where('course_id', $course->id)
                ->where('status', OrderStatus::Pending)
                ->lockForUpdate()
                ->first();

            if ($pendingOrder !== null) {
                abort(409, 'You already have a pending order for this course. Complete or cancel it before starting another checkout.');
            }

            $currency = strtoupper((string) config('commerce.currency', 'USD'));
            $subtotalCents = (int) $course->price_cents;

            $coupon = $this->couponService->resolveForCheckout(
                $couponCode,
                $subtotalCents,
                $currency,
                $lockedUser,
            );

            $discountCents = $coupon !== null
                ? $this->couponService->calculateDiscount($coupon, $subtotalCents)
                : 0;

            if ($discountCents >= $subtotalCents) {
                throw ValidationException::withMessages([
                    'coupon_code' => 'This coupon cannot reduce the order total to zero.',
                ]);
            }

            $totalCents = $subtotalCents - $discountCents;

            $order = new Order();
            $order->order_reference = 'ORD-'.Str::ulid();
            $order->user_id = $lockedUser->id;
            $order->course_id = $course->id;
            $order->coupon_id = $coupon?->id;
            $order->idempotency_key = $idempotencyKey;
            $order->status = OrderStatus::Pending;
            $order->currency = $currency;
            $order->subtotal_cents = $subtotalCents;
            $order->discount_cents = $discountCents;
            $order->total_cents = $totalCents;
            $order->coupon_code = $coupon?->code;
            $order->customer_name = (string) $lockedUser->name;
            $order->customer_email = (string) $lockedUser->email;
            $order->paid_at = null;
            $order->failed_at = null;
            $order->cancelled_at = null;
            $order->fulfilled_at = null;
            $order->fulfillment_error = null;
            $order->save();

            $course->loadMissing('instructor');

            $item = new OrderItem();
            $item->order_id = $order->id;
            $item->course_id = $course->id;
            $item->instructor_id = $course->instructor_id;
            $item->course_public_id = $course->public_id;
            $item->course_title = (string) $course->title;
            $item->instructor_name = $course->instructor?->name;
            $item->course_level = $course->level;
            $item->course_start_date = $course->start_date?->toDateString();
            $item->unit_price_cents = $subtotalCents;
            $item->quantity = 1;
            $item->line_total_cents = $subtotalCents;
            $item->currency = $currency;
            $item->save();

            if ($coupon !== null) {
                $this->couponService->reserve($coupon, $order, $lockedUser, $discountCents, $currency);
            }

            $payment = new Payment();
            $payment->order_id = $order->id;
            $payment->user_id = $lockedUser->id;
            $payment->provider = $provider->name();
            $payment->provider_payment_id = null;
            $payment->status = PaymentStatus::Pending;
            $payment->currency = $currency;
            $payment->amount_cents = $totalCents;
            $payment->provider_checkout_url = null;
            $payment->failure_message = null;
            $payment->paid_at = null;
            $payment->failed_at = null;
            $payment->cancelled_at = null;
            $payment->save();

            return [$order, $payment, true];
        });

        [$order, $payment, $created] = $result;

        if ($created) {
            try {
                $initiation = $provider->initiate($order, $payment);

                if (trim($initiation->providerReference) === '') {
                    throw new PaymentProviderException('The payment provider did not return a reference.');
                }

                $payment->provider_payment_id = $initiation->providerReference;
                $payment->provider_checkout_url = $initiation->checkoutUrl;
                $payment->save();
            } catch (Throwable $exception) {
                $this->failInitiation($order, $payment);

                if ($exception instanceof PaymentProviderException) {
                    throw $exception;
                }

                throw new PaymentProviderException(
                    'Unable to initiate payment with the payment provider.',
                    0,
                    $exception,
                );
            }
        }

        $order->refresh();
        $order->load(['items', 'payments', 'coupon']);
        $payment->refresh();

        return [
            'order' => $order,
            'payment' => $payment,
            'created' => $created,
        ];
    }

    private function failInitiation(Order $order, Payment $payment): void
    {
        DB::transaction(function () use ($order, $payment): void {
            $lockedPayment = Payment::query()->lockForUpdate()->find($payment->id);
            $lockedOrder = Order::query()->lockForUpdate()->find($order->id);
            $failed = false;

            if ($lockedPayment !== null && $lockedPayment->status === PaymentStatus::Pending) {
                $lockedPayment->status = PaymentStatus::Failed;
                $lockedPayment->failed_at = now();
                $lockedPayment->failure_message = 'Payment provider could not initiate the payment.';
                $lockedPayment->save();
                $failed = true;
            }

            if ($lockedOrder !== null && $lockedOrder->status === OrderStatus::Pending) {
                $lockedOrder->status = OrderStatus::Failed;
                $lockedOrder->failed_at = now();
                $lockedOrder->save();
                $this->couponService->releaseForOrder($lockedOrder, 'payment_initiation_failed');
                $failed = true;
            }

            if ($failed && $lockedPayment !== null && $lockedOrder !== null) {
                $student = User::query()->find($lockedOrder->user_id);

                if ($student !== null) {
                    $this->notifications->notify(
                        $student,
                        PaymentFailedNotification::fromModels($lockedOrder, $lockedPayment),
                    );
                }
            }
        });
    }
}
