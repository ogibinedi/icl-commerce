<?php

namespace App\Providers;

use App\Services\Contracts\PaymentGatewayInterface;
use App\Services\Contracts\ShippingGatewayInterface;
use App\Services\Gateways\ApiCoIdGateway;
use App\Services\Gateways\MidtransSnapGateway;
use App\Services\Gateways\RajaOngkirGateway;
use App\View\Composers\AdminLayoutComposer;
use App\View\Composers\StorefrontNavigationComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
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
        $this->app->bind(ShippingGatewayInterface::class, static function ($app): ShippingGatewayInterface {
            $driver = strtolower(trim((string) config('services.shipping.driver', 'api_co_id')));

            return match ($driver) {
                'rajaongkir' => $app->make(RajaOngkirGateway::class),
                default => $app->make(ApiCoIdGateway::class),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        JsonResource::withoutWrapping();
        Paginator::useBootstrapFive();

        View::composer(['layouts.app', 'storefront.*'], StorefrontNavigationComposer::class);
        View::composer('layouts.admin', AdminLayoutComposer::class);

        $trustedProxies = config('commerce.security.trusted_proxies', []);
        if (is_array($trustedProxies) && $trustedProxies !== []) {
            TrustProxies::at($trustedProxies);
        }

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        $clientKey = fn (Request $request): string => $request->user() !== null
            ? 'u:'.$request->user()->getAuthIdentifier()
            : 'ip:'.$request->ip();

        $burstMultiplier = max(1, (int) config('commerce.security.rate_limits.ip_burst_multiplier', 2));

        RateLimiter::for('api', function (Request $request) use ($clientKey, $burstMultiplier) {
            $perMinute = (int) config('commerce.security.rate_limits.api_per_minute', 60);

            return [
                Limit::perMinute($perMinute)->by($clientKey($request)),
                Limit::perMinute($perMinute * $burstMultiplier)->by('ip-api:'.$request->ip()),
            ];
        });

        RateLimiter::for('auth', function (Request $request) use ($burstMultiplier) {
            $perMinute = (int) config('commerce.security.rate_limits.auth_per_minute', 10);

            return [
                Limit::perMinute($perMinute)->by(
                    strtolower((string) $request->input('email', '')).'|'.$request->ip(),
                ),
                Limit::perMinute($perMinute * $burstMultiplier)->by('ip-auth:'.$request->ip()),
            ];
        });

        RateLimiter::for('checkout', function (Request $request) use ($clientKey, $burstMultiplier) {
            $perMinute = (int) config('commerce.security.rate_limits.checkout_per_minute', 10);

            return [
                Limit::perMinute($perMinute)->by($clientKey($request)),
                Limit::perMinute($perMinute * $burstMultiplier)->by('ip-chk:'.$request->ip()),
            ];
        });

        RateLimiter::for('shipping', function (Request $request) use ($clientKey, $burstMultiplier) {
            $perMinute = (int) config('commerce.security.rate_limits.shipping_per_minute', 30);

            return [
                Limit::perMinute($perMinute)->by($clientKey($request)),
                Limit::perMinute($perMinute * $burstMultiplier)->by('ip-ship:'.$request->ip()),
            ];
        });

        RateLimiter::for('guest-lookup', function (Request $request) {
            $perMinute = (int) config('commerce.security.rate_limits.guest_lookup_per_minute', 15);

            return Limit::perMinute($perMinute)->by('ip:'.$request->ip());
        });

        RateLimiter::for('webhooks', function (Request $request) {
            $perMinute = (int) config('commerce.security.rate_limits.webhook_per_minute', 120);

            return Limit::perMinute($perMinute)->by('ip:'.$request->ip());
        });

        RateLimiter::for('web-public', function (Request $request) {
            $perMinute = (int) config('commerce.security.rate_limits.web_public_per_minute', 120);

            return Limit::perMinute($perMinute)->by('web-pub:'.$request->ip());
        });

        RateLimiter::for('web-search', function (Request $request) {
            $perMinute = (int) config('commerce.security.rate_limits.web_search_per_minute', 45);

            return Limit::perMinute($perMinute)->by('web-search:'.$request->ip());
        });
    }
}
