<?php

namespace App\Http\Middleware;

use App\Repositories\Contracts\StoreRepositoryContract;
use App\Support\StoreContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ResolveStoreContext
{
    public function __construct(
        private readonly StoreRepositoryContract $stores,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->route('store');

        $context = is_string($slug) && $slug !== ''
            ? $this->stores->findContextBySlug($slug)
            : $this->stores->findDefaultContext();

        if ($context === null || ! $context->status->isActive()) {
            throw new NotFoundHttpException('Toko tidak ditemukan atau sedang tidak aktif.');
        }

        $request->attributes->set(StoreContext::REQUEST_KEY, $context);

        return $next($request);
    }
}
