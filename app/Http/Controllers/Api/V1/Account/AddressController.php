<?php

namespace App\Http\Controllers\Api\V1\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Account\StoreAddressRequest;
use App\Http\Requests\Api\V1\Account\UpdateAddressRequest;
use App\Http\Resources\V1\AddressResource;
use App\Http\Responses\ApiResponse;
use App\Services\AddressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AddressController extends Controller
{
    public function __construct(
        private readonly AddressService $addressService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $addresses = $this->addressService->listForUser($request->user());

        return ApiResponse::success(AddressResource::collection($addresses));
    }

    public function store(StoreAddressRequest $request): JsonResponse
    {
        $address = $this->addressService->createForUser($request->user(), $request->validated());

        return ApiResponse::created(new AddressResource($address), 'Alamat tersimpan berhasil ditambahkan.');
    }

    public function update(UpdateAddressRequest $request, int $addressId): JsonResponse
    {
        $address = $this->addressService->updateForUser($request->user(), $addressId, $request->validated());

        return ApiResponse::success(new AddressResource($address), 'Alamat tersimpan berhasil diperbarui.');
    }

    public function setDefault(Request $request, int $addressId): JsonResponse
    {
        $address = $this->addressService->setDefaultForUser($request->user(), $addressId);

        return ApiResponse::success(new AddressResource($address), 'Alamat utama berhasil diperbarui.');
    }

    public function destroy(Request $request, int $addressId): JsonResponse
    {
        $this->addressService->deleteForUser($request->user(), $addressId);

        return ApiResponse::success(null, 'Alamat berhasil dihapus.');
    }
}
