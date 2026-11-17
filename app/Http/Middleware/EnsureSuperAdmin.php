<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            throw new AuthenticationException('Autentikasi diperlukan.');
        }

        if (! $user->is_super_admin) {
            throw new AccessDeniedHttpException('Hanya admin platform yang diizinkan mengakses sumber daya ini.');
        }

        return $next($request);
    }
}
