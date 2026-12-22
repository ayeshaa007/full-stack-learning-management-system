<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAdminOrdersRequest;
use App\Http\Resources\AdminOrderResource;
use App\Models\Order;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminOrderController extends Controller
{
    /**
     * Read-only order listing. No admin write routes exist for orders or payments.
     */
    public function index(ListAdminOrdersRequest $request): JsonResponse
    {
        Gate::authorize('adminViewAny', Order::class);

        $filters = $request->validated();
        $query = Order::query()->with(['items', 'payments', 'coupon', 'user']);

        if (isset($filters['search']) && is_string($filters['search']) && $filters['search'] !== '') {
            $search = '%'.$filters['search'].'%';
            $query->where(function ($builder) use ($search): void {
                $builder->where('order_reference', 'like', $search)
                    ->orWhere('customer_name', 'like', $search)
                    ->orWhere('customer_email', 'like', $search)
                    ->orWhereHas('payments', function ($paymentQuery) use ($search): void {
                        $paymentQuery->where('provider_payment_id', 'like', $search);
                    });
            });
        }

        if (isset($filters['status']) && is_string($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['payment_status']) && is_string($filters['payment_status'])) {
            $query->whereHas('payments', function ($paymentQuery) use ($filters): void {
                $paymentQuery->where('status', $filters['payment_status']);
            });
        }

        match ($filters['sort'] ?? 'latest') {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        $paginator = $query->paginate((int) ($filters['per_page'] ?? 15))->withQueryString();

        return ApiResponse::success([
            'items' => AdminOrderResource::collection($paginator->items())->resolve($request),
            'pagination' => Pagination::meta($paginator),
        ], 'Orders retrieved successfully.');
    }

    public function show(Order $order): JsonResponse
    {
        Gate::authorize('adminView', $order);

        $order->load([
            'items',
            'payments',
            'coupon',
            'user',
            'paymentEvents' => fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id'),
        ]);

        return ApiResponse::success(
            new AdminOrderResource($order),
            'Order retrieved successfully.'
        );
    }
}
