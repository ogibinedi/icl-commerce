<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApiErrorCode;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Models\WishlistItem;
use App\Support\GuestToken;
use Database\Seeders\CatalogTaxonomySeeder;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WishlistAndGuestLookupTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_pages_for_wishlist_and_guest_order_lookup_render_with_no_store_headers(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $home = $this->get('/');
        $home->assertOk()
            ->assertSee('data-wishlist-count', false)
            ->assertSee('/wishlist', false)
            ->assertSee('/cek-pesanan', false);

        $wishlistPage = $this->get('/wishlist');
        $wishlistPage->assertOk()
            ->assertSee('wishlist-workbench', false)
            ->assertSee('Wishlist');
        $this->assertStringContainsString('no-store', (string) $wishlistPage->headers->get('Cache-Control'));

        $lookupPage = $this->get('/cek-pesanan?code=CHK-20261119-TEST1234');
        $lookupPage->assertOk()
            ->assertSee('guest-order-lookup', false)
            ->assertSee('CHK-20261119-TEST1234', false);
        $this->assertStringContainsString('no-store', (string) $lookupPage->headers->get('Cache-Control'));
    }

    public function test_wishlist_api_supports_guest_crud_validation_actor_isolation_and_login_merge(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'laptop-komputer')->firstOrFail();
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();

        $productA = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Laptop Wishlist Satu',
            'slug' => 'laptop-wishlist-satu',
            'is_active' => true,
        ]);
        $variantA = ProductVariant::query()->create([
            'product_id' => $productA->id,
            'store_id' => $store->id,
            'sku' => 'WISH-LAP-01',
            'is_default' => true,
            'price' => 6500000,
            'weight_grams' => 1500,
            'is_active' => true,
        ]);
        Inventory::query()->create(['variant_id' => $variantA->id, 'qty_on_hand' => 5, 'qty_reserved' => 0]);

        $productB = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Monitor Wishlist Dua',
            'slug' => 'monitor-wishlist-dua',
            'is_active' => true,
        ]);
        $variantB = ProductVariant::query()->create([
            'product_id' => $productB->id,
            'store_id' => $store->id,
            'sku' => 'WISH-MON-02',
            'is_default' => true,
            'price' => 2100000,
            'weight_grams' => 3000,
            'is_active' => true,
        ]);
        Inventory::query()->create(['variant_id' => $variantB->id, 'qty_on_hand' => 4, 'qty_reserved' => 0]);

        $inactiveProduct = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Produk Nonaktif',
            'slug' => 'produk-nonaktif-wish',
            'is_active' => false,
        ]);

        // First-time anonymous GET without guest token succeeds with empty list.
        $this->getJson('/api/v1/wishlist')
            ->assertOk()
            ->assertJsonPath('data.count', 0)
            ->assertJsonCount(0, 'data.items');

        // Mutations without actor fail with 401.
        $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $productA->id])
            ->assertStatus(401)
            ->assertJsonPath('error_code', ApiErrorCode::UNAUTHENTICATED->value);

        $guestToken = GuestToken::generate();
        $otherGuestToken = GuestToken::generate();

        // Reject inactive product.
        $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $inactiveProduct->id], [
            'X-Guest-Token' => $guestToken,
        ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);

        // Toggle products A and B for guest.
        $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $productA->id], [
            'X-Guest-Token' => $guestToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.wishlisted', true)
            ->assertJsonPath('data.count', 1);

        $this->postJson('/api/v1/wishlist/items', ['product_id' => $productB->id], [
            'X-Guest-Token' => $guestToken,
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.count', 2);

        $this->getJson('/api/v1/wishlist', ['X-Guest-Token' => $guestToken])
            ->assertOk()
            ->assertJsonPath('data.count', 2)
            ->assertJsonPath('data.items.0.id', $productB->id)
            ->assertJsonPath('data.items.0.default_variant_id', $variantB->id)
            ->assertJsonPath('data.items.0.requires_selection', false);

        // Another guest cannot see or delete first guest's wishlist items.
        $this->getJson('/api/v1/wishlist', ['X-Guest-Token' => $otherGuestToken])
            ->assertOk()
            ->assertJsonPath('data.count', 0);

        $this->deleteJson("/api/v1/wishlist/items/{$productA->id}", [], [
            'X-Guest-Token' => $otherGuestToken,
        ])->assertOk();

        $this->assertSame(2, WishlistItem::query()->where('guest_token_hash', GuestToken::hash($guestToken))->count());

        // Pre-seed Product A on Customer account, then login with X-Guest-Token -> merges A & B deduplicated cleanly.
        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();
        $customer->forceFill(['password' => Hash::make('secret-pass')])->save();

        WishlistItem::query()->create([
            'user_id' => $customer->id,
            'product_id' => $productA->id,
        ]);

        $loginRes = $this->postJson('/api/v1/auth/login', [
            'email' => $customer->email,
            'password' => 'secret-pass',
            'device_name' => 'wishlist-test',
        ], [
            'X-Guest-Token' => $guestToken,
        ]);

        $loginRes->assertOk();
        $bearerToken = (string) $loginRes->json('data.token');

        $this->assertDatabaseMissing('wishlist_items', [
            'guest_token_hash' => GuestToken::hash($guestToken),
        ]);
        $this->assertSame(2, WishlistItem::query()->where('user_id', $customer->id)->count());

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/wishlist', ['Authorization' => 'Bearer '.$bearerToken])
            ->assertOk()
            ->assertJsonPath('data.count', 2);

        // Toggle off Product B as logged-in user.
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $productB->id], [
            'Authorization' => 'Bearer '.$bearerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.wishlisted', false)
            ->assertJsonPath('data.count', 1);

        $this->assertSame(1, WishlistItem::query()->where('user_id', $customer->id)->count());
        $this->assertNotNull($owner->id);
    }

    public function test_seeded_admin_and_staff_accounts_have_distinct_store_role_permissions(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $admin = User::query()->where('email', 'admin@icl-commerce.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@icl-commerce.local')->firstOrFail();

        $adminToken = $admin->createToken('role-admin')->plainTextToken;
        $staffToken = $staff->createToken('role-staff')->plainTextToken;

        // Admin can access payments list, cannot manage store team members (owner-only).
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/stores/toko-utama/admin/payments', ['Authorization' => 'Bearer '.$adminToken])
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/stores/toko-utama/admin/members', ['Authorization' => 'Bearer '.$adminToken])
            ->assertForbidden();

        // Staff can view store orders/products, cannot access payments verification or team members.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/stores/toko-utama/admin/orders', ['Authorization' => 'Bearer '.$staffToken])
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/stores/toko-utama/admin/payments', ['Authorization' => 'Bearer '.$staffToken])
            ->assertForbidden();
    }
}
