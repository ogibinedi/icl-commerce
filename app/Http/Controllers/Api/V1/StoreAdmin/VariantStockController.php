<?php

namespace App\Http\Controllers\Api\V1\StoreAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAdmin\AdjustVariantStockRequest;
use App\Http\Resources\V1\ProductVariantResource;
use App\Http\Responses\ApiResponse;
use App\Services\CatalogService;
use App\Support\StoreContext;
use Illuminate\Http\JsonResponse;

class VariantStockController extends Controller
{
    public function __construct(
        private readonly CatalogService $catalogService,
    ) {}

    public function __invoke(AdjustVariantStockRequest $request, string $store, int $variantId): JsonResponse
    {
        $context = StoreContext::fromRequest($request);
        $validated = $request->validated();

        $variant = $this->catalogService->adjustVariantStock(
            storeId: $context->id,
            variantId: $variantId,
            delta: (int) $validated['delta'],
            reason: $validated['reason'],
            note: $validated['note'] ?? null,
            actorId: (int) $request->user()->getAuthIdentifier(),
        );

        return ApiResponse::success(new ProductVariantResource($variant), 'Stok varian diperbarui.');
    }
}
