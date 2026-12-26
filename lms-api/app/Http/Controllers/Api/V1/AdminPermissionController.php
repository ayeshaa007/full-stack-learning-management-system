<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdatePermissionsRequest;
use App\Models\User;
use App\Services\AcademicAdminService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class AdminPermissionController extends Controller
{
    public function index(AcademicAdminService $admin): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        return ApiResponse::success(
            $admin->permissionsMatrix(),
            'Role permissions retrieved successfully.'
        );
    }

    public function update(UpdatePermissionsRequest $request, AcademicAdminService $admin): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $matrix = $admin->updatePermissions(
            $request->validated()['permissions'],
            $request->user(),
        );

        return ApiResponse::success($matrix, 'Role permissions updated successfully.');
    }
}
