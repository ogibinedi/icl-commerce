<?php

namespace Tests\Feature\Web;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderLifecycleService;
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
            ->assertDontSee('Ulasan pembeli (Preview)')
            ->assertDontSee('aggregateRating', false)
            ->assertSee('product-detail-workbench')
            ->assertSee('Produk yang Mungkin Anda Suka')
            ->assertSee('Lainnya dari Toko Utama ICL')
            ->assertSee('Tentang Kami')
            ->assertSee('Cara Belanja')
            ->assertSee('Cotton Combed 30s')
            ->assertSee('91000')
            ->assertSee('95000');

        // Once a verified review exists, JSON-LD exposes real AggregateRating.
        $kaos = Product::query()->where('slug', 'kaos-polos-cotton-30s')->firstOrFail();
        $variant = $kaos->variants()->firstOrFail();
        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();
        app(CartService::class)->addItem($customer, null, $variant->id, 1);
        $chk = app(CheckoutService::class)->checkout(
            user: $customer,
            guestTokenHash: null,
            idempotencyKey: 'web-review-schema-001',
            payload: [
                'fulfillment_type' => 'delivery',
                'customer' => ['name' => $customer->name, 'email' => $customer->email, 'phone' => '628110000003'],
                'address' => [
                    'recipient_name' => $customer->name,
                    'phone' => '628110000003',
                    'address_line' => 'Jl. Kebon Jeruk No. 1',
                    'province' => 'DKI Jakarta',
                    'city' => 'Jakarta Barat',
                    'district' => 'Kebon Jeruk',
                    'postal_code' => '11530',
                    'destination_code' => '317305',
                ],
            ],
        );
        $order = $chk->checkout->orders->firstOrFail();
        $lifecycle = app(OrderLifecycleService::class);
        $lifecycle->transition($order->id, OrderStatus::PAID, 'system');
        $lifecycle->transition($order->id, OrderStatus::PACKED, 'store_admin');
        $lifecycle->transition($order->id, OrderStatus::SHIPPED, 'store_admin');
        $lifecycle->transition($order->id, OrderStatus::COMPLETED, 'customer', $customer->id);

        ProductReview::query()->create([
            'product_id' => $kaos->id,
            'store_id' => $kaos->store_id,
            'user_id' => $customer->id,
            'order_id' => $order->id,
            'rating' => 5,
            'title' => 'Mantap',
            'comment' => 'Kualitas bahan sangat bagus.',
            'is_visible' => true,
        ]);

        $this->get('/products/kaos-polos-cotton-30s')
            ->assertOk()
            ->assertSee('"aggregateRating"', false)
            ->assertSee('"reviewCount":1', false);

        // Product without any images shows automatic placeholder text on catalog & PDP.
        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $tops = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();
        $noImgProduct = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $tops->id,
            'name' => 'Produk Tanpa Foto Uji',
            'slug' => 'produk-tanpa-foto-uji',
            'is_active' => true,
        ]);
        $noImgVariant = ProductVariant::query()->create([
            'product_id' => $noImgProduct->id,
            'store_id' => $store->id,
            'sku' => 'NOIMG-01',
            'is_default' => true,
            'price' => 45000,
            'weight_grams' => 180,
            'is_active' => true,
        ]);
        Inventory::query()->create([
            'variant_id' => $noImgVariant->id,
            'qty_on_hand' => 5,
            'qty_reserved' => 0,
        ]);

        $this->get('/products/produk-tanpa-foto-uji')
            ->assertOk()
            ->assertSee('Tanpa Foto');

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
