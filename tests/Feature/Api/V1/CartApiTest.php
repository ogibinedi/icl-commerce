<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApiErrorCode;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductAddonGroup;
use App\Models\ProductAddonOption;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Support\GuestToken;
use Database\Seeders\CatalogTaxonomySeeder;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_cart_requires_authentication_or_valid_guest_token(): void
    {
        $this->getJson('/api/v1/cart')
            ->assertStatus(401)
            ->assertJsonPath('error_code', ApiErrorCode::UNAUTHENTICATED->value);

        $this->withHeaders(['X-Guest-Token' => 'not-a-uuid'])
            ->getJson('/api/v1/cart')
            ->assertStatus(401)
            ->assertJsonPath('error_code', ApiErrorCode::UNAUTHENTICATED->value);

        $guestToken = GuestToken::generate();
        $this->withHeaders(['X-Guest-Token' => $guestToken])
            ->getJson('/api/v1/cart')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_items', 0)
            ->assertJsonPath('data.total_qty', 0)
            ->assertJsonPath('data.subtotal', 0)
            ->assertJsonPath('data.is_checkout_ready', false);
    }

    public function test_guest_and_bearer_token_user_can_manage_cart_with_modular_addons_and_stock_guards(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'komponen-pc')->firstOrFail();

        $ramProduct = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'RAM DDR4 16GB Cabutan',
            'slug' => 'ram-ddr4-16gb-cabutan',
            'is_active' => true,
        ]);

        $ramVariant = ProductVariant::query()->create([
            'product_id' => $ramProduct->id,
            'store_id' => $store->id,
            'sku' => 'RAM-16-CABUTAN',
            'is_default' => true,
            'price' => 450000,
            'weight_grams' => 120,
            'is_active' => true,
        ]);

        Inventory::query()->create([
            'variant_id' => $ramVariant->id,
            'qty_on_hand' => 3,
            'qty_reserved' => 1, // available = 2
        ]);

        $barebone = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'PC Barebone i5',
            'slug' => 'pc-barebone-i5',
            'is_active' => true,
        ]);

        $bareboneVariant = ProductVariant::query()->create([
            'product_id' => $barebone->id,
            'store_id' => $store->id,
            'sku' => 'PC-BAREBONE-I5',
            'is_default' => true,
            'price' => 3000000,
            'weight_grams' => 4500,
            'is_active' => true,
        ]);

        Inventory::query()->create([
            'variant_id' => $bareboneVariant->id,
            'qty_on_hand' => 5,
            'qty_reserved' => 0,
        ]);

        ProductImage::query()->create([
            'product_id' => $barebone->id,
            'variant_id' => $bareboneVariant->id,
            'path_original' => 'products/barebone-original.webp',
            'path_medium' => 'products/barebone-medium.webp',
            'path_thumb' => 'products/barebone-thumb.webp',
            'sort_order' => 0,
        ]);

        $ramGroup = ProductAddonGroup::query()->create([
            'product_id' => $barebone->id,
            'name' => 'Pilih RAM',
            'is_required' => true,
            'selection_mode' => 'single',
            'sort_order' => 1,
        ]);

        $addonRam16 = ProductAddonOption::query()->create([
            'addon_group_id' => $ramGroup->id,
            'linked_variant_id' => $ramVariant->id,
            'label' => 'RAM 16GB DDR4',
            'condition_label' => 'Cabutan',
            'price' => 450000,
            'weight_grams' => 120,
            'is_default' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $addonRam32 = ProductAddonOption::query()->create([
            'addon_group_id' => $ramGroup->id,
            'linked_variant_id' => null,
            'label' => 'RAM 32GB DDR4',
            'condition_label' => 'Baru',
            'price' => 950000,
            'weight_grams' => 150,
            'is_default' => false,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $guestToken = GuestToken::generate();

        // Missing required addon group -> 422
        $this->withHeaders(['X-Guest-Token' => $guestToken])
            ->postJson('/api/v1/cart/items', [
                'variant_id' => $bareboneVariant->id,
                'qty' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value)
            ->assertJsonStructure(['details' => ['addon_option_ids']]);

        // Picking 2 options in a single-select addon group -> 422
        $this->withHeaders(['X-Guest-Token' => $guestToken])
            ->postJson('/api/v1/cart/items', [
                'variant_id' => $bareboneVariant->id,
                'qty' => 1,
                'addon_option_ids' => [$addonRam16->id, $addonRam32->id],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);

        // Add Barebone + Linked RAM 16GB (qty 1) -> succeeds
        $first = $this->withHeaders(['X-Guest-Token' => $guestToken])
            ->postJson('/api/v1/cart/items', [
                'variant_id' => $bareboneVariant->id,
                'qty' => 1,
                'addon_option_ids' => [$addonRam16->id],
                'note' => 'Pasang sekalian',
            ]);

        $first
            ->assertStatus(201)
            ->assertJsonPath('data.total_items', 1)
            ->assertJsonPath('data.total_qty', 1)
            ->assertJsonPath('data.subtotal', 3450000)
            ->assertJsonPath('data.total_weight_grams', 4620)
            ->assertJsonPath('data.items.0.available_stock', 2)
            ->assertJsonPath('data.items.0.addons.0.linked_sku', 'RAM-16-CABUTAN')
            ->assertJsonMissingPath('data.items.0.qty_on_hand')
            ->assertJsonMissingPath('data.items.0.qty_reserved');

        $this->assertStringContainsString('/storage/products/barebone-thumb.webp', (string) $first->json('data.items.0.thumbnail_url'));

        $firstItemId = (int) $first->json('data.items.0.id');

        // Add SAME Barebone variant with DIFFERENT addon (RAM 32GB) -> stored as distinct line via configuration_hash
        $second = $this->withHeaders(['X-Guest-Token' => $guestToken])
            ->postJson('/api/v1/cart/items', [
                'variant_id' => $bareboneVariant->id,
                'qty' => 1,
                'addon_option_ids' => [$addonRam32->id],
            ]);

        $second
            ->assertStatus(201)
            ->assertJsonPath('data.total_items', 2)
            ->assertJsonPath('data.total_qty', 2)
            ->assertJsonPath('data.subtotal', 3450000 + 3950000);

        // Aggregate linked RAM stock check: cart already demands 1 linked RAM 16GB (available = 2).
        // Adding 2 standalone RAM 16GB makes total demand = 3 > 2 -> 409 INSUFFICIENT_STOCK.
        $this->withHeaders(['X-Guest-Token' => $guestToken])
            ->postJson('/api/v1/cart/items', [
                'variant_id' => $ramVariant->id,
                'qty' => 2,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error_code', ApiErrorCode::INSUFFICIENT_STOCK->value)
            ->assertJsonPath('details.0.variant_id', $ramVariant->id)
            ->assertJsonPath('details.0.requested', 3)
            ->assertJsonPath('details.0.available', 2);

        // Updating first item to qty 2 works (total RAM demand = 2 <= 2)
        $this->withHeaders(['X-Guest-Token' => $guestToken])
            ->patchJson("/api/v1/cart/items/{$firstItemId}", [
                'qty' => 2,
                'note' => 'Dua unit rakit rapi',
            ])
            ->assertOk()
            ->assertJsonPath('data.items.0.qty', 2)
            ->assertJsonPath('data.items.0.note', 'Dua unit rakit rapi');

        // Another guest cannot modify or delete this cart's item (IDOR -> 404)
        $otherGuest = GuestToken::generate();
        $this->withHeaders(['X-Guest-Token' => $otherGuest])
            ->patchJson("/api/v1/cart/items/{$firstItemId}", ['qty' => 1])
            ->assertStatus(404);

        $this->withHeaders(['X-Guest-Token' => $otherGuest])
            ->deleteJson("/api/v1/cart/items/{$firstItemId}")
            ->assertStatus(404);

        // Remove item & clear cart
        $this->withHeaders(['X-Guest-Token' => $guestToken])
            ->deleteJson("/api/v1/cart/items/{$firstItemId}")
            ->assertOk()
            ->assertJsonPath('data.total_items', 1);

        $this->withHeaders(['X-Guest-Token' => $guestToken])
            ->deleteJson('/api/v1/cart')
            ->assertOk()
            ->assertJsonPath('data.total_items', 0);

        // Mobile Bearer Token user can access cart without X-Guest-Token
        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $customer->email,
            'password' => 'password',
            'device_name' => 'Mobile QA',
        ])->assertOk();

        $token = (string) $login->json('data.token');

        $this->withToken($token)
            ->postJson('/api/v1/cart/items', [
                'variant_id' => $ramVariant->id,
                'qty' => 1,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.total_qty', 1)
            ->assertJsonPath('data.subtotal', 450000);
    }

    public function test_guest_cart_merges_into_user_cart_on_api_login_and_web_login(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();
        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Kaos Merge Test',
            'slug' => 'kaos-merge-test',
            'is_active' => true,
        ]);

        $variantA = ProductVariant::query()->create([
            'product_id' => $product->id,
            'store_id' => $store->id,
            'sku' => 'MERGE-A',
            'is_default' => true,
            'price' => 100000,
            'weight_grams' => 200,
            'is_active' => true,
        ]);
        Inventory::query()->create(['variant_id' => $variantA->id, 'qty_on_hand' => 4, 'qty_reserved' => 0]);

        $variantB = ProductVariant::query()->create([
            'product_id' => $product->id,
            'store_id' => $store->id,
            'sku' => 'MERGE-B',
            'is_default' => false,
            'price' => 120000,
            'weight_grams' => 220,
            'is_active' => true,
        ]);
        Inventory::query()->create(['variant_id' => $variantB->id, 'qty_on_hand' => 5, 'qty_reserved' => 0]);

        // Existing user cart has 3x variantA
        $bearerToken = $customer->createToken('initial')->plainTextToken;
        $this->postJson('/api/v1/cart/items', ['variant_id' => $variantA->id, 'qty' => 3], [
            'Authorization' => 'Bearer '.$bearerToken,
        ])->assertStatus(201);

        // Reset Sanctum guard state before sending an unauthenticated guest request in the same test
        $this->app['auth']->forgetGuards();

        // Guest adds 2x variantA (combined 5 > available 4 -> capped to 4) and 2x variantB
        $guestToken = GuestToken::generate();
        $this->postJson('/api/v1/cart/items', ['variant_id' => $variantA->id, 'qty' => 2], [
            'X-Guest-Token' => $guestToken,
        ])->assertStatus(201);
        $this->postJson('/api/v1/cart/items', ['variant_id' => $variantB->id, 'qty' => 2], [
            'X-Guest-Token' => $guestToken,
        ])->assertStatus(201);

        // Login via API with X-Guest-Token triggers merge
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $customer->email,
            'password' => 'password',
            'device_name' => 'Android Merge',
        ], [
            'X-Guest-Token' => $guestToken,
        ])->assertOk();

        $newToken = (string) $login->json('data.token');

        // Guest cart deleted, user cart has capped 4x variantA + 2x variantB
        $this->assertDatabaseMissing('carts', ['guest_token_hash' => GuestToken::hash($guestToken)]);

        $this->getJson('/api/v1/cart', [
            'Authorization' => 'Bearer '.$newToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.total_items', 2)
            ->assertJsonPath('data.total_qty', 6)
            ->assertJsonPath('data.subtotal', (4 * 100000) + (2 * 120000));

        // Now test Web login merge via icl_guest_token cookie
        $this->app['auth']->forgetGuards();
        $webGuestToken = GuestToken::generate();
        $this->withCredentials()
            ->withUnencryptedCookie('icl_guest_token', $webGuestToken)
            ->postJson('/api/v1/cart/items', ['variant_id' => $variantB->id, 'qty' => 1])
            ->assertStatus(201);

        $this->withUnencryptedCookie('icl_guest_token', $webGuestToken)
            ->post('/login', [
                'email' => $customer->email,
                'password' => 'password',
            ])
            ->assertRedirect('/account');

        $this->assertDatabaseMissing('carts', ['guest_token_hash' => GuestToken::hash($webGuestToken)]);

        $this->getJson('/api/v1/cart', [
            'Authorization' => 'Bearer '.$newToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.total_qty', 7);
    }
}
