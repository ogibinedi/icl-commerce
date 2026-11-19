<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreManagementRequest;
use App\Http\Requests\Api\V1\Admin\UpdateStoreRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Store;
use App\Services\SuperAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreController extends Controller
{
    public function __construct(
        private readonly SuperAdminService $superAdminService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $rawSearch = $request->query('q');
        $stores = $this->superAdminService->paginateStores(
            search: is_string($rawSearch) ? $rawSearch : null,
            perPage: (int) $request->integer('per_page', 15),
        );

        $stores->setCollection($stores->getCollection()->map(fn (Store $store): array => $this->transformStore($store)));

        return ApiResponse::paginated($stores);
    }

    public function store(StoreManagementRequest $request): JsonResponse
    {
        $store = $this->superAdminService->createStore($request->validated());

        return ApiResponse::created($this->transformStore($store), 'Toko berhasil dibuat.');
    }

    public function update(UpdateStoreRequest $request, int $storeId): JsonResponse
    {
        $store = $this->superAdminService->updateStore($storeId, $request->validated());

        return ApiResponse::success($this->transformStore($store), 'Data toko berhasil diperbarui.');
    }

    /**
     * @return array<string, mixed>
     */
    private function transformStore(Store $store): array
    {
        $owners = $store->relationLoaded('members')
            ? $store->members->map(static fn ($member): array => [
                'id' => $member->user?->id,
                'name' => $member->user?->name,
                'email' => $member->user?->email,
            ])->values()->all()
            : [];

        return [
            'id' => $store->id,
            'name' => $store->name,
            'slug' => $store->slug,
            'status' => $store->status->value,
            'status_label' => $store->status->label(),
            'origin_destination_code' => $store->origin_destination_code,
            'address_line' => $store->address_line,
            'phone' => $store->phone,
            'supports_pickup' => (bool) $store->supports_pickup,
            'is_default' => (bool) $store->is_default,
            'members_count' => (int) ($store->members_count ?? 0),
            'products_count' => (int) ($store->products_count ?? 0),
            'orders_count' => (int) ($store->orders_count ?? 0),
            'owners' => $owners,
            'created_at' => $store->created_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
