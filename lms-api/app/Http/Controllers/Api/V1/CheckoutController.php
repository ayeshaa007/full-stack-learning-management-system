<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\CheckoutRequest;
use App\Http\Requests\Student\ValidateCouponRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\CheckoutService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CheckoutController extends Controller
{
    public function store(CheckoutRequest $request, CheckoutService $checkoutService): JsonResponse
    {
        Gate::authorize('create', Order::class);

        $result = $checkoutService->checkout($request->user(), $request->validated());

        return ApiResponse::success(
            new OrderResource($result['order']),
            $result['created'] ? 'Checkout initiated successfully.' : 'Checkout already processed.',
            $result['created'] ? 201 : 200,
        );
    }

    public function validateCoupon(ValidateCouponRequest $request, CheckoutService $checkoutService): JsonResponse
    {
        Gate::authorize('create', Order::class);

        $data = $request->validated();

        $preview = $checkoutService->previewCoupon(
            $request->user(),
            (string) $data['course_id'],
            (string) $data['coupon_code'],
        );

        return ApiResponse::success($preview, 'Coupon is valid.');
    }
}
