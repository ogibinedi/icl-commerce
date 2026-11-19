<?php

namespace App\View\Composers;

use App\Services\SiteConfigService;
use App\Support\StoreContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminLayoutComposer
{
    public function __construct(
        private readonly Request $request,
        private readonly SiteConfigService $siteConfigService,
    ) {}

    /**
     * Bind role-filtered sidebar menus and panel metadata into layouts.admin.
     */
    public function compose(View $view): void
    {
        $siteSettings = $this->siteConfigService->getSettings();
        $user = $this->request->user();
        $routeName = (string) ($this->request->route()?->getName() ?? '');
        $isStoreScope = str_starts_with($routeName, 'store.admin.');

        if ($isStoreScope) {
            $store = StoreContext::fromRequest($this->request);
            $role = StoreContext::roleFromRequest($this->request);
            $activeKey = match ($routeName) {
                'store.admin.orders.index' => 'orders',
                'store.admin.products.index' => 'products',
                'store.admin.members.index' => 'members',
                'store.admin.settings' => 'settings',
                default => 'dashboard',
            };

            $sidebarMenus = $store !== null
                ? $this->siteConfigService->resolveStoreSidebarMenus($store->slug, $role, $activeKey)
                : [];

            $shortcuts = [
                [
                    'label' => 'Etalase Toko',
                    'icon' => 'fa-solid fa-bag-shopping',
                    'url' => $store !== null ? route('stores.show', $store->slug, false) : route('home', [], false),
                ],
                [
                    'label' => 'Akun Saya',
                    'icon' => 'fa-regular fa-user',
                    'url' => route('account', [], false),
                ],
            ];

            if ((bool) ($user?->is_super_admin ?? false)) {
                $shortcuts[] = [
                    'label' => 'Panel Pusat',
                    'icon' => 'fa-solid fa-shield-halved',
                    'url' => route('admin.dashboard', [], false),
                ];
            }

            $view->with([
                'siteSettings' => $siteSettings,
                'adminScope' => 'store',
                'adminScopeTitle' => $store?->name ?? 'Panel Toko',
                'adminScopeSubtitle' => 'Manajemen Operasional Toko',
                'adminRoleLabel' => $role?->label() ?? 'Pengelola',
                'adminSidebarMenus' => $sidebarMenus,
                'adminShortcuts' => $shortcuts,
                'adminUser' => $user,
                'adminPublicUrl' => $store !== null ? route('stores.show', $store->slug, false) : route('home', [], false),
                'adminPublicLabel' => 'Lihat Etalase Toko',
            ]);

            return;
        }

        $activeTab = $routeName === 'admin.cms'
            ? 'cms_settings'
            : strtolower(trim((string) $this->request->query('tab', 'overview')));

        if ($activeTab !== 'cms_settings' && ! in_array($activeTab, ['overview', 'stores', 'users', 'taxonomy', 'payments'], true)) {
            $activeTab = 'overview';
        }

        $sidebarMenus = $this->siteConfigService->resolvePlatformSidebarMenus($activeTab);

        $view->with([
            'siteSettings' => $siteSettings,
            'adminScope' => 'platform',
            'adminScopeTitle' => 'Panel Pusat',
            'adminScopeSubtitle' => 'Kendali Platform Multi-Toko',
            'adminRoleLabel' => 'Super Admin',
            'adminSidebarMenus' => $sidebarMenus,
            'adminShortcuts' => [
                [
                    'label' => 'Storefront Publik',
                    'icon' => 'fa-solid fa-bag-shopping',
                    'url' => route('home', [], false),
                ],
                [
                    'label' => 'Akun Saya',
                    'icon' => 'fa-regular fa-user',
                    'url' => route('account', [], false),
                ],
            ],
            'adminUser' => $user,
            'adminPublicUrl' => route('home', [], false),
            'adminPublicLabel' => 'Lihat Storefront',
        ]);
    }
}
