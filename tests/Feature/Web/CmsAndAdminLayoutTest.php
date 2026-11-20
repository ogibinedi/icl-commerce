<?php

namespace Tests\Feature\Web;

use App\Models\CmsPage;
use App\Models\NavigationMenu;
use App\Models\User;
use App\Services\SiteConfigService;
use Database\Seeders\SiteConfigSeeder;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CmsAndAdminLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_pages_use_separated_backoffice_sidebar_layout_filtered_by_role(): void
    {
        $this->seed([StoreAndUserSeeder::class, SiteConfigSeeder::class]);

        $superAdmin = User::query()->where('email', 'superadmin@icl-commerce.local')->firstOrFail();
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $admin = User::query()->where('email', 'admin@icl-commerce.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@icl-commerce.local')->firstOrFail();
        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();

        // Storefront homepage renders customer header/cart/newsletter
        $this->get('/')
            ->assertOk()
            ->assertSee('icl-announcement-bar', false)
            ->assertSee('cartOffcanvas', false)
            ->assertSee('Berlangganan Newsletter Kami');

        // Super admin panel & CMS page use separated admin shell without storefront clutter
        $this->actingAs($superAdmin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('icl-admin-app', false)
            ->assertSee('super-admin-panel', false)
            ->assertSee('Halaman &amp; Menu', false)
            ->assertDontSee('cartOffcanvas', false)
            ->assertDontSee('Berlangganan Newsletter Kami')
            ->assertDontSee('icl-announcement-bar', false);

        $this->actingAs($superAdmin)
            ->get('/admin/cms')
            ->assertOk()
            ->assertSee('super-admin-cms-manager', false)
            ->assertSee('icl-admin-app', false)
            ->assertDontSee('cartOffcanvas', false);

        // Owner sees full store sidebar (including Anggota Toko & Pengaturan Toko) across all subpages
        foreach (['/stores/toko-utama/admin', '/stores/toko-utama/admin/products', '/stores/toko-utama/admin/orders', '/stores/toko-utama/admin/members', '/stores/toko-utama/admin/settings'] as $url) {
            $this->actingAs($owner)
                ->get($url)
                ->assertOk()
                ->assertSee('icl-admin-app', false)
                ->assertSee('Anggota Toko')
                ->assertSee('Pengaturan Toko')
                ->assertDontSee('cartOffcanvas', false)
                ->assertDontSee('Berlangganan Newsletter Kami');
        }

        // Admin & Staff get separated sidebar WITHOUT Anggota Toko or Pengaturan Toko, and get 403 on settings/admin
        foreach ([$admin, $staff] as $nonOwnerMember) {
            $this->actingAs($nonOwnerMember)
                ->get('/stores/toko-utama/admin/orders')
                ->assertOk()
                ->assertSee('icl-admin-app', false)
                ->assertSee('Produk &amp; Stok', false)
                ->assertDontSee('Anggota Toko')
                ->assertDontSee('Pengaturan Toko')
                ->assertDontSee('cartOffcanvas', false);

            $this->actingAs($nonOwnerMember)->get('/stores/toko-utama/admin/settings')->assertStatus(403);
            $this->actingAs($nonOwnerMember)->get('/admin/cms')->assertStatus(403);
        }

        // Customer blocked from all admin web pages
        $this->actingAs($customer)->get('/admin/cms')->assertStatus(403);
        $this->actingAs($customer)->get('/stores/toko-utama/admin/settings')->assertStatus(403);
    }

    public function test_super_admin_can_manage_site_settings_cms_pages_and_dynamic_menus(): void
    {
        $this->seed([StoreAndUserSeeder::class, SiteConfigSeeder::class]);

        $superAdmin = User::query()->where('email', 'superadmin@icl-commerce.local')->firstOrFail();
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@icl-commerce.local')->firstOrFail();

        $ownerToken = $owner->createToken('owner-cms')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/admin/cms/overview', [
            'Authorization' => 'Bearer '.$ownerToken,
        ])->assertStatus(403);

        $superToken = $superAdmin->createToken('super-cms')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/admin/cms/overview', [
            'Authorization' => 'Bearer '.$superToken,
        ])
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['settings', 'pages', 'menus'],
            ]);

        // Update site settings (brand, announcement, newsletter toggle)
        $this->app['auth']->forgetGuards();
        $this->putJson('/api/v1/admin/cms/settings', [
            'site_name' => 'ICL Nusantara Store',
            'site_tagline' => 'Gudang Komponen Resmi',
            'announcement_enabled' => true,
            'announcement_badge' => 'PROMO',
            'announcement_text' => 'Gratis pengecekan kompatibilitas komponen PC.',
            'announcement_cta_label' => 'Cek Katalog',
            'announcement_cta_url' => '/catalog',
            'footer_description' => 'Toko resmi hardware & aksesoris.',
            'footer_copyright' => 'ICL Nusantara.',
            'support_email' => 'care@icl.test',
            'support_phone' => '+628123456789',
            'newsletter_enabled' => false,
            'newsletter_title' => 'Info Produk',
            'newsletter_subtitle' => 'Sub',
        ], [
            'Authorization' => 'Bearer '.$superToken,
        ])->assertOk();

        $this->get('/')
            ->assertOk()
            ->assertSee('ICL Nusantara Store')
            ->assertSee('Gratis pengecekan kompatibilitas komponen PC.')
            ->assertDontSee('Berlangganan Newsletter Kami');

        // Create published CMS page & verify safe XSS escaping + unpublished 404
        $this->app['auth']->forgetGuards();
        $pageRes = $this->postJson('/api/v1/admin/cms/pages', [
            'title' => 'Garansi Resmi Toko',
            'slug' => 'garansi-resmi',
            'excerpt' => 'Informasi klaim garansi produk.',
            'content' => "## Ketentuan Garansi\n- Wajib sertakan video unboxing\n<script>alert('xss')</script>",
            'is_published' => true,
            'sort_order' => 50,
        ], [
            'Authorization' => 'Bearer '.$superToken,
        ])->assertStatus(201);

        $pageId = (int) $pageRes->json('data.id');

        $this->get('/pages/garansi-resmi')
            ->assertOk()
            ->assertSee('Garansi Resmi Toko')
            ->assertSee('Wajib sertakan video unboxing')
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert', false);

        // Draft page returns 404 publicly
        CmsPage::query()->whereKey($pageId)->update(['is_published' => false]);
        $this->get('/pages/garansi-resmi')->assertNotFound();

        // Reject unsafe javascript: URL on dynamic navigation menu
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/admin/cms/menus', [
            'location' => NavigationMenu::LOCATION_STOREFRONT_HEADER,
            'label' => 'Link Bahaya',
            'url' => 'javascript:alert(1)',
        ], [
            'Authorization' => 'Bearer '.$superToken,
        ])->assertStatus(422);

        // Create valid custom storefront header menu & verify rendering
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/admin/cms/menus', [
            'location' => NavigationMenu::LOCATION_STOREFRONT_HEADER,
            'label' => 'Promo Resmi',
            'icon' => 'fa-solid fa-tag',
            'url' => '/catalog?in_stock=1',
            'sort_order' => 25,
            'is_active' => true,
        ], [
            'Authorization' => 'Bearer '.$superToken,
        ])->assertStatus(201);

        $this->get('/')
            ->assertOk()
            ->assertSee('Promo Resmi');

        // Hard role ceiling protects owner-only system sidebar items even if roles array attempts escalation
        $membersMenu = NavigationMenu::query()
            ->where('location', NavigationMenu::LOCATION_ADMIN_SIDEBAR_STORE)
            ->where('menu_key', 'members')
            ->firstOrFail();

        $this->app['auth']->forgetGuards();
        $this->patchJson('/api/v1/admin/cms/menus/'.$membersMenu->id, [
            'label' => 'Tim Toko',
            'allowed_roles' => ['owner', 'admin', 'staff'],
        ], [
            'Authorization' => 'Bearer '.$superToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.allowed_roles', ['owner']);

        $this->actingAs($staff)
            ->get('/stores/toko-utama/admin/orders')
            ->assertOk()
            ->assertDontSee('Tim Toko');
    }

    public function test_store_owner_can_update_store_profile_and_announcement_only_for_owned_store(): void
    {
        $this->seed([StoreAndUserSeeder::class, SiteConfigSeeder::class]);

        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $admin = User::query()->where('email', 'admin@icl-commerce.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@icl-commerce.local')->firstOrFail();

        foreach ([$admin, $staff] as $nonOwner) {
            $token = $nonOwner->createToken('non-owner')->plainTextToken;
            $this->app['auth']->forgetGuards();
            $this->putJson('/api/v1/stores/toko-utama/admin/settings', [
                'name' => 'Hack Toko',
                'origin_destination_code' => '151',
            ], [
                'Authorization' => 'Bearer '.$token,
            ])->assertStatus(403);
        }

        $ownerToken = $owner->createToken('owner-settings')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->putJson('/api/v1/stores/toko-utama/admin/settings', [
            'name' => 'Toko Utama ICL Resmi',
            'origin_destination_code' => '152',
            'address_line' => 'Jl. Kebon Jeruk No. 99',
            'description' => 'Pusat periferal kerja dan rakitan bergaransi.',
            'announcement_text' => 'Pengiriman sameday tersedia sampai jam 16.00 WIB.',
            'phone' => '081122334455',
            'contact_email' => 'tokoutama@icl.test',
            'supports_pickup' => true,
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Toko Utama ICL Resmi')
            ->assertJsonPath('data.origin_destination_code', '152')
            ->assertJsonPath('data.supports_pickup', true);

        $this->get('/stores/toko-utama')
            ->assertOk()
            ->assertSee('Toko Utama ICL Resmi')
            ->assertSee('Pusat periferal kerja dan rakitan bergaransi.')
            ->assertSee('Pengiriman sameday tersedia sampai jam 16.00 WIB.');
    }

    public function test_list_published_pages_works_with_serialized_cache_when_serializable_classes_is_false(): void
    {
        $this->seed([StoreAndUserSeeder::class, SiteConfigSeeder::class]);

        $previousDefault = config('cache.default');
        $previousSerializable = config('cache.serializable_classes');
        $service = app(SiteConfigService::class);

        try {
            config([
                'cache.default' => 'file',
                'cache.serializable_classes' => false,
            ]);
            Cache::setDefaultDriver('file');
            Cache::forget(SiteConfigService::PUBLISHED_PAGES_CACHE_KEY);

            // First call populates serialized cache; second call reads back from serialized cache.
            $first = $service->listPublishedPages();
            $second = $service->listPublishedPages();

            $this->assertInstanceOf(EloquentCollection::class, $first);
            $this->assertInstanceOf(EloquentCollection::class, $second);
            $this->assertNotEmpty($second);
            $this->assertInstanceOf(CmsPage::class, $second->first());
            $this->assertSame(
                $first->pluck('slug')->all(),
                $second->pluck('slug')->all(),
            );
            $this->assertContains('tentang-kami', $second->pluck('slug')->all());
        } finally {
            Cache::forget(SiteConfigService::PUBLISHED_PAGES_CACHE_KEY);
            config([
                'cache.default' => $previousDefault,
                'cache.serializable_classes' => $previousSerializable,
            ]);
            Cache::setDefaultDriver((string) $previousDefault);
        }
    }
}
