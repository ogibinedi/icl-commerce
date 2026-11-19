<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\Auth\Concerns\RespondsWithAuth;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\AuthService;
use App\Services\CartService;
use App\Services\WishlistService;
use App\Support\GuestToken;
use App\Support\IpShield;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    use RespondsWithAuth;

    public function __construct(
        private readonly AuthService $authService,
        private readonly CartService $cartService,
        private readonly WishlistService $wishlistService,
        private readonly IpShield $ipShield,
    ) {}

    public function __invoke(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();

        try {
            $user = $this->authService->verifyCredentials(
                $credentials['email'],
                $credentials['password'],
            );
        } catch (ValidationException $e) {
            $ip = trim((string) ($request->ip() ?? ''));
            if ($ip !== '') {
                $this->ipShield->recordStrike($ip, 'failed_login', 2);
            }

            throw $e;
        }

        $guestTokenHash = GuestToken::hashFromRequest($request);
        $this->cartService->mergeGuestCartIntoUser($user, $guestTokenHash);
        $this->wishlistService->mergeGuestWishlistIntoUser($user, $guestTokenHash);

        return $this->respondWithAuthenticatedUser(
            $request,
            $this->authService,
            $user,
            'Login berhasil.',
        );
    }
}
