<?php

namespace App\Http\Controllers\Api\V1\StoreAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAdmin\UpdateStoreProfileRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Store;
use App\Services\SiteConfigService;
use App\Support\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreSettingsController extends Controller
{
    public function __construct(
        private readonly SiteConfigService $siteConfigService,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $context = StoreContext::fromRequest($request);
        $store = Store::query()->findOrFail($context->id);

        return ApiResponse::success($this->transformStore($store));
    }

    public function update(UpdateStoreProfileRequest $request): JsonResponse
    {
        $context = StoreContext::fromRequest($request);
        $store = Store::query()->findOrFail($context->id);

        $updated = $this->siteConfigService->updateStoreProfile($store, $request->validated());

        return ApiResponse::success($this->transformStore($updated), 'Pengaturan toko berhasil diperbarui.');
    }

    /**
     * @return array<string, mixed>
     */
    private function transformStore(Store $store): array
    {
        return [
            'id' => $store->id,
            'name' => $store->name,
            'slug' => $store->slug,
            'status' => $store->status->value,
            'origin_destination_code' => $store->origin_destination_code,
            'address_line' => $store->address_line,
            'description' => $store->description,
            'announcement_text' => $store->announcement_text,
            'phone' => $store->phone,
            'contact_email' => $store->contact_email,
            'supports_pickup' => $store->supports_pickup,
            'public_url' => route('stores.show', $store->slug, false),
        ];
    }
}
