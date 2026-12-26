<?php

use App\Http\Middleware\EnsureUserHasRole;
use App\Payments\Exceptions\PaymentProviderException;
use App\Payments\Exceptions\PaymentProviderNotConfiguredException;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'account.active' => \App\Http\Middleware\EnsureAccountIsActive::class,
            'permission' => \App\Http\Middleware\EnsureUserHasPermission::class,
        ]);

        // API-only app: never redirect unauthenticated API requests to a web
        // login route; always let them render the JSON 401 envelope.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            if ($exception instanceof ValidationException) {
                $message = $exception->validator->errors()->first() ?: 'The given data was invalid.';

                return ApiResponse::error($message, 422);
            }

            if ($exception instanceof PaymentProviderNotConfiguredException) {
                return ApiResponse::error('Paid checkout is currently unavailable because no payment provider is configured.', 503);
            }

            if ($exception instanceof PaymentProviderException) {
                return ApiResponse::error('The payment provider could not complete the request.', 502);
            }

            if ($exception instanceof AuthenticationException) {
                return ApiResponse::error('Unauthenticated.', 401);
            }

            if ($exception instanceof AuthorizationException) {
                return ApiResponse::error('You do not have permission to access this resource.', 403);
            }

            if ($exception instanceof MethodNotAllowedHttpException) {
                return ApiResponse::error('Method not allowed.', 405);
            }

            if ($exception instanceof ModelNotFoundException) {
                return ApiResponse::error('Resource not found.', 404);
            }

            if ($exception instanceof NotFoundHttpException) {
                return ApiResponse::error('Resource not found.', 404);
            }

            if ($exception instanceof ThrottleRequestsException) {
                return ApiResponse::error('Too many requests. Please try again later.', 429);
            }

            if ($exception instanceof HttpExceptionInterface) {
                if ($exception->getStatusCode() === 403) {
                    return ApiResponse::error('You do not have permission to access this resource.', 403);
                }

                $message = $exception->getMessage() ?: 'Request failed.';

                return ApiResponse::error($message, $exception->getStatusCode());
            }

            $message = config('app.debug') && $exception->getMessage()
                ? $exception->getMessage()
                : 'Server Error';

            return ApiResponse::error($message, 500);
        });
    })->create();
