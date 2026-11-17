<?php

namespace App\Http\Middleware;

use App\Repositories\Contracts\StoreRepositoryContract;
use App\Support\StoreContext;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class EnsureStoreMember
{
    public function __construct(
        private readonly StoreRepositoryContract $stores,
    ) {}

    public function handle(Request $request, Closure $next, string ...$allowedRoles): Response
    {
        $user = $request->user();
        if ($user === null) {
            throw new AuthenticationException('Autentikasi diperlukan.');
        }

        $context = StoreContext::fromRequest($request);
        if ($context === null) {
            throw new NotFoundHttpException('Konteks toko belum tersedia.');
        }

        $role = $this->stores->findMemberRole($context->id, (int) $user->getAuthIdentifier());
        if ($role === null) {
            throw new AccessDeniedHttpException('Anda tidak terdaftar sebagai pengelola toko ini.');
        }

        if ($allowedRoles !== [] && ! in_array($role->value, $allowedRoles, true)) {
            throw new AccessDeniedHttpException('Peran Anda pada toko ini tidak memiliki izin untuk aksi tersebut.');
        }

        $request->attributes->set(StoreContext::REQUEST_ROLE_KEY, $role);

        return $next($request);
    }
}
