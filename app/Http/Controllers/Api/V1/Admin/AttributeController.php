<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreAttributeRequest;
use App\Http\Resources\V1\CatalogAttributeResource;
use App\Http\Responses\ApiResponse;
use App\Services\CategoryTaxonomyService;
use Illuminate\Http\JsonResponse;

class AttributeController extends Controller
{
    public function __construct(
        private readonly CategoryTaxonomyService $taxonomyService,
    ) {}

    public function index(): JsonResponse
    {
        $attributes = $this->taxonomyService->listAttributes();

        return ApiResponse::success(CatalogAttributeResource::collection($attributes));
    }

    public function store(StoreAttributeRequest $request): JsonResponse
    {
        $attribute = $this->taxonomyService->createAttribute($request->validated());

        return ApiResponse::created(new CatalogAttributeResource($attribute), 'Atribut dibuat.');
    }
}
