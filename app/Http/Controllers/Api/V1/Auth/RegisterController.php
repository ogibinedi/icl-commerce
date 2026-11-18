<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\Auth\Concerns\RespondsWithAuth;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Services\AuthService;
use App\Services\CartService;
use App\Support\GuestToken;
use Illuminate\Http\JsonResponse;

class RegisterController extends Controller
{
    use RespondsWithAuth;

    public function __construct(
        private readonly AuthService $authService,
        private readonly CartService $cartService,
    ) {}

    public function __invoke(RegisterRequest $request): JsonResponse
    {
        $user = $this->authService->register($request->validated());

        $this->cartService->mergeGuestCartIntoUser($user, GuestToken::hashFromRequest($request));

        return $this->respondWithAuthenticatedUser(
            $request,
            $this->authService,
            $user,
            'Registrasi berhasil.',
            201,
        );
    }
}
