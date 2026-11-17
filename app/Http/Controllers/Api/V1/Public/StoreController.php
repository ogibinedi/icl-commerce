<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\PublicStoreResource;
use App\Http\Responses\ApiResponse;
use App\Services\PublicCatalogService;
use Illuminate\Http\JsonResponse;

class StoreController extends Controller
{
    public function __construct(
        private readonly PublicCatalogService $catalogService,
    ) {}

    public function show(string $slug): JsonResponse
    {
        $store = $this->catalogService->getActiveStoreBySlug($slug);

        return ApiResponse::success(new PublicStoreResource($store));
    }
}
