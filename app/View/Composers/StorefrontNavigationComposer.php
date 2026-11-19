<?php

namespace App\View\Composers;

use App\Models\Category;
use App\Models\NavigationMenu;
use App\Services\SiteConfigService;
use Illuminate\View\View;

class StorefrontNavigationComposer
{
    public function __construct(
        private readonly SiteConfigService $siteConfigService,
    ) {}

    /**
     * Bind active categories, storefront site settings, and dynamic storefront menus.
     */
    public function compose(View $view): void
    {
        if (! $view->offsetExists('navCategories')) {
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

        if (! $view->offsetExists('siteSettings')) {
            $view->with('siteSettings', $this->siteConfigService->getSettings());
        }

        if (! $view->offsetExists('storefrontHeaderMenus')) {
            $view->with(
                'storefrontHeaderMenus',
                $this->siteConfigService->getStorefrontMenus(NavigationMenu::LOCATION_STOREFRONT_HEADER),
            );
        }

        if (! $view->offsetExists('storefrontFooterMenus')) {
            $view->with(
                'storefrontFooterMenus',
                $this->siteConfigService->getStorefrontMenus(NavigationMenu::LOCATION_STOREFRONT_FOOTER),
            );
        }
    }
}
