<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\Auth\Concerns\RespondsWithAuth;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;

class LoginController extends Controller
{
    use RespondsWithAuth;

    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function __invoke(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();
        $user = $this->authService->verifyCredentials(
            $credentials['email'],
            $credentials['password'],
        );

        return $this->respondWithAuthenticatedUser(
            $request,
            $this->authService,
            $user,
            'Login berhasil.',
        );
    }
}
