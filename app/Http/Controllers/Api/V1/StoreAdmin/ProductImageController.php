<?php

namespace App\Http\Controllers\Api\V1\StoreAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAdmin\UpdateProductImageRequest;
use App\Http\Requests\Api\V1\StoreAdmin\UploadProductImageRequest;
use App\Http\Resources\V1\ProductImageResource;
use App\Http\Responses\ApiResponse;
use App\Services\CatalogService;
use App\Services\ProductMediaService;
use App\Support\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductImageController extends Controller
{
    public function __construct(
        private readonly CatalogService $catalogService,
        private readonly ProductMediaService $mediaService,
    ) {}

    public function store(UploadProductImageRequest $request, string $store, int $productId): JsonResponse
    {
        $context = StoreContext::fromRequest($request);
        $product = $this->catalogService->getStoreProductOrFail($context->id, $productId);

        $image = $this->mediaService->upload(
            product: $product,
            file: $request->file('image'),
            variantId: $request->filled('variant_id') ? $request->integer('variant_id') : null,
            isPrimary: $request->boolean('is_primary'),
            sortOrder: $request->integer('sort_order', 0),
        );

        return ApiResponse::created(new ProductImageResource($image), 'Gambar produk diunggah.');
    }

    public function update(UpdateProductImageRequest $request, string $store, int $productId, int $imageId): JsonResponse
    {
        $context = StoreContext::fromRequest($request);
        $product = $this->catalogService->getStoreProductOrFail($context->id, $productId);

        $metadata = [];
        if ($request->has('variant_id')) {
            $metadata['variant_id'] = $request->filled('variant_id') ? $request->integer('variant_id') : null;
        }
        if ($request->has('is_primary')) {
            $metadata['is_primary'] = $request->boolean('is_primary');
        }
        if ($request->has('sort_order')) {
            $metadata['sort_order'] = $request->integer('sort_order');
        }

        $image = $this->mediaService->replace(
            product: $product,
            imageId: $imageId,
            file: $request->file('image'),
            metadata: $metadata,
        );

        return ApiResponse::success(new ProductImageResource($image), 'Gambar produk diperbarui.');
    }

    public function destroy(Request $request, string $store, int $productId, int $imageId): JsonResponse
    {
        $context = StoreContext::fromRequest($request);
        $product = $this->catalogService->getStoreProductOrFail($context->id, $productId);

        $this->mediaService->deleteById($product, $imageId);

        return ApiResponse::success(null, 'Gambar produk dihapus.');
    }
}
