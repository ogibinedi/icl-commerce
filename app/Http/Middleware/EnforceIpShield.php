<?php

namespace App\Http\Middleware;

use App\Enums\ApiErrorCode;
use App\Http\Responses\ApiResponse;
use App\Support\IpShield;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceIpShield
{
    public function __construct(
        private readonly IpShield $ipShield,
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $ip = trim((string) ($request->ip() ?? ''));

        if ($ip !== '' && $this->ipShield->isStaticallyBlocked($ip)) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error(
                    ApiErrorCode::FORBIDDEN,
                    'Akses dari alamat IP Anda ditolak.',
                    [],
                    403,
                );
            }

            abort(403, 'Akses dari alamat IP Anda ditolak.');
        }

        if ($ip !== '' && $this->ipShield->isTemporarilyBanned($ip)) {
            $retryAfter = max(1, $this->ipShield->remainingBanSeconds($ip));

            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error(
                    ApiErrorCode::RATE_LIMITED,
                    'Terlalu banyak aktivitas mencurigakan dari alamat IP Anda. Coba lagi nanti.',
                    ['retry_after_seconds' => $retryAfter],
                    429,
                )->header('Retry-After', (string) $retryAfter);
            }

            abort(429, 'Terlalu banyak aktivitas mencurigakan dari alamat IP Anda.', [
                'Retry-After' => (string) $retryAfter,
            ]);
        }

        return $next($request);
    }
}
