<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\Auth\Concerns\RespondsWithAuth;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Services\AuthService;
use App\Services\CartService;
use App\Services\WishlistService;
use App\Support\GuestToken;
use Illuminate\Http\JsonResponse;

class RegisterController extends Controller
{
    use RespondsWithAuth;

    public function __construct(
        private readonly AuthService $authService,
        private readonly CartService $cartService,
        private readonly WishlistService $wishlistService,
    ) {}

    public function __invoke(RegisterRequest $request): JsonResponse
    {
        $user = $this->authService->register($request->validated());

        $guestTokenHash = GuestToken::hashFromRequest($request);
        $this->cartService->mergeGuestCartIntoUser($user, $guestTokenHash);
        $this->wishlistService->mergeGuestWishlistIntoUser($user, $guestTokenHash);

        return $this->respondWithAuthenticatedUser(
            $request,
            $this->authService,
            $user,
            'Registrasi berhasil.',
            201,
        );
    }
}
