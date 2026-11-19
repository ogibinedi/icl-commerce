<?php

namespace App\Http\Controllers\Api\V1\StoreAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAdmin\StoreProductRequest;
use App\Http\Requests\Api\V1\StoreAdmin\UpdateProductRequest;
use App\Http\Resources\V1\AdminProductResource;
use App\Http\Responses\ApiResponse;
use App\Services\CatalogService;
use App\Support\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(
        private readonly CatalogService $catalogService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $store = StoreContext::fromRequest($request);
        $defaultPerPage = (int) config('commerce.catalog.default_per_page', 20);
        $maxPerPage = (int) config('commerce.catalog.max_per_page', 50);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.$maxPerPage],
        ]);

        $perPage = (int) ($filters['per_page'] ?? $defaultPerPage);

        $products = $this->catalogService->listStoreProducts(
            $store->id,
            [
                'search' => $filters['search'] ?? null,
                'category_id' => $filters['category_id'] ?? null,
                'is_active' => $filters['is_active'] ?? null,
            ],
            $perPage,
        );

        return ApiResponse::paginated(AdminProductResource::collection($products));
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $store = StoreContext::fromRequest($request);
        $product = $this->catalogService->createProduct(
            $store->id,
            $request->validated(),
            (int) $request->user()->getAuthIdentifier(),
        );

        return ApiResponse::created(new AdminProductResource($product), 'Produk berhasil ditambahkan.');
    }

    public function show(Request $request, string $store, int $productId): JsonResponse
    {
        $context = StoreContext::fromRequest($request);
        $product = $this->catalogService->getStoreProductOrFail($context->id, $productId);

        return ApiResponse::success(new AdminProductResource($product));
    }

    public function update(UpdateProductRequest $request, string $store, int $productId): JsonResponse
    {
        $context = StoreContext::fromRequest($request);
        $product = $this->catalogService->getStoreProductOrFail($context->id, $productId);

        $updated = $this->catalogService->updateProduct(
            $product,
            $request->validated(),
            (int) $request->user()->getAuthIdentifier(),
        );

        return ApiResponse::success(new AdminProductResource($updated), 'Produk diperbarui.');
    }

    public function destroy(Request $request, string $store, int $productId): JsonResponse
    {
        $context = StoreContext::fromRequest($request);
        $product = $this->catalogService->getStoreProductOrFail($context->id, $productId);

        $this->catalogService->deleteProduct($product);

        return ApiResponse::success(null, 'Produk dihapus.');
    }
}
