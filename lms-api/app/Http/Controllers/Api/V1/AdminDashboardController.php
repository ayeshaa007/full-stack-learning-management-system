<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminDashboardService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class AdminDashboardController extends Controller
{
    public function show(AdminDashboardService $dashboardService): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        return ApiResponse::success(
            $dashboardService->summary(),
            'Admin dashboard retrieved successfully.'
        );
    }
}
