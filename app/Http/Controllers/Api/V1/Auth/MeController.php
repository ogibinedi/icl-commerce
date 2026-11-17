<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\V1\UserResource;
use App\Http\Responses\ApiResponse;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user()->load(['storeMemberships.store']);

        return ApiResponse::success(new UserResource($user));
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $this->authService->updateProfile($request->user(), $request->validated());
        $user->load(['storeMemberships.store']);

        return ApiResponse::success(new UserResource($user), 'Profil diperbarui.');
    }
}
