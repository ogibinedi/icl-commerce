<?php

namespace App\Http\Controllers\Api\V1\StoreAdmin;

use App\Enums\StoreRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAdmin\UpdateStoreMemberRequest;
use App\Http\Requests\Api\V1\StoreAdmin\UpsertStoreMemberRequest;
use App\Http\Resources\V1\StoreMemberResource;
use App\Http\Responses\ApiResponse;
use App\Services\StoreMemberService;
use App\Support\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreMemberController extends Controller
{
    public function __construct(
        private readonly StoreMemberService $memberService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $storeContext = StoreContext::fromRequest($request);
        $members = $this->memberService->listForStore($storeContext->id);

        return ApiResponse::success(StoreMemberResource::collection($members));
    }

    public function store(UpsertStoreMemberRequest $request): JsonResponse
    {
        $storeContext = StoreContext::fromRequest($request);
        $data = $request->validated();

        $member = $this->memberService->upsertByEmail(
            storeId: $storeContext->id,
            email: (string) $data['email'],
            role: StoreRole::from((string) $data['role']),
            actor: $request->user(),
        );

        return ApiResponse::success(new StoreMemberResource($member), 'Anggota tim toko berhasil disimpan.');
    }

    public function update(UpdateStoreMemberRequest $request, string $store, int $memberId): JsonResponse
    {
        $storeContext = StoreContext::fromRequest($request);
        $data = $request->validated();

        $member = $this->memberService->updateMember(
            storeId: $storeContext->id,
            memberId: $memberId,
            data: $data,
            actor: $request->user(),
        );

        return ApiResponse::success(new StoreMemberResource($member), 'Akses anggota tim toko berhasil diperbarui.');
    }
}
