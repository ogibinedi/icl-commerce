<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreCmsPageRequest;
use App\Http\Requests\Api\V1\Admin\StoreNavigationMenuRequest;
use App\Http\Requests\Api\V1\Admin\UpdateCmsPageRequest;
use App\Http\Requests\Api\V1\Admin\UpdateNavigationMenuRequest;
use App\Http\Requests\Api\V1\Admin\UpdateSiteSettingsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\CmsPage;
use App\Services\SiteConfigService;
use Illuminate\Http\JsonResponse;

class CmsController extends Controller
{
    public function __construct(
        private readonly SiteConfigService $siteConfigService,
    ) {}

    public function overview(): JsonResponse
    {
        return ApiResponse::success([
            'settings' => $this->siteConfigService->getSettingsDefinitionsWithValues(),
            'pages' => $this->siteConfigService->listAllPagesForAdmin(),
            'menus' => $this->siteConfigService->listAllMenusForAdmin(),
        ]);
    }

    public function updateSettings(UpdateSiteSettingsRequest $request): JsonResponse
    {
        $this->siteConfigService->updateSettings($request->validated());

        return ApiResponse::success([
            'settings' => $this->siteConfigService->getSettingsDefinitionsWithValues(),
        ], 'Pengaturan situs dan halaman berhasil disimpan.');
    }

    public function storePage(StoreCmsPageRequest $request): JsonResponse
    {
        $page = $this->siteConfigService->createPage($request->validated());

        return ApiResponse::created($this->transformPage($page), 'Halaman statis berhasil dibuat.');
    }

    public function updatePage(UpdateCmsPageRequest $request, int $pageId): JsonResponse
    {
        $page = $this->siteConfigService->updatePage($pageId, $request->validated());

        return ApiResponse::success($this->transformPage($page), 'Halaman statis berhasil diperbarui.');
    }

    public function destroyPage(int $pageId): JsonResponse
    {
        $this->siteConfigService->deletePage($pageId);

        return ApiResponse::success(message: 'Halaman statis berhasil dihapus.');
    }

    public function storeMenu(StoreNavigationMenuRequest $request): JsonResponse
    {
        $menu = $this->siteConfigService->createMenu($request->validated());

        return ApiResponse::created([
            'id' => $menu->id,
            'location' => $menu->location,
            'menu_key' => $menu->menu_key,
            'is_system' => false,
            'label' => $menu->label,
            'icon' => $menu->icon,
            'url' => $menu->url,
            'allowed_roles' => $menu->allowed_roles,
            'open_in_new_tab' => $menu->open_in_new_tab,
            'sort_order' => $menu->sort_order,
            'is_active' => $menu->is_active,
        ], 'Menu navigasi berhasil ditambahkan.');
    }

    public function updateMenu(UpdateNavigationMenuRequest $request, int $menuId): JsonResponse
    {
        $menu = $this->siteConfigService->updateMenu($menuId, $request->validated());

        return ApiResponse::success([
            'id' => $menu->id,
            'location' => $menu->location,
            'menu_key' => $menu->menu_key,
            'is_system' => $menu->menu_key !== null,
            'label' => $menu->label,
            'icon' => $menu->icon,
            'url' => $menu->url,
            'allowed_roles' => $menu->allowed_roles,
            'open_in_new_tab' => $menu->open_in_new_tab,
            'sort_order' => $menu->sort_order,
            'is_active' => $menu->is_active,
        ], 'Menu navigasi berhasil diperbarui.');
    }

    public function destroyMenu(int $menuId): JsonResponse
    {
        $this->siteConfigService->deleteMenu($menuId);

        return ApiResponse::success(message: 'Menu navigasi berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function transformPage(CmsPage $page): array
    {
        return [
            'id' => $page->id,
            'slug' => $page->slug,
            'title' => $page->title,
            'excerpt' => $page->excerpt,
            'content' => $page->content,
            'is_published' => $page->is_published,
            'sort_order' => $page->sort_order,
            'public_url' => route('pages.show', $page->slug, false),
            'updated_at' => $page->updated_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
