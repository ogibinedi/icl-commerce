<?php

namespace App\Http\Controllers\Api\V1\StoreAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAdmin\StoreAttributeOptionRequest;
use App\Http\Resources\V1\AttributeOptionResource;
use App\Http\Responses\ApiResponse;
use App\Services\CategoryTaxonomyService;
use Illuminate\Http\JsonResponse;

class AttributeOptionController extends Controller
{
    public function __construct(
        private readonly CategoryTaxonomyService $taxonomyService,
    ) {}

    public function __invoke(StoreAttributeOptionRequest $request, string $store, string $attributeCode): JsonResponse
    {
        $validated = $request->validated();
        $option = $this->taxonomyService->addAttributeOption(
            $attributeCode,
            (string) $validated['value'],
            isset($validated['code']) ? (string) $validated['code'] : null,
        );

        $resource = new AttributeOptionResource($option);

        if ($option->wasRecentlyCreated) {
            return ApiResponse::created($resource, 'Opsi atribut ditambahkan.');
        }

        return ApiResponse::success($resource, 'Opsi atribut sudah tersedia.');
    }
}
