<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\ListOrdersRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OrderController extends Controller
{
    public function index(ListOrdersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Order::class);

        $filters = $request->validated();

        $query = Order::query()
            ->where('user_id', $request->user()->id)
            ->with(['items', 'payments', 'coupon']);

        if (isset($filters['status']) && $filters['status'] !== null) {
            $query->where('status', $filters['status']);
        }

        $paginator = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 12))
            ->withQueryString();

        $items = [];
        foreach ($paginator->items() as $order) {
            $items[] = (new OrderResource($order))->resolve($request);
        }

        return ApiResponse::success([
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
        ], 'Orders retrieved successfully.');
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('view', $order);

        $order->load(['items', 'payments', 'coupon']);

        return ApiResponse::success(
            new OrderResource($order),
            'Order retrieved successfully.'
        );
    }

    public function cancel(Request $request, Order $order, OrderService $orderService): JsonResponse
    {
        Gate::authorize('cancel', $order);

        $cancelled = $orderService->cancel($request->user(), $order);

        return ApiResponse::success(
            new OrderResource($cancelled),
            'Order cancelled successfully.'
        );
    }
}
