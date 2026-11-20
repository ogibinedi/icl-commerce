<?php

namespace Tests\Feature\Api\V1;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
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

class ProductReviewAndRecommendationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_verified_buyers_with_completed_orders_can_review_products(): void
    {
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);

        $product = Product::query()->where('slug', 'kaos-polos-cotton-30s')->firstOrFail();
        $variant = $product->variants()->firstOrFail();

        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();
        $nonBuyer = User::factory()->create();

        $customerToken = $customer->createToken('customer-web')->plainTextToken;
        $nonBuyerToken = $nonBuyer->createToken('non-buyer')->plainTextToken;

        // Guest cannot access authenticated review state endpoint.
        $this->getJson("/api/v1/me/products/{$product->id}/review")
            ->assertStatus(401);

        // Logged-in user who never bought the product cannot write a review.
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/me/products/{$product->id}/review", [
            'Authorization' => 'Bearer '.$nonBuyerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.can_review', false)
            ->assertJsonPath('data.has_completed_order', false);

        $this->app['auth']->forgetGuards();
        $this->putJson("/api/v1/me/products/{$product->id}/review", [
            'rating' => 5,
            'comment' => 'Saya belum pernah membeli produk ini.',
        ], [
            'Authorization' => 'Bearer '.$nonBuyerToken,
        ])->assertStatus(403);

        // Customer places an order (PENDING), then PAID, PACKED, SHIPPED -> still cannot review until COMPLETED.
        app(CartService::class)->addItem($customer, null, $variant->id, 1);
        $checkoutResult = app(CheckoutService::class)->checkout(
            user: $customer,
            guestTokenHash: null,
            idempotencyKey: 'review-test-chk-001',
            payload: [
                'fulfillment_type' => 'delivery',
                'customer' => [
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'phone' => '628110000003',
                ],
                'address' => [
                    'recipient_name' => $customer->name,
                    'phone' => '628110000003',
                    'address_line' => 'Jl. Kebon Jeruk No. 10',
                    'province' => 'DKI Jakarta',
                    'city' => 'Jakarta Barat',
                    'district' => 'Kebon Jeruk',
                    'postal_code' => '11530',
                    'destination_code' => '317305',
                ],
            ],
        );

        $order = $checkoutResult->checkout->orders->firstOrFail();
        $lifecycle = app(OrderLifecycleService::class);
        $lifecycle->transition($order->id, OrderStatus::PAID, 'system', note: 'Pembayaran diterima');
        $lifecycle->transition($order->id, OrderStatus::PACKED, 'store_admin', note: 'Sedang dikemas');
        $lifecycle->transition($order->id, OrderStatus::SHIPPED, 'store_admin', note: 'Dikirim kurir');

        $this->app['auth']->forgetGuards();
        $this->putJson("/api/v1/me/products/{$product->id}/review", [
            'rating' => 5,
            'comment' => 'Paket baru dikirim belum sampai.',
        ], [
            'Authorization' => 'Bearer '.$customerToken,
        ])->assertStatus(403);

        // Complete order via API.
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/orders/{$order->code}/complete", [], [
            'Authorization' => 'Bearer '.$customerToken,
        ])->assertOk();

        // Viewer endpoint shows eligible status & carries Cache-Control: no-store.
        $viewerRes = $this->getJson("/api/v1/me/products/{$product->id}/review", [
            'Authorization' => 'Bearer '.$customerToken,
        ]);
        $viewerRes
            ->assertOk()
            ->assertJsonPath('data.can_review', true)
            ->assertJsonPath('data.has_completed_order', true)
            ->assertJsonPath('data.review', null);
        $this->assertStringContainsString('no-store', (string) $viewerRes->headers->get('Cache-Control'));

        // Customer creates review (rating 5).
        $this->putJson("/api/v1/me/products/{$product->id}/review", [
            'rating' => 5,
            'title' => 'Adem dan jahitan rapi',
            'comment' => 'Bahannya lembut dan ukuran sesuai deskripsi toko.',
        ], [
            'Authorization' => 'Bearer '.$customerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.review.rating', 5)
            ->assertJsonPath('data.review.is_verified_purchase', true)
            ->assertJsonPath('data.review.reviewer_name', $customer->name)
            ->assertJsonPath('data.summary.rating_avg', 5)
            ->assertJsonPath('data.summary.reviews_count', 1);

        // Customer updates existing review (upsert to rating 4).
        $this->putJson("/api/v1/me/products/{$product->id}/review", [
            'rating' => 4,
            'title' => 'Nyaman dipakai harian',
            'comment' => 'Setelah dicuci tetap nyaman dan tidak menyusut.',
        ], [
            'Authorization' => 'Bearer '.$customerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.review.rating', 4)
            ->assertJsonPath('data.summary.rating_avg', 4)
            ->assertJsonPath('data.summary.reviews_count', 1)
            ->assertJsonPath('data.summary.distribution.4', 1);

        // Public reviews endpoint supports filter & sort and returns real aggregate summary.
        $this->getJson("/api/v1/products/{$product->id}/reviews?rating=4&sort=lowest")
            ->assertOk()
            ->assertJsonPath('data.summary.rating_avg', 4)
            ->assertJsonPath('data.summary.reviews_count', 1)
            ->assertJsonCount(1, 'data.reviews')
            ->assertJsonPath('data.reviews.0.title', 'Nyaman dipakai harian');

        $this->getJson("/api/v1/products/{$product->id}/reviews?rating=5")
            ->assertOk()
            ->assertJsonCount(0, 'data.reviews');

        // Public product detail & catalog endpoints expose real rating_avg and reviews_count.
        $this->getJson("/api/v1/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('data.rating_avg', 4)
            ->assertJsonPath('data.reviews_count', 1);

        $catalogRes = $this->getJson('/api/v1/products?q=Kaos+Polos+Premium');
        $catalogRes
            ->assertOk()
            ->assertJsonPath('data.0.rating_avg', 4)
            ->assertJsonPath('data.0.reviews_count', 1);

        // Customer deletes own review -> summary returns null rating_avg and 0 count.
        $this->deleteJson("/api/v1/me/products/{$product->id}/review", [], [
            'Authorization' => 'Bearer '.$customerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.summary.rating_avg', null)
            ->assertJsonPath('data.summary.reviews_count', 0);

        $this->getJson("/api/v1/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('data.rating_avg', null)
            ->assertJsonPath('data.reviews_count', 0);
    }

    public function test_recommendations_endpoint_returns_deduplicated_relevant_products_and_excludes_inactive(): void
    {
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $tops = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();
        $kaos = Product::query()->where('slug', 'kaos-polos-cotton-30s')->firstOrFail();

        $inactiveProduct = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $tops->id,
            'name' => 'Produk Nonaktif Rahasia',
            'slug' => 'produk-nonaktif-rahasia',
            'is_active' => false,
        ]);
        $inactiveVariant = ProductVariant::query()->create([
            'product_id' => $inactiveProduct->id,
            'store_id' => $store->id,
            'sku' => 'NONAKTIF-01',
            'is_default' => true,
            'price' => 50000,
            'weight_grams' => 200,
            'is_active' => true,
        ]);
        Inventory::query()->create([
            'variant_id' => $inactiveVariant->id,
            'qty_on_hand' => 10,
            'qty_reserved' => 0,
        ]);

        $res = $this->getJson("/api/v1/products/{$kaos->id}/recommendations")
            ->assertOk();

        $recommended = $res->json('data.recommended');
        $moreFromStore = $res->json('data.more_from_store');

        $this->assertNotEmpty($recommended);
        $this->assertNotEmpty($moreFromStore);

        $recIds = array_column($recommended, 'id');
        $storeIds = array_column($moreFromStore, 'id');

        // Same-category item ('kemeja-lengan-pendek-oxford') should be prioritized into recommended.
        $recSlugs = array_column($recommended, 'slug');
        $this->assertContains('kemeja-lengan-pendek-oxford', $recSlugs);

        // Must exclude current product and inactive products.
        $this->assertNotContains($kaos->id, $recIds);
        $this->assertNotContains($kaos->id, $storeIds);
        $this->assertNotContains($inactiveProduct->id, $recIds);
        $this->assertNotContains($inactiveProduct->id, $storeIds);

        // Zero overlap between recommended and more_from_store.
        $this->assertSame([], array_values(array_intersect($recIds, $storeIds)));
    }
}
