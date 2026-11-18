<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApiErrorCode;
use App\Enums\OrderStatus;
use App\Enums\StoreStatus;
use App\Jobs\ReleaseExpiredReservationsJob;
use App\Models\Address;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductAddonGroup;
use App\Models\ProductAddonOption;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\OrderLifecycleService;
use App\Support\GuestToken;
use Database\Seeders\CatalogTaxonomySeeder;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CheckoutAndOrderApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_multi_store_checkout_creates_per_store_orders_reserves_main_and_addon_stock_and_protects_lookup(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $storeA = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $storeB = Store::query()->create([
            'name' => 'Toko Cabang Bandung',
            'slug' => 'toko-cabang-bandung',
            'status' => StoreStatus::ACTIVE,
            'origin_destination_code' => '23',
            'supports_pickup' => true,
            'is_default' => false,
        ]);

        $pcCategory = Category::query()->where('slug', 'komponen-pc')->firstOrFail();
        $fashionCategory = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();

        // Store A: Barebone + linked RAM addon
        $ramProduct = Product::query()->create([
            'store_id' => $storeA->id,
            'category_id' => $pcCategory->id,
            'name' => 'RAM 16GB Cabutan',
            'slug' => 'ram-16gb-cabutan-chk',
            'is_active' => true,
        ]);
        $ramVariant = ProductVariant::query()->create([
            'product_id' => $ramProduct->id,
            'store_id' => $storeA->id,
            'sku' => 'CHK-RAM-16',
            'is_default' => true,
            'price' => 450000,
            'weight_grams' => 100,
            'is_active' => true,
        ]);
        Inventory::query()->create(['variant_id' => $ramVariant->id, 'qty_on_hand' => 5, 'qty_reserved' => 0]);

        $barebone = Product::query()->create([
            'store_id' => $storeA->id,
            'category_id' => $pcCategory->id,
            'name' => 'PC Barebone Pro',
            'slug' => 'pc-barebone-pro-chk',
            'is_active' => true,
        ]);
        $bareboneVariant = ProductVariant::query()->create([
            'product_id' => $barebone->id,
            'store_id' => $storeA->id,
            'sku' => 'CHK-BAREBONE',
            'is_default' => true,
            'price' => 3200000,
            'weight_grams' => 4000,
            'is_active' => true,
        ]);
        Inventory::query()->create(['variant_id' => $bareboneVariant->id, 'qty_on_hand' => 3, 'qty_reserved' => 0]);

        $ramGroup = ProductAddonGroup::query()->create([
            'product_id' => $barebone->id,
            'name' => 'RAM',
            'is_required' => true,
            'selection_mode' => 'single',
            'sort_order' => 1,
        ]);
        $ramAddon = ProductAddonOption::query()->create([
            'addon_group_id' => $ramGroup->id,
            'linked_variant_id' => $ramVariant->id,
            'label' => 'RAM 16GB DDR4',
            'condition_label' => 'Cabutan',
            'price' => 450000,
            'weight_grams' => 100,
            'is_default' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        // Store B: Fashion item
        $shirt = Product::query()->create([
            'store_id' => $storeB->id,
            'category_id' => $fashionCategory->id,
            'name' => 'Kaos Cabang',
            'slug' => 'kaos-cabang-chk',
            'is_active' => true,
        ]);
        $shirtVariant = ProductVariant::query()->create([
            'product_id' => $shirt->id,
            'store_id' => $storeB->id,
            'sku' => 'CHK-SHIRT-M',
            'is_default' => true,
            'price' => 125000,
            'weight_grams' => 250,
            'is_active' => true,
        ]);
        Inventory::query()->create(['variant_id' => $shirtVariant->id, 'qty_on_hand' => 10, 'qty_reserved' => 0]);

        $guestToken = GuestToken::generate();

        // Add items from both stores
        $this->withHeaders(['X-Guest-Token' => $guestToken])
            ->postJson('/api/v1/cart/items', [
                'variant_id' => $bareboneVariant->id,
                'qty' => 2,
                'addon_option_ids' => [$ramAddon->id],
            ])
            ->assertStatus(201);

        $this->withHeaders(['X-Guest-Token' => $guestToken])
            ->postJson('/api/v1/cart/items', [
                'variant_id' => $shirtVariant->id,
                'qty' => 3,
            ])
            ->assertStatus(201);

        $checkoutPayload = [
            'fulfillment_type' => 'delivery',
            'customer' => [
                'name' => 'Rina Kartika',
                'email' => 'rina@example.com',
                'phone' => '0812-9988-7766',
            ],
            'address' => [
                'recipient_name' => 'Rina Kartika',
                'phone' => '0812-9988-7766',
                'address_line' => 'Jl. Braga No. 12',
                'province' => 'Jawa Barat',
                'city' => 'Bandung',
                'district' => 'Sumur Bandung',
                'postal_code' => '40111',
            ],
        ];

        // Missing Idempotency-Key -> 422
        $this->withHeaders(['X-Guest-Token' => $guestToken])
            ->postJson('/api/v1/checkout', $checkoutPayload)
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value)
            ->assertJsonStructure(['details' => ['idempotency_key']]);

        // Valid checkout with Idempotency-Key -> 201
        $idempotencyKey = 'chk-multi-store-001';
        $res = $this->withHeaders([
            'X-Guest-Token' => $guestToken,
            'Idempotency-Key' => $idempotencyKey,
        ])->postJson('/api/v1/checkout', $checkoutPayload);

        $expectedStoreATotal = (3200000 + 450000) * 2; // 7,300,000
        $expectedStoreBTotal = 125000 * 3; // 375,000
        $expectedGrandTotal = $expectedStoreATotal + $expectedStoreBTotal; // 7,675,000

        $res
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.idempotent_replay', false)
            ->assertJsonPath('data.checkout.grand_total', $expectedGrandTotal)
            ->assertJsonPath('data.checkout.customer_snapshot.phone', '6281299887766')
            ->assertJsonCount(2, 'data.checkout.orders')
            ->assertJsonPath('data.checkout.orders.0.total', $expectedStoreATotal)
            ->assertJsonPath('data.checkout.orders.0.items.0.addons.0.sku', 'CHK-RAM-16')
            ->assertJsonPath('data.checkout.orders.0.items.0.addons.0.qty', 2)
            ->assertJsonPath('data.checkout.orders.1.total', $expectedStoreBTotal);

        $checkoutCode = (string) $res->json('data.checkout.code');
        $guestAccessToken = (string) $res->json('data.guest_access_token');
        $orderACode = (string) $res->json('data.checkout.orders.0.code');
        $this->assertNotSame('', $guestAccessToken);

        // Verify atomic stock reservation on BOTH main variants AND linked addon variant
        $this->assertDatabaseHas('inventories', ['variant_id' => $bareboneVariant->id, 'qty_on_hand' => 3, 'qty_reserved' => 2]);
        $this->assertDatabaseHas('inventories', ['variant_id' => $ramVariant->id, 'qty_on_hand' => 5, 'qty_reserved' => 2]);
        $this->assertDatabaseHas('inventories', ['variant_id' => $shirtVariant->id, 'qty_on_hand' => 10, 'qty_reserved' => 3]);

        // Cart is cleared
        $this->withHeaders(['X-Guest-Token' => $guestToken])
            ->getJson('/api/v1/cart')
            ->assertOk()
            ->assertJsonPath('data.total_items', 0);

        // Idempotent replay with SAME key + SAME payload (even after cart is empty!) -> 200 & identical checkout
        $replay = $this->withHeaders([
            'X-Guest-Token' => $guestToken,
            'Idempotency-Key' => $idempotencyKey,
        ])->postJson('/api/v1/checkout', $checkoutPayload);

        $replay
            ->assertOk()
            ->assertJsonPath('data.idempotent_replay', true)
            ->assertJsonPath('data.checkout.code', $checkoutCode)
            ->assertJsonMissingPath('data.guest_access_token');

        $this->assertDatabaseCount('checkouts', 1);
        $this->assertDatabaseCount('orders', 2);

        // Same key with DIFFERENT payload -> 409 IDEMPOTENCY_CONFLICT
        $mutatedPayload = $checkoutPayload;
        $mutatedPayload['address']['postal_code'] = '40199';
        $this->withHeaders([
            'X-Guest-Token' => $guestToken,
            'Idempotency-Key' => $idempotencyKey,
        ])->postJson('/api/v1/checkout', $mutatedPayload)
            ->assertStatus(409)
            ->assertJsonPath('error_code', ApiErrorCode::IDEMPOTENCY_CONFLICT->value);

        // Lookup security: unauthorized caller gets 404 (cannot enumerate codes)
        $this->flushHeaders();
        $this->getJson("/api/v1/checkouts/{$checkoutCode}")
            ->assertStatus(404);
        $this->getJson("/api/v1/checkouts/{$checkoutCode}", ['X-Guest-Access-Token' => 'wrong-token'])
            ->assertStatus(404);

        // Lookup with valid X-Guest-Access-Token succeeds
        $this->getJson("/api/v1/checkouts/{$checkoutCode}", ['X-Guest-Access-Token' => $guestAccessToken])
            ->assertOk()
            ->assertJsonPath('data.code', $checkoutCode);

        // Cancel Store A's pending order via X-Guest-Access-Token -> releases BOTH barebone & linked RAM stock!
        $this->postJson("/api/v1/orders/{$orderACode}/cancel", ['reason' => 'Berubah pikiran'], [
            'X-Guest-Access-Token' => $guestAccessToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::CANCELLED->value);

        $this->assertDatabaseHas('inventories', ['variant_id' => $bareboneVariant->id, 'qty_on_hand' => 3, 'qty_reserved' => 0]);
        $this->assertDatabaseHas('inventories', ['variant_id' => $ramVariant->id, 'qty_on_hand' => 5, 'qty_reserved' => 0]);
        $this->assertDatabaseHas('inventories', ['variant_id' => $shirtVariant->id, 'qty_on_hand' => 10, 'qty_reserved' => 3]);
    }

    public function test_authenticated_checkout_validates_saved_address_ownership_pickup_policy_and_order_listing(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();
        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();
        $otherUser = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();

        $customerAddress = Address::query()->create([
            'user_id' => $customer->id,
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli Demo',
            'phone' => '6281234500001',
            'address_line' => 'Jl. Sudirman No. 1',
            'province' => 'DKI Jakarta',
            'city' => 'Jakarta Pusat',
            'district' => 'Tanah Abang',
            'postal_code' => '10220',
            'destination_code' => '151',
            'is_default' => true,
        ]);

        $otherAddress = Address::query()->create([
            'user_id' => $otherUser->id,
            'label' => 'Kantor Pemilik',
            'recipient_name' => 'Owner',
            'phone' => '6281234500002',
            'address_line' => 'Jl. Thamrin No. 2',
            'province' => 'DKI Jakarta',
            'city' => 'Jakarta Pusat',
            'district' => 'Menteng',
            'postal_code' => '10230',
            'destination_code' => '151',
            'is_default' => true,
        ]);

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Kaos Authenticated',
            'slug' => 'kaos-authenticated',
            'is_active' => true,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'store_id' => $store->id,
            'sku' => 'AUTH-KAOS-1',
            'is_default' => true,
            'price' => 150000,
            'weight_grams' => 300,
            'is_active' => true,
        ]);
        Inventory::query()->create(['variant_id' => $variant->id, 'qty_on_hand' => 5, 'qty_reserved' => 0]);

        $token = $customer->createToken('mobile-buyer')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'qty' => 2])
            ->assertStatus(201);

        // Pickup rejected when store has supports_pickup = false
        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'auth-pickup-denied'])
            ->postJson('/api/v1/checkout', [
                'fulfillment_type' => 'pickup',
                'customer' => [
                    'name' => 'Pembeli Demo',
                    'email' => $customer->email,
                    'phone' => '081234500001',
                ],
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['details' => ['fulfillment_type']]);

        // Using another user's saved address_id -> 422 (IDOR blocked)
        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'auth-idor-address'])
            ->postJson('/api/v1/checkout', [
                'fulfillment_type' => 'delivery',
                'address_id' => $otherAddress->id,
                'customer' => [
                    'phone' => '081234500001',
                ],
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['details' => ['address_id']]);

        // Valid checkout with own saved address_id
        $checkoutRes = $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'auth-valid-order-01'])
            ->postJson('/api/v1/checkout', [
                'fulfillment_type' => 'delivery',
                'address_id' => $customerAddress->id,
                'customer' => [
                    'phone' => '081234500001',
                ],
            ]);

        $checkoutRes
            ->assertStatus(201)
            ->assertJsonPath('data.checkout.grand_total', 300000)
            ->assertJsonPath('data.checkout.address_snapshot.address_line', 'Jl. Sudirman No. 1')
            ->assertJsonMissingPath('data.guest_access_token');

        $orderCode = (string) $checkoutRes->json('data.checkout.orders.0.code');
        $orderId = (int) $checkoutRes->json('data.checkout.orders.0.id');

        // Buyer sees order in GET /api/v1/orders
        $this->withToken($token)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', $orderCode);

        // Other user cannot view this order
        $this->app['auth']->forgetGuards();
        $otherToken = $otherUser->createToken('other')->plainTextToken;
        $this->withToken($otherToken)
            ->getJson("/api/v1/orders/{$orderCode}")
            ->assertStatus(404);

        // Once order transitions to PAID, buyer self-cancel is blocked with 409
        app(OrderLifecycleService::class)->transition($orderId, OrderStatus::PAID, 'system');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->postJson("/api/v1/orders/{$orderCode}/cancel")
            ->assertStatus(409)
            ->assertJsonPath('error_code', ApiErrorCode::INVALID_STATE_TRANSITION->value);

        $this->assertSame(OrderStatus::PAID, Order::query()->findOrFail($orderId)->status);
    }

    public function test_release_expired_reservations_command_supports_sync_and_queued_execution(): void
    {
        Queue::fake([ReleaseExpiredReservationsJob::class]);

        $this->artisan('commerce:release-expired-reservations', ['--queue' => true, '--batch' => 25])
            ->assertSuccessful();

        Queue::assertPushed(
            ReleaseExpiredReservationsJob::class,
            static fn (ReleaseExpiredReservationsJob $job): bool => $job->batchSize === 25,
        );

        $this->artisan('commerce:release-expired-reservations')
            ->expectsOutput('Released 0 expired pending order(s).')
            ->assertSuccessful();
    }
}
