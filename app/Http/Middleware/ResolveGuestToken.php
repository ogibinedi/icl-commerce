<?php

namespace App\Http\Middleware;

use App\Enums\ApiErrorCode;
use App\Http\Responses\ApiResponse;
use App\Support\GuestToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class ResolveGuestToken
{
    public function handle(Request $request, Closure $next, string $mode = 'optional'): Response
    {
        $user = $request->user();
        if ($user === null) {
            $sanctumUser = $request->user('sanctum');
            if ($sanctumUser !== null) {
                $user = $sanctumUser;
                $request->setUserResolver(static fn () => $sanctumUser);
            }
        }

        if ($user !== null && ! (bool) ($user->is_active ?? true)) {
            throw new AccessDeniedHttpException('Akun Anda sedang dinonaktifkan.');
        }

        $headerName = (string) config('commerce.guest.token_header', 'X-Guest-Token');
        $cookieName = (string) config('commerce.guest.cookie_name', 'icl_guest_token');

        $raw = $request->header($headerName);
        if (! is_string($raw) || $raw === '') {
            $cookieVal = $request->cookie($cookieName);
            $raw = is_string($cookieVal) ? $cookieVal : null;
        }

        if (GuestToken::isValid($raw)) {
            $request->attributes->set(GuestToken::REQUEST_RAW_KEY, $raw);
            $request->attributes->set(GuestToken::REQUEST_HASH_KEY, GuestToken::hash($raw));
        } elseif ($mode === 'required' && $user === null) {
            return ApiResponse::error(
                ApiErrorCode::UNAUTHENTICATED,
                'Autentikasi atau header X-Guest-Token yang valid diperlukan.',
            );
        }

        return $next($request);
    }
}
