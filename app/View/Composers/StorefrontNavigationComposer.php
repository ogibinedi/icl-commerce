<?php

namespace App\View\Composers;

use App\Models\Category;
use Illuminate\View\View;

class StorefrontNavigationComposer
{
    /**
     * Bind active root categories into the shared application layout.
     */
    public function compose(View $view): void
    {
        if ($view->offsetExists('navCategories')) {
            return;
        }

        $categories = Category::query()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->with(['children' => fn ($q) => $q
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->select(['id', 'parent_id', 'name', 'slug'])])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        $view->with('navCategories', $categories);
    }
}
