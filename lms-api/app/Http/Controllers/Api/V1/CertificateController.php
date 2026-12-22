<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CertificateResource;
use App\Http\Resources\PublicCertificateResource;
use App\Models\Certificate;
use App\Services\CertificateService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class CertificateController extends Controller
{
    public function index(Request $request, CertificateService $certificateService): JsonResponse
    {
        Gate::authorize('viewAny', Certificate::class);

        $certificateService->issueEligibleForStudent($request->user());

        $certificates = Certificate::query()
            ->where('user_id', $request->user()->id)
            ->with('course')
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->get();

        return ApiResponse::success(
            CertificateResource::collection($certificates)->resolve($request),
            'Certificates retrieved successfully.'
        );
    }

    public function show(Request $request, Certificate $certificate): JsonResponse
    {
        Gate::authorize('view', $certificate);

        $certificate->loadMissing('course');

        return ApiResponse::success(
            new CertificateResource($certificate),
            'Certificate retrieved successfully.'
        );
    }

    public function download(Request $request, Certificate $certificate, CertificateService $certificateService): Response
    {
        Gate::authorize('download', $certificate);

        $pdf = $certificateService->renderPdf($certificate);
        $filename = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $certificate->certificate_number);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="certificate-'.$filename.'.pdf"',
            'Content-Length' => (string) strlen($pdf),
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function verify(string $verificationCode, CertificateService $certificateService): JsonResponse
    {
        $certificate = $certificateService->verify($verificationCode);

        if ($certificate === null) {
            return ApiResponse::error('Certificate not found.', 404);
        }

        return ApiResponse::success(
            new PublicCertificateResource($certificate),
            'Certificate verified successfully.'
        );
    }
}
