<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            throw new AuthenticationException('Autentikasi diperlukan.');
        }

        if (! (bool) ($user->is_active ?? true)) {
            throw new AccessDeniedHttpException('Akun Anda sedang dinonaktifkan.');
        }

        return $next($request);
    }
}
