<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminDashboardService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminDashboardController extends Controller
{
    public function show(Request $request, AdminDashboardService $dashboardService): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        return ApiResponse::success(
            $dashboardService->summary($request->user()),
            'Admin dashboard retrieved successfully.'
        );
    }
}
