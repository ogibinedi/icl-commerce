<?php

namespace App\Services;

use App\Enums\StoreRole;
use App\Http\Controllers\Web\SitemapController;
use App\Models\CmsPage;
use App\Models\NavigationMenu;
use App\Models\SiteSetting;
use App\Models\Store;
use App\Support\SafeUrl;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SiteConfigService
{
    public const SETTINGS_CACHE_KEY = 'site_config:v1:settings';

    public const MENUS_CACHE_KEY = 'site_config:v1:menus';

    public const PUBLISHED_PAGES_CACHE_KEY = 'site_config:v1:pages_published';

    /**
     * @var array<string, array{group: string, type: string, label: string, default: string}>
     */
    public const SETTING_DEFINITIONS = [
        'site_name' => [
            'group' => 'brand',
            'type' => 'text',
            'label' => 'Nama Situs / Brand',
            'default' => 'ICL Commerce',
        ],
        'site_tagline' => [
            'group' => 'brand',
            'type' => 'text',
            'label' => 'Tagline Header Toko',
            'default' => 'Belanja Mudah & Terkurasi',
        ],
        'announcement_enabled' => [
            'group' => 'announcement',
            'type' => 'boolean',
            'label' => 'Tampilkan Banner Pengumuman Atas',
            'default' => '1',
        ],
        'announcement_badge' => [
            'group' => 'announcement',
            'type' => 'text',
            'label' => 'Badge Pengumuman',
            'default' => 'TERKURASI',
        ],
        'announcement_text' => [
            'group' => 'announcement',
            'type' => 'text',
            'label' => 'Teks Pengumuman Utama',
            'default' => 'Stok atomik real-time & ongkir multi-kurir terintegrasi di ICL Commerce',
        ],
        'announcement_cta_label' => [
            'group' => 'announcement',
            'type' => 'text',
            'label' => 'Label Tombol Pengumuman',
            'default' => 'Lihat Katalog',
        ],
        'announcement_cta_url' => [
            'group' => 'announcement',
            'type' => 'url',
            'label' => 'URL Tujuan Pengumuman',
            'default' => '/catalog?in_stock=1',
        ],
        'footer_description' => [
            'group' => 'footer',
            'type' => 'textarea',
            'label' => 'Deskripsi Footer Toko',
            'default' => 'Platform e-commerce terpadu untuk produk fashion, elektronik, hingga komponen PC custom dengan manajemen stok dan toko terintegrasi.',
        ],
        'footer_copyright' => [
            'group' => 'footer',
            'type' => 'text',
            'label' => 'Label Hak Cipta Tambahan',
            'default' => 'Igoy Creative Lab.',
        ],
        'support_email' => [
            'group' => 'contact',
            'type' => 'text',
            'label' => 'Email Dukungan Pelanggan',
            'default' => 'support@icl-commerce.local',
        ],
        'support_phone' => [
            'group' => 'contact',
            'type' => 'text',
            'label' => 'Telepon / WhatsApp Dukungan',
            'default' => '+62 811-0000-001',
        ],
        'newsletter_enabled' => [
            'group' => 'newsletter',
            'type' => 'boolean',
            'label' => 'Tampilkan Blok Newsletter Footer',
            'default' => '1',
        ],
        'newsletter_title' => [
            'group' => 'newsletter',
            'type' => 'text',
            'label' => 'Judul Blok Newsletter',
            'default' => 'Berlangganan Newsletter Kami',
        ],
        'newsletter_subtitle' => [
            'group' => 'newsletter',
            'type' => 'text',
            'label' => 'Subjudul Blok Newsletter',
            'default' => 'Dapatkan info rilis produk baru dan pembaruan katalog toko langsung di daftar catatan Anda.',
        ],
    ];

    /**
     * @var array<string, list<string>>
     */
    private const HARD_ROLE_CEILINGS = [
        'overview' => ['super_admin'],
        'stores' => ['super_admin'],
        'users' => ['super_admin'],
        'taxonomy' => ['super_admin'],
        'payments' => ['super_admin'],
        'cms_settings' => ['super_admin'],
        'dashboard' => ['owner', 'admin', 'staff'],
        'orders' => ['owner', 'admin', 'staff'],
        'products' => ['owner', 'admin', 'staff'],
        'members' => ['owner'],
        'settings' => ['owner'],
    ];

    /**
     * @return array<string, string>
     */
    public function getSettings(): array
    {
        $defaults = [];
        foreach (self::SETTING_DEFINITIONS as $key => $meta) {
            $defaults[$key] = $meta['default'];
        }

        if (! $this->hasTable('site_settings')) {
            return $defaults;
        }

        /** @var array<string, string> $stored */
        $stored = Cache::remember(self::SETTINGS_CACHE_KEY, now()->addMinutes(30), static function (): array {
            return SiteSetting::query()
                ->pluck('value', 'key')
                ->map(static fn ($val): string => (string) ($val ?? ''))
                ->all();
        });

        $merged = array_merge($defaults, $stored);
        $merged['announcement_cta_url'] = SafeUrl::sanitize($merged['announcement_cta_url'] ?? null, '/catalog?in_stock=1') ?? '/catalog?in_stock=1';

        return $merged;
    }

    /**
     * @return list<array{key: string, group: string, type: string, label: string, value: string}>
     */
    public function getSettingsDefinitionsWithValues(): array
    {
        $values = $this->getSettings();
        $rows = [];

        foreach (self::SETTING_DEFINITIONS as $key => $meta) {
            $rows[] = [
                'key' => $key,
                'group' => $meta['group'],
                'type' => $meta['type'],
                'label' => $meta['label'],
                'value' => (string) ($values[$key] ?? $meta['default']),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    public function updateSettings(array $values): array
    {
        DB::transaction(function () use ($values): void {
            foreach (self::SETTING_DEFINITIONS as $key => $meta) {
                if (! array_key_exists($key, $values)) {
                    continue;
                }

                $rawValue = $values[$key];
                $normalized = match ($meta['type']) {
                    'boolean' => filter_var($rawValue, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
                    'url' => SafeUrl::sanitize(is_string($rawValue) ? $rawValue : null, $meta['default']) ?? $meta['default'],
                    default => trim((string) ($rawValue ?? '')),
                };

                if ($key === 'site_name' && $normalized === '') {
                    $normalized = $meta['default'];
                }

                SiteSetting::query()->updateOrCreate(
                    ['key' => $key],
                    [
                        'group' => $meta['group'],
                        'type' => $meta['type'],
                        'label' => $meta['label'],
                        'value' => $normalized,
                    ],
                );
            }
        });

        $this->clearCache();

        return $this->getSettings();
    }

    /**
     * @return Collection<int, CmsPage>
     */
    public function listPublishedPages(): Collection
    {
        if (! $this->hasTable('cms_pages')) {
            return new Collection;
        }

        $fetchRows = static fn (): array => CmsPage::query()
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(static fn (CmsPage $page): array => $page->getAttributes())
            ->all();

        $cached = Cache::remember(self::PUBLISHED_PAGES_CACHE_KEY, now()->addMinutes(30), $fetchRows);

        if (! is_array($cached)) {
            Cache::forget(self::PUBLISHED_PAGES_CACHE_KEY);
            $cached = $fetchRows();
            Cache::put(self::PUBLISHED_PAGES_CACHE_KEY, $cached, now()->addMinutes(30));
        }

        return CmsPage::hydrate($cached);
    }

    public function findPublishedPageBySlug(string $slug): CmsPage
    {
        $page = CmsPage::query()
            ->where('slug', trim($slug))
            ->where('is_published', true)
            ->first();

        if ($page === null) {
            throw (new ModelNotFoundException)->setModel(CmsPage::class, [$slug]);
        }

        return $page;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAllPagesForAdmin(): array
    {
        return CmsPage::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(static fn (CmsPage $page): array => [
                'id' => $page->id,
                'slug' => $page->slug,
                'title' => $page->title,
                'excerpt' => $page->excerpt,
                'content' => $page->content,
                'is_published' => $page->is_published,
                'sort_order' => $page->sort_order,
                'public_url' => route('pages.show', $page->slug, false),
                'updated_at' => $page->updated_at?->utc()->toIso8601ZuluString(),
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createPage(array $data): CmsPage
    {
        $slug = Str::slug((string) ($data['slug'] ?? $data['title']));
        if ($slug === '' || CmsPage::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages([
                'slug' => ['Slug halaman wajib unik dan valid.'],
            ]);
        }

        $page = CmsPage::query()->create([
            'slug' => $slug,
            'title' => trim((string) $data['title']),
            'excerpt' => isset($data['excerpt']) && trim((string) $data['excerpt']) !== ''
                ? trim((string) $data['excerpt'])
                : null,
            'content' => trim((string) $data['content']),
            'is_published' => (bool) ($data['is_published'] ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        $this->clearCache(clearSitemap: true);

        return $page;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePage(int $pageId, array $data): CmsPage
    {
        $page = CmsPage::query()->find($pageId);
        if ($page === null) {
            throw (new ModelNotFoundException)->setModel(CmsPage::class, [$pageId]);
        }

        $updates = [];
        if (array_key_exists('slug', $data)) {
            $slug = Str::slug((string) $data['slug']);
            $duplicate = CmsPage::query()->where('slug', $slug)->where('id', '!=', $page->id)->exists();
            if ($slug === '' || $duplicate) {
                throw ValidationException::withMessages([
                    'slug' => ['Slug halaman sudah dipakai atau tidak valid.'],
                ]);
            }
            $updates['slug'] = $slug;
        }
        if (array_key_exists('title', $data)) {
            $updates['title'] = trim((string) $data['title']);
        }
        if (array_key_exists('excerpt', $data)) {
            $trimmedExcerpt = trim((string) ($data['excerpt'] ?? ''));
            $updates['excerpt'] = $trimmedExcerpt !== '' ? $trimmedExcerpt : null;
        }
        if (array_key_exists('content', $data)) {
            $updates['content'] = trim((string) $data['content']);
        }
        if (array_key_exists('is_published', $data)) {
            $updates['is_published'] = (bool) $data['is_published'];
        }
        if (array_key_exists('sort_order', $data)) {
            $updates['sort_order'] = (int) $data['sort_order'];
        }

        $page->update($updates);
        $this->clearCache(clearSitemap: true);

        return $page->refresh();
    }

    public function deletePage(int $pageId): void
    {
        $page = CmsPage::query()->find($pageId);
        if ($page === null) {
            throw (new ModelNotFoundException)->setModel(CmsPage::class, [$pageId]);
        }

        $page->delete();
        $this->clearCache(clearSitemap: true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getStorefrontMenus(string $location): array
    {
        if (! in_array($location, [NavigationMenu::LOCATION_STOREFRONT_HEADER, NavigationMenu::LOCATION_STOREFRONT_FOOTER], true)) {
            return [];
        }

        return collect($this->cachedMenusByLocation($location))
            ->filter(static fn (array $item): bool => (bool) ($item['is_active'] ?? true))
            ->map(static function (array $item): ?array {
                $url = SafeUrl::sanitize($item['url'] ?? null);
                if ($url === null) {
                    return null;
                }

                return [
                    'id' => $item['id'] ?? null,
                    'label' => $item['label'],
                    'icon' => $item['icon'] ?? null,
                    'url' => $url,
                    'open_in_new_tab' => (bool) ($item['open_in_new_tab'] ?? false),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Build active sidebar menu items for the platform super admin panel.
     *
     * @return list<array{menu_key: ?string, label: string, icon: ?string, url: string, open_in_new_tab: bool, badge: ?int}>
     */
    public function resolvePlatformSidebarMenus(?string $activeKey = null, ?array $alerts = null): array
    {
        $configured = $this->cachedMenusByLocation(NavigationMenu::LOCATION_ADMIN_SIDEBAR_PLATFORM);
        if ($configured === []) {
            $configured = $this->defaultPlatformMenuRows();
        }

        $resolved = [];
        foreach ($configured as $item) {
            $menuKey = $item['menu_key'] ?? null;
            if (! (bool) ($item['is_active'] ?? true) && $menuKey !== 'cms_settings') {
                continue;
            }

            $url = match ($menuKey) {
                'overview' => route('admin.dashboard', ['tab' => 'overview'], false),
                'stores' => route('admin.dashboard', ['tab' => 'stores'], false),
                'users' => route('admin.dashboard', ['tab' => 'users'], false),
                'taxonomy' => route('admin.dashboard', ['tab' => 'taxonomy'], false),
                'payments' => route('admin.dashboard', ['tab' => 'payments'], false),
                'cms_settings' => route('admin.cms', [], false),
                default => SafeUrl::sanitize($item['url'] ?? null),
            };

            if ($url === null) {
                continue;
            }

            $badge = match ($menuKey) {
                'payments' => isset($alerts['needs_review_payments']) && (int) $alerts['needs_review_payments'] > 0
                    ? (int) $alerts['needs_review_payments']
                    : null,
                default => null,
            };

            $resolved[] = [
                'menu_key' => $menuKey,
                'label' => (string) $item['label'],
                'icon' => $this->sanitizeIcon($item['icon'] ?? null),
                'url' => $url,
                'open_in_new_tab' => (bool) ($item['open_in_new_tab'] ?? false),
                'is_active_route' => $activeKey !== null && $menuKey === $activeKey,
                'badge' => $badge,
            ];
        }

        return $resolved;
    }

    /**
     * Build role-filtered sidebar menu items for the store admin panel.
     *
     * @return list<array{menu_key: ?string, label: string, icon: ?string, url: string, open_in_new_tab: bool, is_active_route: bool, badge: ?int}>
     */
    public function resolveStoreSidebarMenus(
        string $storeSlug,
        ?StoreRole $role,
        ?string $activeKey = null,
        ?array $alerts = null,
    ): array {
        if ($role === null) {
            return [];
        }

        $configured = $this->cachedMenusByLocation(NavigationMenu::LOCATION_ADMIN_SIDEBAR_STORE);
        if ($configured === []) {
            $configured = $this->defaultStoreMenuRows();
        }

        $resolved = [];
        foreach ($configured as $item) {
            if (! (bool) ($item['is_active'] ?? true)) {
                continue;
            }

            $menuKey = $item['menu_key'] ?? null;
            $effectiveRoles = $this->constrainRolesForMenuKey(
                $menuKey,
                is_array($item['allowed_roles'] ?? null) ? $item['allowed_roles'] : null,
            );

            if (! in_array($role->value, $effectiveRoles, true)) {
                continue;
            }

            $url = match ($menuKey) {
                'dashboard' => route('store.admin.dashboard', $storeSlug, false),
                'orders' => route('store.admin.orders.index', $storeSlug, false),
                'products' => route('store.admin.products.index', $storeSlug, false),
                'members' => route('store.admin.members.index', $storeSlug, false),
                'settings' => route('store.admin.settings', $storeSlug, false),
                default => SafeUrl::sanitize(str_replace('{store}', $storeSlug, (string) ($item['url'] ?? ''))),
            };

            if ($url === null) {
                continue;
            }

            $badge = match ($menuKey) {
                'orders' => isset($alerts['pending_fulfillment']) && (int) $alerts['pending_fulfillment'] > 0
                    ? (int) $alerts['pending_fulfillment']
                    : null,
                'products' => isset($alerts['low_stock_variants']) && (int) $alerts['low_stock_variants'] > 0
                    ? (int) $alerts['low_stock_variants']
                    : null,
                default => null,
            };

            $resolved[] = [
                'menu_key' => $menuKey,
                'label' => (string) $item['label'],
                'icon' => $this->sanitizeIcon($item['icon'] ?? null),
                'url' => $url,
                'open_in_new_tab' => (bool) ($item['open_in_new_tab'] ?? false),
                'is_active_route' => $activeKey !== null && $menuKey === $activeKey,
                'badge' => $badge,
            ];
        }

        return $resolved;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAllMenusForAdmin(): array
    {
        return NavigationMenu::query()
            ->orderBy('location')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (NavigationMenu $menu): array {
                return [
                    'id' => $menu->id,
                    'location' => $menu->location,
                    'menu_key' => $menu->menu_key,
                    'is_system' => $menu->menu_key !== null,
                    'label' => $menu->label,
                    'icon' => $menu->icon,
                    'url' => $menu->url,
                    'allowed_roles' => $this->constrainRolesForMenuKey($menu->menu_key, $menu->allowed_roles),
                    'hard_role_ceiling' => $menu->menu_key !== null && isset(self::HARD_ROLE_CEILINGS[$menu->menu_key])
                        ? self::HARD_ROLE_CEILINGS[$menu->menu_key]
                        : null,
                    'open_in_new_tab' => $menu->open_in_new_tab,
                    'sort_order' => $menu->sort_order,
                    'is_active' => $menu->is_active,
                ];
            })
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createMenu(array $data): NavigationMenu
    {
        $location = (string) $data['location'];
        $url = SafeUrl::sanitize((string) ($data['url'] ?? ''));
        if ($url === null) {
            throw ValidationException::withMessages([
                'url' => ['URL menu wajib berupa path lokal (/...) atau URL HTTP/HTTPS yang valid.'],
            ]);
        }

        $allowedRoles = $this->normalizeRolesInput($location, $data['allowed_roles'] ?? null);

        $menu = NavigationMenu::query()->create([
            'location' => $location,
            'menu_key' => null,
            'label' => trim((string) $data['label']),
            'icon' => $this->sanitizeIcon($data['icon'] ?? null),
            'url' => $url,
            'allowed_roles' => $allowedRoles,
            'open_in_new_tab' => (bool) ($data['open_in_new_tab'] ?? false),
            'sort_order' => (int) ($data['sort_order'] ?? 50),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $this->clearCache();

        return $menu;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateMenu(int $menuId, array $data): NavigationMenu
    {
        $menu = NavigationMenu::query()->find($menuId);
        if ($menu === null) {
            throw (new ModelNotFoundException)->setModel(NavigationMenu::class, [$menuId]);
        }

        $updates = [];
        if (array_key_exists('label', $data)) {
            $updates['label'] = trim((string) $data['label']);
        }
        if (array_key_exists('icon', $data)) {
            $updates['icon'] = $this->sanitizeIcon($data['icon']);
        }
        if (array_key_exists('sort_order', $data)) {
            $updates['sort_order'] = (int) $data['sort_order'];
        }
        if (array_key_exists('open_in_new_tab', $data)) {
            $updates['open_in_new_tab'] = (bool) $data['open_in_new_tab'];
        }
        if (array_key_exists('is_active', $data)) {
            $isActive = (bool) $data['is_active'];
            // Guard against super admin hiding the CMS menu and losing sidebar access to /admin/cms.
            if ($menu->menu_key === 'cms_settings' && ! $isActive) {
                throw ValidationException::withMessages([
                    'is_active' => ['Menu Halaman & Menu inti tidak dapat dinonaktifkan agar akses panel tetap terjaga.'],
                ]);
            }
            $updates['is_active'] = $isActive;
        }
        if ($menu->menu_key === null && array_key_exists('url', $data)) {
            $url = SafeUrl::sanitize((string) ($data['url'] ?? ''));
            if ($url === null) {
                throw ValidationException::withMessages([
                    'url' => ['URL menu wajib berupa path lokal (/...) atau URL HTTP/HTTPS yang valid.'],
                ]);
            }
            $updates['url'] = $url;
        }
        if (array_key_exists('allowed_roles', $data)) {
            $normalizedRoles = $this->normalizeRolesInput($menu->location, $data['allowed_roles']);
            $updates['allowed_roles'] = $this->constrainRolesForMenuKey($menu->menu_key, $normalizedRoles);
        }

        $menu->update($updates);
        $this->clearCache();

        return $menu->refresh();
    }

    public function deleteMenu(int $menuId): void
    {
        $menu = NavigationMenu::query()->find($menuId);
        if ($menu === null) {
            throw (new ModelNotFoundException)->setModel(NavigationMenu::class, [$menuId]);
        }

        if ($menu->menu_key !== null) {
            throw ValidationException::withMessages([
                'menu' => ['Menu bawaan sistem tidak dapat dihapus, cukup sesuaikan label, urutan, peran, atau status aktifnya.'],
            ]);
        }

        $menu->delete();
        $this->clearCache();
    }

    /**
     * Update a store's own editable profile & storefront banner fields (owner-only).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateStoreProfile(Store $store, array $data): Store
    {
        $store->update([
            'name' => trim((string) $data['name']),
            'origin_destination_code' => trim((string) $data['origin_destination_code']),
            'address_line' => isset($data['address_line']) && trim((string) $data['address_line']) !== ''
                ? trim((string) $data['address_line'])
                : null,
            'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                ? trim((string) $data['description'])
                : null,
            'announcement_text' => isset($data['announcement_text']) && trim((string) $data['announcement_text']) !== ''
                ? trim((string) $data['announcement_text'])
                : null,
            'phone' => isset($data['phone']) && trim((string) $data['phone']) !== ''
                ? trim((string) $data['phone'])
                : null,
            'contact_email' => isset($data['contact_email']) && trim((string) $data['contact_email']) !== ''
                ? strtolower(trim((string) $data['contact_email']))
                : null,
            'supports_pickup' => (bool) ($data['supports_pickup'] ?? false),
        ]);

        Cache::forget(SitemapController::CACHE_KEY);

        return $store->refresh();
    }

    public function clearCache(bool $clearSitemap = false): void
    {
        Cache::forget(self::SETTINGS_CACHE_KEY);
        Cache::forget(self::MENUS_CACHE_KEY);
        Cache::forget(self::PUBLISHED_PAGES_CACHE_KEY);

        if ($clearSitemap) {
            Cache::forget(SitemapController::CACHE_KEY);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function cachedMenusByLocation(string $location): array
    {
        if (! $this->hasTable('navigation_menus')) {
            return [];
        }

        /** @var array<string, list<array<string, mixed>>> $grouped */
        $grouped = Cache::remember(self::MENUS_CACHE_KEY, now()->addMinutes(30), static function (): array {
            return NavigationMenu::query()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->groupBy('location')
                ->map(static fn ($items): array => $items->map(static fn (NavigationMenu $m): array => [
                    'id' => $m->id,
                    'location' => $m->location,
                    'menu_key' => $m->menu_key,
                    'label' => $m->label,
                    'icon' => $m->icon,
                    'url' => $m->url,
                    'allowed_roles' => $m->allowed_roles,
                    'open_in_new_tab' => $m->open_in_new_tab,
                    'sort_order' => $m->sort_order,
                    'is_active' => $m->is_active,
                ])->values()->all())
                ->all();
        });

        return $grouped[$location] ?? [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function defaultPlatformMenuRows(): array
    {
        return [
            ['menu_key' => 'overview', 'label' => 'Ringkasan', 'icon' => 'fa-solid fa-house', 'is_active' => true, 'allowed_roles' => ['super_admin'], 'open_in_new_tab' => false],
            ['menu_key' => 'stores', 'label' => 'Toko & Cabang', 'icon' => 'fa-solid fa-store', 'is_active' => true, 'allowed_roles' => ['super_admin'], 'open_in_new_tab' => false],
            ['menu_key' => 'users', 'label' => 'Manajemen User', 'icon' => 'fa-solid fa-users', 'is_active' => true, 'allowed_roles' => ['super_admin'], 'open_in_new_tab' => false],
            ['menu_key' => 'taxonomy', 'label' => 'Kategori & Atribut', 'icon' => 'fa-solid fa-tags', 'is_active' => true, 'allowed_roles' => ['super_admin'], 'open_in_new_tab' => false],
            ['menu_key' => 'payments', 'label' => 'Pembayaran', 'icon' => 'fa-solid fa-money-check-dollar', 'is_active' => true, 'allowed_roles' => ['super_admin'], 'open_in_new_tab' => false],
            ['menu_key' => 'cms_settings', 'label' => 'Halaman & Menu', 'icon' => 'fa-solid fa-sliders', 'is_active' => true, 'allowed_roles' => ['super_admin'], 'open_in_new_tab' => false],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function defaultStoreMenuRows(): array
    {
        return [
            ['menu_key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'fa-solid fa-house', 'is_active' => true, 'allowed_roles' => ['owner', 'admin', 'staff'], 'open_in_new_tab' => false],
            ['menu_key' => 'orders', 'label' => 'Pesanan & Kirim', 'icon' => 'fa-solid fa-receipt', 'is_active' => true, 'allowed_roles' => ['owner', 'admin', 'staff'], 'open_in_new_tab' => false],
            ['menu_key' => 'products', 'label' => 'Produk & Stok', 'icon' => 'fa-solid fa-boxes-stacked', 'is_active' => true, 'allowed_roles' => ['owner', 'admin', 'staff'], 'open_in_new_tab' => false],
            ['menu_key' => 'members', 'label' => 'Anggota Toko', 'icon' => 'fa-solid fa-users-gear', 'is_active' => true, 'allowed_roles' => ['owner'], 'open_in_new_tab' => false],
            ['menu_key' => 'settings', 'label' => 'Pengaturan Toko', 'icon' => 'fa-solid fa-gear', 'is_active' => true, 'allowed_roles' => ['owner'], 'open_in_new_tab' => false],
        ];
    }

    /**
     * Enforce backend RBAC role ceilings even when sidebar menus are customized.
     *
     * @param  list<string>|null  $configuredRoles
     * @return list<string>
     */
    private function constrainRolesForMenuKey(?string $menuKey, ?array $configuredRoles): array
    {
        if ($menuKey !== null && isset(self::HARD_ROLE_CEILINGS[$menuKey])) {
            $ceiling = self::HARD_ROLE_CEILINGS[$menuKey];
            if ($configuredRoles === null || $configuredRoles === []) {
                return $ceiling;
            }

            $intersected = array_values(array_intersect($configuredRoles, $ceiling));

            // Members and settings remain owner-only when configured roles don't match.
            return $intersected !== [] ? $intersected : ($menuKey === 'cms_settings' ? ['super_admin'] : []);
        }

        if ($configuredRoles === null || $configuredRoles === []) {
            return ['owner', 'admin', 'staff', 'super_admin'];
        }

        return array_values(array_unique(array_filter(
            $configuredRoles,
            static fn ($r): bool => in_array($r, ['owner', 'admin', 'staff', 'super_admin'], true),
        )));
    }

    /**
     * @return list<string>|null
     */
    private function normalizeRolesInput(string $location, mixed $rawRoles): ?array
    {
        if ($location === NavigationMenu::LOCATION_ADMIN_SIDEBAR_PLATFORM) {
            return ['super_admin'];
        }

        if ($location !== NavigationMenu::LOCATION_ADMIN_SIDEBAR_STORE) {
            return null;
        }

        if (! is_array($rawRoles)) {
            return ['owner', 'admin', 'staff'];
        }

        return array_values(array_unique(array_filter(
            array_map(static fn ($r): string => trim((string) $r), $rawRoles),
            static fn (string $r): bool => in_array($r, ['owner', 'admin', 'staff'], true),
        )));
    }

    private function sanitizeIcon(?string $icon): ?string
    {
        if (! is_string($icon)) {
            return null;
        }

        $trimmed = trim(preg_replace('/\s+/', ' ', $icon) ?? '');
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^fa-(?:solid|regular|brands)\s+fa-[a-z0-9-]+$/', $trimmed) === 1) {
            return $trimmed;
        }

        return null;
    }

    private function hasTable(string $table): bool
    {
        return once(static fn (): bool => Schema::hasTable($table));
    }
}
