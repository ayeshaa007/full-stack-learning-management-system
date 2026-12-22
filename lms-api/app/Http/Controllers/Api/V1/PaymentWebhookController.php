<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Payments\PaymentProviderManager;
use App\Services\PaymentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class PaymentWebhookController extends Controller
{
    public function handle(
        Request $request,
        string $provider,
        PaymentProviderManager $providerManager,
        PaymentService $paymentService,
    ): JsonResponse {
        $driver = $providerManager->driver($provider);

        $payload = $request->getContent();
        $signature = $request->header('X-Payment-Signature');
        $timestamp = $request->header('X-Payment-Timestamp');

        if (is_array($signature)) {
            $signature = $signature[0] ?? null;
        }

        if (is_array($timestamp)) {
            $timestamp = $timestamp[0] ?? null;
        }

        if (! $driver->verifyWebhook($payload, $signature, $timestamp)) {
            return ApiResponse::error('Invalid webhook signature.', 401);
        }

        try {
            $event = $driver->parseWebhook($payload);
        } catch (InvalidArgumentException) {
            return ApiResponse::error('Invalid webhook payload.', 400);
        }

        $result = $paymentService->processWebhookEvent($driver, $event, $payload);

        return ApiResponse::success($result, 'Webhook received.');
    }
}
