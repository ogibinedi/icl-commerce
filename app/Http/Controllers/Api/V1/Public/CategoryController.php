<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CatalogAttributeResource;
use App\Http\Resources\V1\CategoryResource;
use App\Http\Responses\ApiResponse;
use App\Services\PublicCatalogService;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
    public function __construct(
        private readonly PublicCatalogService $catalogService,
    ) {}

    public function index(): JsonResponse
    {
        $categories = $this->catalogService->listActiveCategoryTree();

        return ApiResponse::success(CategoryResource::collection($categories));
    }

    public function attributes(string $slug): JsonResponse
    {
        $category = $this->catalogService->getCategoryWithAttributesBySlug($slug);

        return ApiResponse::success([
            'category' => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
            ],
            'attributes' => CatalogAttributeResource::collection($category->attributes),
        ]);
    }
}
