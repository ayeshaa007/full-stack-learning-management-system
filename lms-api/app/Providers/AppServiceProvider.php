<?php

namespace App\Providers;

use App\Models\AssessmentAttempt;
use App\Policies\AssessmentPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(AssessmentAttempt::class, AssessmentPolicy::class);

        RateLimiter::for('auth', function (Request $request) {
            return Limit::perMinute(max(1, (int) config('throttling.auth_per_minute', 10)))
                ->by($request->ip());
        });

        RateLimiter::for('public', function (Request $request) {
            return Limit::perMinute(max(1, (int) config('throttling.public_per_minute', 120)))
                ->by($request->ip());
        });

        RateLimiter::for('certificate', function (Request $request) {
            return Limit::perMinute(max(1, (int) config('throttling.certificate_per_minute', 60)))
                ->by($request->ip());
        });

        RateLimiter::for('webhooks', function (Request $request) {
            $provider = strtolower(trim((string) $request->route('provider', '')));

            return Limit::perMinute(max(1, (int) config('throttling.webhook_per_minute', 120)))
                ->by($provider.'|'.$request->ip());
        });

        RateLimiter::for('authenticated', function (Request $request) {
            $userId = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(max(1, (int) config('throttling.authenticated_per_minute', 120)))
                ->by($userId !== null ? 'user:'.$userId : 'ip:'.$request->ip());
        });
    }
}
