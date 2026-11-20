<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PublicCatalogFilterRequest;
use App\Http\Resources\V1\PublicProductDetailResource;
use App\Http\Resources\V1\PublicProductSummaryResource;
use App\Http\Responses\ApiResponse;
use App\Services\PublicCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(
        private readonly PublicCatalogService $catalogService,
    ) {}

    public function index(PublicCatalogFilterRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $defaultPerPage = (int) config('commerce.catalog.default_per_page', 20);
        $perPage = (int) ($validated['per_page'] ?? $defaultPerPage);

        $products = $this->catalogService->listPublicProducts($validated, $perPage);

        return ApiResponse::paginated(PublicProductSummaryResource::collection($products));
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $storeSlug = is_string($request->query('store')) ? $request->query('store') : null;
        $product = $this->catalogService->getPublicProductDetail($slug, $storeSlug);

        return ApiResponse::success(new PublicProductDetailResource($product));
    }

    public function showInStore(string $storeSlug, string $productSlug): JsonResponse
    {
        $product = $this->catalogService->getPublicProductDetail($productSlug, $storeSlug);

        return ApiResponse::success(new PublicProductDetailResource($product));
    }

    public function recommendations(Request $request, int $productId): JsonResponse
    {
        $product = $this->catalogService->getPublicProductById($productId);
        $data = $this->catalogService->getProductRecommendations($product, 4, 4);

        return ApiResponse::success([
            'recommended' => PublicProductSummaryResource::collection($data['recommended'])->resolve($request),
            'more_from_store' => PublicProductSummaryResource::collection($data['more_from_store'])->resolve($request),
        ]);
    }
}
