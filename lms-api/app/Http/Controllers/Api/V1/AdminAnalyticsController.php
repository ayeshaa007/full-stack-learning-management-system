<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AcademicAnalyticsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminAnalyticsController extends Controller
{
    public function overview(AcademicAnalyticsService $analytics): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        return ApiResponse::success(
            $analytics->overview(),
            'Academic analytics retrieved successfully.'
        );
    }

    public function report(string $type, AcademicAnalyticsService $analytics): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $report = $analytics->reportRows($type);

        return ApiResponse::success($report, 'Academic report generated successfully.');
    }

    public function export(string $type, AcademicAnalyticsService $analytics): StreamedResponse
    {
        Gate::authorize('viewAny', User::class);

        $report = $analytics->reportRows($type);

        return response()->streamDownload(function () use ($report): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }
            fputcsv($handle, $report['headers']);
            foreach ($report['rows'] as $row) {
                fputcsv($handle, array_map(static fn ($value): string => $value === null ? '' : (string) $value, $row));
            }
            fclose($handle);
        }, $report['filename'], [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }
}
