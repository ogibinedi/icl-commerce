<?php

namespace App\Http\Controllers\Web\StoreAdmin;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CategoryResource;
use App\Services\CategoryTaxonomyService;
use App\Support\StoreContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductPageController extends Controller
{
    public function __construct(
        private readonly CategoryTaxonomyService $taxonomyService,
    ) {}

    public function __invoke(Request $request): View
    {
        $store = StoreContext::fromRequest($request);
        $role = StoreContext::roleFromRequest($request);
        $categories = CategoryResource::collection($this->taxonomyService->listTree())->resolve($request);

        return view('store-admin.products', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'role' => $role?->value,
            ],
            'categories' => $categories,
        ]);
    }
}
