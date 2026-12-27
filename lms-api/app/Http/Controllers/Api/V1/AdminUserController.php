<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAdminUsersRequest;
use App\Http\Requests\Admin\UpdateUserStatusRequest;
use App\Http\Resources\AdminUserResource;
use App\Models\User;
use App\Services\AdminUserService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminUserController extends Controller
{
    public function index(ListAdminUsersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $filters = $request->validated();
        $query = User::query()
            ->with(['faculty:id,public_id,name,code', 'department:id,public_id,name,code', 'program:id,public_id,name,code'])
            ->withCount(['courses', 'enrollments', 'orders', 'certificates']);

        if ($request->user()->isDemoAdmin()) {
            $query->whereIn('email', User::demoEmails());
        }

        if (isset($filters['search']) && is_string($filters['search']) && $filters['search'] !== '') {
            $search = '%'.$filters['search'].'%';
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', $search)
                    ->orWhere('email', 'like', $search);
            });
        }

        if (isset($filters['role']) && is_string($filters['role'])) {
            $query->where('role', $filters['role']);
        }

        if (isset($filters['status']) && is_string($filters['status'])) {
            $query->where('is_active', $filters['status'] === 'active');
        }

        match ($filters['sort'] ?? 'latest') {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'name_asc' => $query->orderBy('name')->orderBy('id'),
            'name_desc' => $query->orderByDesc('name')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        $paginator = $query->paginate((int) ($filters['per_page'] ?? 15))->withQueryString();

        return ApiResponse::success([
            'items' => AdminUserResource::collection($paginator->items())->resolve($request),
            'pagination' => Pagination::meta($paginator),
        ], 'Users retrieved successfully.');
    }

    public function show(Request $request, User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        $user->load(['faculty:id,public_id,name,code', 'department:id,public_id,name,code', 'program:id,public_id,name,code']);
        $user->loadCount(['courses', 'enrollments', 'orders', 'certificates']);

        return ApiResponse::success(
            new AdminUserResource($user),
            'User retrieved successfully.'
        );
    }

    public function updateStatus(
        UpdateUserStatusRequest $request,
        User $user,
        AdminUserService $adminUserService
    ): JsonResponse {
        Gate::authorize('changeStatus', $user);

        $updated = $adminUserService->updateStatus(
            $request->user(),
            $user,
            (string) $request->validated('status')
        );
        $updated->load(['faculty:id,public_id,name,code', 'department:id,public_id,name,code', 'program:id,public_id,name,code']);
        $updated->loadCount(['courses', 'enrollments', 'orders', 'certificates']);

        return ApiResponse::success(
            new AdminUserResource($updated),
            'User status updated successfully.'
        );
    }
}
