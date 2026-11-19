<?php

namespace App\Providers;

use App\Services\Contracts\PaymentGatewayInterface;
use App\Services\Gateways\MidtransSnapGateway;
use App\View\Composers\StorefrontNavigationComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PaymentGatewayInterface::class, MidtransSnapGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        JsonResource::withoutWrapping();
        Paginator::useBootstrapFive();

        View::composer('layouts.app', StorefrontNavigationComposer::class);

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        $clientKey = fn (Request $request): string => $request->user() !== null
            ? 'u:'.$request->user()->getAuthIdentifier()
            : 'ip:'.$request->ip();

        RateLimiter::for('api', function (Request $request) use ($clientKey) {
            $perMinute = (int) config('commerce.security.rate_limits.api_per_minute', 60);

            return Limit::perMinute($perMinute)->by($clientKey($request));
        });

        RateLimiter::for('auth', function (Request $request) {
            $perMinute = (int) config('commerce.security.rate_limits.auth_per_minute', 10);

            return Limit::perMinute($perMinute)->by(
                strtolower((string) $request->input('email', '')).'|'.$request->ip(),
            );
        });

        RateLimiter::for('checkout', function (Request $request) use ($clientKey) {
            $perMinute = (int) config('commerce.security.rate_limits.checkout_per_minute', 10);

            return Limit::perMinute($perMinute)->by($clientKey($request));
        });

        RateLimiter::for('shipping', function (Request $request) use ($clientKey) {
            $perMinute = (int) config('commerce.security.rate_limits.shipping_per_minute', 30);

            return Limit::perMinute($perMinute)->by($clientKey($request));
        });

        RateLimiter::for('guest-lookup', function (Request $request) {
            $perMinute = (int) config('commerce.security.rate_limits.guest_lookup_per_minute', 15);

            return Limit::perMinute($perMinute)->by('ip:'.$request->ip());
        });

        RateLimiter::for('webhooks', function (Request $request) {
            $perMinute = (int) config('commerce.security.rate_limits.webhook_per_minute', 120);

            return Limit::perMinute($perMinute)->by('ip:'.$request->ip());
        });
    }
}
