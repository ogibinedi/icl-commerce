<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $response->headers->set('X-Content-Type-Options', 'nosniff', false);
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()', false);
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none', false);
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin', false);
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin', false);

        if (! file_exists(public_path('hot'))) {
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "base-uri 'self'",
                "object-src 'none'",
                "frame-ancestors 'self'",
                "form-action 'self'",
                "img-src 'self' data: blob:",
                "font-src 'self' data:",
                "style-src 'self' 'unsafe-inline'",
                "script-src 'self' https://app.sandbox.midtrans.com https://app.midtrans.com",
                "connect-src 'self' https://app.sandbox.midtrans.com https://app.midtrans.com",
                "frame-src 'self' https://app.sandbox.midtrans.com https://app.midtrans.com",
            ]), false);
        }

        if ($this->shouldPreventCaching($request)) {
            $response->headers->set('Cache-Control', 'no-store, private', false);
            $response->headers->set('Pragma', 'no-cache', false);
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains', false);
        }

        return $response;
    }

    private function shouldPreventCaching(Request $request): bool
    {
        if ($request->is('account', 'account/*', 'admin', 'admin/*', 'stores/*/admin*', 'cart', 'checkout', 'cek-pesanan', 'wishlist', 'login', 'register')) {
            return true;
        }

        if (! $request->is('api/*')) {
            return false;
        }

        $path = ltrim($request->path(), '/');
        if (preg_match('#^api/v1/stores/[^/]+$#', $path) === 1) {
            return false;
        }

        return ! $request->is(
            'api/v1/health',
            'api/v1/categories',
            'api/v1/categories/*',
            'api/v1/products',
            'api/v1/products/*',
            'api/v1/stores/*/products/*',
            'api/v1/shipping/locations/*',
        );
    }
}
