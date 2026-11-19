<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CategoryResource;
use App\Services\CategoryTaxonomyService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const ALLOWED_TABS = ['overview', 'stores', 'users', 'taxonomy', 'payments'];

    public function __construct(
        private readonly CategoryTaxonomyService $taxonomyService,
    ) {}

    public function __invoke(Request $request): View
    {
        $categories = CategoryResource::collection($this->taxonomyService->listTree())->resolve($request);
        $user = $request->user();
        $requestedTab = strtolower(trim((string) $request->query('tab', 'overview')));
        $initialTab = in_array($requestedTab, self::ALLOWED_TABS, true) ? $requestedTab : 'overview';

        return view('admin.index', [
            'categories' => $categories,
            'currentUserId' => $user?->id,
            'initialTab' => $initialTab,
            'userSummary' => [
                'name' => $user?->name ?? 'Super Admin',
                'email' => $user?->email ?? '',
            ],
        ]);
    }
}
