<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\UpdateUserStatusRequest;
use App\Http\Resources\V1\UserResource;
use App\Http\Responses\ApiResponse;
use App\Services\SuperAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function __construct(
        private readonly SuperAdminService $superAdminService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $rawSearch = $request->query('q');
        $rawRole = $request->query('role');

        $users = $this->superAdminService->paginateUsers(
            search: is_string($rawSearch) ? $rawSearch : null,
            roleFilter: is_string($rawRole) ? $rawRole : null,
            perPage: (int) $request->integer('per_page', 15),
        );

        return ApiResponse::paginated(UserResource::collection($users));
    }

    public function update(UpdateUserStatusRequest $request, int $userId): JsonResponse
    {
        $user = $this->superAdminService->updateUserAccess(
            userId: $userId,
            data: $request->validated(),
            actor: $request->user(),
        );

        return ApiResponse::success(new UserResource($user), 'Status akun pengguna berhasil diperbarui.');
    }
}
