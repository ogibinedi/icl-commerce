<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CategoryResource;
use App\Services\CategoryTaxonomyService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly CategoryTaxonomyService $taxonomyService,
    ) {}

    public function __invoke(Request $request): View
    {
        $categories = CategoryResource::collection($this->taxonomyService->listTree())->resolve($request);

        return view('admin.index', [
            'categories' => $categories,
            'currentUserId' => $request->user()?->id,
        ]);
    }
}
