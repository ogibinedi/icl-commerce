<?php

use App\Enums\ApiErrorCode;
use App\Exceptions\DomainException;
use App\Http\Middleware\EnforceIpShield;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureStoreMember;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\ResolveGuestToken;
use App\Http\Middleware\ResolveStoreContext;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Responses\ApiResponse;
use App\Support\IpShield;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustHosts(at: static fn (): array => config('commerce.security.trusted_hosts', []));
        $middleware->append([
            EnforceIpShield::class,
            SecurityHeaders::class,
        ]);
        $middleware->statefulApi();
        $middleware->encryptCookies(except: ['icl_guest_token']);

        $middleware->alias([
            'active.user' => EnsureActiveUser::class,
            'guest.token' => ResolveGuestToken::class,
            'store.context' => ResolveStoreContext::class,
            'store.member' => EnsureStoreMember::class,
            'super.admin' => EnsureSuperAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApiRequest = fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

        $exceptions->shouldRenderJsonWhen($isApiRequest);

        $exceptions->render(function (DomainException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->details, $e->httpStatus());
        });

        $exceptions->render(function (ValidationException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error(
                ApiErrorCode::VALIDATION_ERROR,
                'Data yang dikirim tidak valid.',
                $e->errors(),
                422,
            );
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error(
                ApiErrorCode::UNAUTHENTICATED,
                'Autentikasi diperlukan.',
                [],
                401,
            );
        });

        $exceptions->render(function (AccessDeniedHttpException|AuthorizationException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error(
                ApiErrorCode::FORBIDDEN,
                $e->getMessage() !== '' ? $e->getMessage() : 'Anda tidak memiliki izin akses.',
                [],
                403,
            );
        });

        $exceptions->render(function (NotFoundHttpException|ModelNotFoundException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error(
                ApiErrorCode::NOT_FOUND,
                'Sumber daya tidak ditemukan.',
                [],
                404,
            );
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($isApiRequest) {
            $ip = trim((string) ($request->ip() ?? ''));
            if ($ip !== '') {
                $isSensitiveAuthOrWebhook = $request->is(
                    'api/v1/auth/*',
                    'api/v1/me/password',
                    'api/v1/webhooks/*',
                    'login',
                    'register',
                );

                $isAuthenticated = $request->user() !== null
                    || ($request->bearerToken() !== null && $request->user('sanctum') !== null);

                app(IpShield::class)->recordRateLimitStrike(
                    ip: $ip,
                    isAuthenticated: $isAuthenticated,
                    isSensitiveAuthOrWebhook: $isSensitiveAuthOrWebhook,
                );
            }

            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error(
                ApiErrorCode::RATE_LIMITED,
                'Terlalu banyak permintaan. Silakan coba lagi nanti.',
                [],
                429,
            );
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            $status = $e->getStatusCode();
            $code = match ($status) {
                401 => ApiErrorCode::UNAUTHENTICATED,
                403 => ApiErrorCode::FORBIDDEN,
                404 => ApiErrorCode::NOT_FOUND,
                422 => ApiErrorCode::VALIDATION_ERROR,
                429 => ApiErrorCode::RATE_LIMITED,
                default => ApiErrorCode::INTERNAL_ERROR,
            };

            return ApiResponse::error(
                $code,
                $e->getMessage() !== '' ? $e->getMessage() : 'Permintaan tidak dapat diproses.',
                [],
                $status,
            );
        });

        $exceptions->render(function (Throwable $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error(
                ApiErrorCode::INTERNAL_ERROR,
                config('app.debug') ? $e->getMessage() : 'Terjadi kesalahan pada server.',
                [],
                500,
            );
        });
    })->create();
