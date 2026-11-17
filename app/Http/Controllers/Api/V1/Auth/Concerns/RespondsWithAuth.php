<?php

namespace App\Http\Controllers\Api\V1\Auth\Concerns;

use App\Http\Resources\V1\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

trait RespondsWithAuth
{
    protected function respondWithAuthenticatedUser(
        Request $request,
        AuthService $authService,
        User $user,
        string $message,
        int $status = 200,
    ): JsonResponse {
        $user->load(['storeMemberships.store']);
        $deviceName = $request->input('device_name');

        if (! is_string($deviceName) && $request->hasSession()) {
            Auth::guard('web')->login($user, (bool) $request->boolean('remember'));
            $request->session()->regenerate();

            return ApiResponse::success([
                'auth_mode' => 'session',
                'user' => new UserResource($user),
            ], $message, $status);
        }

        $tokenPayload = $authService->issueMobileToken(
            $user,
            is_string($deviceName) && $deviceName !== '' ? $deviceName : 'mobile-client',
        );

        return ApiResponse::success([
            'auth_mode' => 'token',
            'token' => $tokenPayload['token'],
            'token_type' => $tokenPayload['token_type'],
            'expires_at' => $tokenPayload['expires_at'],
            'user' => new UserResource($user),
        ], $message, $status);
    }
}
