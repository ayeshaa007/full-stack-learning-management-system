<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\ListNotificationsRequest;
use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class NotificationController extends Controller
{
    public function index(ListNotificationsRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Notification::class);

        $filters = $request->validated();
        $user = $request->user();
        $filter = (string) ($filters['filter'] ?? 'all');

        $query = $user->notifications();

        if ($filter === 'unread') {
            $query->whereNull('read_at');
        } elseif ($filter === 'read') {
            $query->whereNotNull('read_at');
        }

        $paginator = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 15))
            ->withQueryString();

        return ApiResponse::success([
            'items' => NotificationResource::collection($paginator->items())->resolve($request),
            'pagination' => Pagination::meta($paginator),
            'unreadCount' => $user->unreadNotifications()->count(),
        ], 'Notifications retrieved successfully.');
    }

    public function unreadCount(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Notification::class);

        return ApiResponse::success([
            'unreadCount' => $request->user()->unreadNotifications()->count(),
        ], 'Unread notification count retrieved successfully.');
    }

    public function markRead(Request $request, Notification $notification): JsonResponse
    {
        Gate::authorize('markRead', $notification);

        if ($notification->read_at === null) {
            $notification->read_at = now();
            $notification->save();
        }

        return ApiResponse::success(
            new NotificationResource($notification),
            'Notification marked as read.'
        );
    }

    public function markAllRead(Request $request): JsonResponse
    {
        Gate::authorize('markAllRead', Notification::class);

        $user = $request->user();

        $updated = Notification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->id)
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
                'updated_at' => now(),
            ]);

        return ApiResponse::success([
            'updatedCount' => (int) $updated,
            'unreadCount' => 0,
        ], 'All notifications marked as read.');
    }

    public function destroy(Request $request, Notification $notification): JsonResponse
    {
        Gate::authorize('delete', $notification);

        $notification->delete();

        return ApiResponse::success(null, 'Notification deleted successfully.');
    }
}
