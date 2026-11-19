<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApiErrorCode;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\StoreRole;
use App\Enums\StoreStatus;
use App\Models\Category;
use App\Models\Checkout;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderLifecycleService;
use App\Support\GuestToken;
use Database\Seeders\CatalogTaxonomySeeder;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreAdminOperationsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_member_management_enforces_owner_rbac_last_owner_guard_and_tenant_isolation(): void
    {
        $this->seed([StoreAndUserSeeder::class]);

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $staff = User::factory()->create(['email' => 'staf@icl-commerce.local']);
        $candidate = User::factory()->create(['email' => 'kandidat@icl-commerce.local']);

        $staffMembership = StoreMember::query()->create([
            'store_id' => $store->id,
            'user_id' => $staff->id,
            'role' => StoreRole::STAFF,
            'is_active' => true,
        ]);

        $ownerToken = $owner->createToken('owner')->plainTextToken;
        $staffToken = $staff->createToken('staff')->plainTextToken;

        // Staff cannot list or modify store members (403)
        $this->getJson("/api/v1/stores/{$store->slug}/admin/members", [
            'Authorization' => 'Bearer '.$staffToken,
        ])->assertStatus(403);

        // Owner lists members (3 seeded roles + 1 created above = 4)
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/stores/{$store->slug}/admin/members", [
            'Authorization' => 'Bearer '.$ownerToken,
        ])
            ->assertOk()
            ->assertJsonCount(4, 'data');

        // Unregistered user email rejected cleanly (422)
        $this->postJson("/api/v1/stores/{$store->slug}/admin/members", [
            'email' => 'belum-ada@example.com',
            'role' => 'staff',
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);

        // Owner invites registered candidate as admin, then toggles role & status
        $added = $this->postJson("/api/v1/stores/{$store->slug}/admin/members", [
            'email' => $candidate->email,
            'role' => 'admin',
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ]);

        $added
            ->assertOk()
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.user.email', $candidate->email);

        $candidateMemberId = (int) $added->json('data.id');

        $this->patchJson("/api/v1/stores/{$store->slug}/admin/members/{$candidateMemberId}", [
            'role' => 'staff',
            'is_active' => false,
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.role', 'staff')
            ->assertJsonPath('data.is_active', false);

        // Owner cannot demote the sole active owner (422)
        $ownerMembership = StoreMember::query()
            ->where('store_id', $store->id)
            ->where('user_id', $owner->id)
            ->firstOrFail();

        $this->patchJson("/api/v1/stores/{$store->slug}/admin/members/{$ownerMembership->id}", [
            'role' => 'admin',
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])->assertStatus(422);

        // Owner cannot deactivate themselves (422)
        $this->patchJson("/api/v1/stores/{$store->slug}/admin/members/{$ownerMembership->id}", [
            'is_active' => false,
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])->assertStatus(422);

        // Cross-store tenant isolation: owner of another store gets 404 targeting this store's member ID
        $this->app['auth']->forgetGuards();
        $otherStore = Store::query()->create([
            'name' => 'Cabang Surabaya',
            'slug' => 'cabang-surabaya',
            'status' => StoreStatus::ACTIVE,
            'origin_destination_code' => '357809',
            'supports_pickup' => false,
            'is_default' => false,
        ]);
        $otherOwner = User::factory()->create();
        StoreMember::query()->create([
            'store_id' => $otherStore->id,
            'user_id' => $otherOwner->id,
            'role' => StoreRole::OWNER,
            'is_active' => true,
        ]);
        $otherToken = $otherOwner->createToken('other-owner')->plainTextToken;

        $this->patchJson("/api/v1/stores/{$otherStore->slug}/admin/members/{$staffMembership->id}", [
            'is_active' => false,
        ], [
            'Authorization' => 'Bearer '.$otherToken,
        ])->assertStatus(404);
    }

    public function test_store_admin_order_detail_search_and_refund_restock_flows(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $staff = User::factory()->create();
        StoreMember::query()->create([
            'store_id' => $store->id,
            'user_id' => $staff->id,
            'role' => StoreRole::STAFF,
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Produk Retur Uji',
            'slug' => 'produk-retur-uji',
            'is_active' => true,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'store_id' => $store->id,
            'sku' => 'RET-SKU-01',
            'is_default' => true,
            'price' => 200000,
            'weight_grams' => 400,
            'is_active' => true,
        ]);
        $inventory = Inventory::query()->create([
            'variant_id' => $variant->id,
            'qty_on_hand' => 10,
            'qty_reserved' => 0,
        ]);

        // Create Paid order #1 (not shipped yet -> refund releases reserved stock)
        $orderOne = $this->createOrderForVariant($variant->id, 2, 'refund-chk-1', 'Sari Puspita');
        Payment::query()->create([
            'checkout_id' => $orderOne->checkout_id,
            'external_order_id' => $orderOne->checkout->code.'-P1',
            'provider' => PaymentProvider::MANUAL_TRANSFER,
            'method' => 'bank_transfer',
            'status' => PaymentStatus::PAID,
            'gross_amount' => $orderOne->total,
        ]);

        $lifecycle = app(OrderLifecycleService::class);
        $lifecycle->transition($orderOne->id, OrderStatus::PAID, 'system', note: 'Paid');

        $staffToken = $staff->createToken('staff')->plainTextToken;
        $ownerToken = $owner->createToken('owner')->plainTextToken;

        // Staff can search and view order details
        $this->getJson("/api/v1/stores/{$store->slug}/admin/orders?q=".urlencode('Sari Puspita'), [
            'Authorization' => 'Bearer '.$staffToken,
        ])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', $orderOne->code);

        $this->getJson("/api/v1/stores/{$store->slug}/admin/orders/{$orderOne->id}", [
            'Authorization' => 'Bearer '.$staffToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.code', $orderOne->code)
            ->assertJsonPath('data.customer.name', 'Sari Puspita');

        // Staff CANNOT process refunds (403)
        $this->postJson("/api/v1/stores/{$store->slug}/admin/orders/{$orderOne->id}/refund", [
            'reason' => 'Staf mencoba refund',
        ], [
            'Authorization' => 'Bearer '.$staffToken,
        ])->assertStatus(403);

        // Owner refunds order #1 (PAID -> REFUNDED): releases 2 reserved stock, marks payment refunded
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/stores/{$store->slug}/admin/orders/{$orderOne->id}/refund", [
            'reason' => 'Pembeli mengajukan pembatalan sebelum dikemas.',
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::REFUNDED->value);

        $inventory->refresh();
        $this->assertSame(10, $inventory->qty_on_hand);
        $this->assertSame(0, $inventory->qty_reserved);
        $this->assertSame(
            PaymentStatus::REFUNDED,
            Payment::query()->where('checkout_id', $orderOne->checkout_id)->firstOrFail()->status,
        );

        // Create Shipped order #2 (PACKED -> SHIPPED deducts 3 stock to 7, then SHIPPED -> REFUNDED with restock=true restores to 10!)
        $orderTwo = $this->createOrderForVariant($variant->id, 3, 'refund-chk-2', 'Bima Putra');
        $lifecycle->transition($orderTwo->id, OrderStatus::PAID, 'system', note: 'Paid');
        $lifecycle->transition($orderTwo->id, OrderStatus::PACKED, 'store_admin', note: 'Packed');
        $lifecycle->transition($orderTwo->id, OrderStatus::SHIPPED, 'store_admin', note: 'Shipped');

        $this->assertSame(7, $inventory->fresh()->qty_on_hand);

        $this->postJson("/api/v1/stores/{$store->slug}/admin/orders/{$orderTwo->id}/refund", [
            'reason' => 'Paket retur kembali dalam kondisi segel utuh.',
            'restock_items' => true,
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::REFUNDED->value);

        $inventory->refresh();
        $this->assertSame(10, $inventory->qty_on_hand);
        $this->assertSame(0, $inventory->qty_reserved);
        $this->assertDatabaseHas('stock_movements', [
            'variant_id' => $variant->id,
            'order_id' => $orderTwo->id,
            'reason' => 'order_returned_restock',
            'delta_on_hand' => 3,
        ]);
    }

    private function createOrderForVariant(int $variantId, int $qty, string $idemKey, string $customerName): Order
    {
        $guestHash = GuestToken::hash(GuestToken::generate());
        app(CartService::class)->addItem(null, $guestHash, $variantId, $qty);

        $result = app(CheckoutService::class)->checkout(
            user: null,
            guestTokenHash: $guestHash,
            idempotencyKey: $idemKey,
            payload: [
                'fulfillment_type' => 'delivery',
                'customer' => [
                    'name' => $customerName,
                    'email' => strtolower(str_replace(' ', '.', $customerName)).'@example.com',
                    'phone' => '6281234567890',
                ],
                'address' => [
                    'recipient_name' => $customerName,
                    'phone' => '6281234567890',
                    'address_line' => 'Jl. Asia Afrika No. 9',
                    'province' => 'Jawa Barat',
                    'city' => 'Kota Bandung',
                    'district' => 'Sumur Bandung',
                    'postal_code' => '40111',
                    'destination_code' => '327301',
                ],
            ],
        );

        /** @var Checkout $checkout */
        $checkout = $result->checkout;

        return $checkout->orders->firstOrFail();
    }
}
