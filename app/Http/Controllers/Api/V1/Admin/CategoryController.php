<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreCategoryRequest;
use App\Http\Requests\Api\V1\Admin\SyncCategoryAttributesRequest;
use App\Http\Requests\Api\V1\Admin\UpdateCategoryRequest;
use App\Http\Resources\V1\CategoryResource;
use App\Http\Responses\ApiResponse;
use App\Models\Category;
use App\Services\CategoryTaxonomyService;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryTaxonomyService $taxonomyService,
    ) {}

    public function index(): JsonResponse
    {
        $categories = $this->taxonomyService->listTree();

        return ApiResponse::success(CategoryResource::collection($categories));
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->taxonomyService->createCategory($request->validated());

        return ApiResponse::created(new CategoryResource($category), 'Kategori dibuat.');
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $updated = $this->taxonomyService->updateCategory($category, $request->validated());

        return ApiResponse::success(new CategoryResource($updated), 'Kategori diperbarui.');
    }

    public function syncAttributes(SyncCategoryAttributesRequest $request, Category $category): JsonResponse
    {
        $updated = $this->taxonomyService->syncCategoryAttributes(
            $category,
            $request->validated('attributes'),
        );

        return ApiResponse::success(new CategoryResource($updated), 'Atribut kategori disinkronkan.');
    }
}
