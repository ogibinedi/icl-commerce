<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorefrontAndAdminWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_catalog_filters_product_detail_seo_and_sitemap(): void
    {
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);

        $this->get('/')
            ->assertOk()
            ->assertSee('Kaos Polos Premium Cotton Combed 30s')
            ->assertSee('Ultrabook Pro 14 Layar IPS FHD')
            ->assertSee('Rp 89.000');

        $this->get('/catalog?q=Ultrabook')
            ->assertOk()
            ->assertSee('Ultrabook Pro 14 Layar IPS FHD')
            ->assertDontSee('Kaos Polos Premium Cotton Combed 30s');

        $this->get('/catalog?category=fashion&attrs[color]=hitam')
            ->assertOk()
            ->assertSee('Kaos Polos Premium Cotton Combed 30s');

        $this->get('/stores/toko-utama')
            ->assertOk()
            ->assertSee('Toko Utama ICL');

        $detail = $this->get('http://127.0.0.1:8000/products/kaos-polos-cotton-30s');
        $detail
            ->assertOk()
            ->assertSee('og:title', false)
            ->assertSee('og:image', false)
            ->assertSee('http://127.0.0.1:8000/storage/products/', false)
            ->assertSee('application/ld+json', false)
            ->assertDontSee('"image":null', false)
            ->assertSee('product-detail-workbench')
            ->assertSee('Cotton Combed 30s')
            ->assertSee('91000')
            ->assertSee('95000');

        // Laptop product exposes full 2x2 independent combinations (not locked 2 pairs).
        $this->get('/products/ultrabook-pro-14')
            ->assertOk()
            ->assertSee('12499000')
            ->assertSee('13799000')
            ->assertSee('14699000')
            ->assertSee('15999000');

        // Standalone parts and modular barebone PC work cleanly on SSR PDP & catalog.
        $this->get('/products/pc-barebone-workstation-i5')
            ->assertOk()
            ->assertSee('4250000')
            ->assertSee('RAM 16GB DDR4 3200MHz')
            ->assertSee('HDD SATA 1TB');

        $this->get('/catalog?category=komponen-pc')
            ->assertOk()
            ->assertSee('RAM DDR4 3200MHz Laptop')
            ->assertSee('Internal Storage SSD NVMe');

        $sitemap = $this->get('/sitemap.xml');
        $sitemap
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=utf-8')
            ->assertSee('<urlset', false)
            ->assertSee('/products/kaos-polos-cotton-30s', false)
            ->assertSee('/stores/toko-utama', false);
    }

    public function test_store_admin_catalog_page_is_restricted_to_store_members(): void
    {
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);

        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();

        $this->get('/stores/toko-utama/admin/products')
            ->assertRedirect('/login');

        $this->actingAs($customer)
            ->get('/stores/toko-utama/admin/products')
            ->assertForbidden();

        $this->actingAs($owner)
            ->get('/stores/toko-utama/admin/products')
            ->assertOk()
            ->assertSee('store-product-manager')
            ->assertSee('Toko Utama ICL');
    }

    public function test_storefront_landing_renders_showcase_and_hides_it_when_filtered(): void
    {
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);

        $this->get('/')
            ->assertOk()
            ->assertSee('Produk Siap Kirim')
            ->assertSee('Cek Ongkir Sebelum Checkout')
            ->assertSee('Berlangganan Newsletter Kami')
            ->assertDontSee('WELCOME20')
            ->assertDontSee('TECHDEAL')
            ->assertDontSee('Pembeli Terverifikasi')
            ->assertDontSee('Deal Of The Day')
            ->assertDontSee('Rating preview');

        $this->get('/register')
            ->assertOk()
            ->assertDontSee('WELCOME20');

        $this->get('/catalog?q=Ultrabook')
            ->assertOk()
            ->assertSee('Hasil Pencarian: "Ultrabook"', false)
            ->assertDontSee('Produk Siap Kirim')
            ->assertDontSee('Cek Ongkir Sebelum Checkout');
    }

    public function test_cart_and_checkout_pages_render_full_width_shell_and_vue_workbench(): void
    {
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);

        $this->get('/cart')
            ->assertOk()
            ->assertSee('icl-shell', false)
            ->assertSee('checkout-workbench', false)
            ->assertSee('Keranjang Belanja');

        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();

        $this->actingAs($customer)
            ->get('/checkout')
            ->assertOk()
            ->assertSee('icl-shell', false)
            ->assertSee('checkout-workbench', false)
            ->assertSee('pembeli@icl-commerce.local');
    }
}
