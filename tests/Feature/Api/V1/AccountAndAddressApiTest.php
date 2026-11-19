<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApiErrorCode;
use App\Enums\OrderStatus;
use App\Models\Address;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderLifecycleService;
use Database\Seeders\CatalogTaxonomySeeder;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountAndAddressApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_update_profile_and_password_with_validation(): void
    {
        $user = User::factory()->create([
            'password' => 'OldPassword123!',
        ]);
        $token = $user->createToken('web')->plainTextToken;

        $this->putJson('/api/v1/me', [
            'name' => 'Rina Kartika',
            'phone' => '081234567899',
        ], [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Rina Kartika')
            ->assertJsonPath('data.phone', '6281234567899');

        // Wrong current password rejected
        $this->putJson('/api/v1/me/password', [
            'current_password' => 'WrongPassword!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ], [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);

        // Correct password updates hash cleanly
        $this->putJson('/api/v1/me/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ], [
            'Authorization' => 'Bearer '.$token,
        ])->assertOk();

        $this->assertTrue(Hash::check('NewPassword123!', (string) $user->fresh()->password));
    }

    public function test_customer_address_book_crud_default_rotation_and_owner_isolation(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $ownerToken = $owner->createToken('owner')->plainTextToken;
        $otherToken = $otherUser->createToken('other')->plainTextToken;

        // First address automatically becomes default
        $first = $this->postJson('/api/v1/me/addresses', [
            'label' => 'Rumah',
            'recipient_name' => 'Rina Kartika',
            'phone' => '081299990001',
            'address_line' => 'Jl. Merdeka No. 12',
            'province' => 'Jawa Barat',
            'city' => 'Kota Bandung',
            'district' => 'Coblong',
            'postal_code' => '40132',
            'destination_code' => '327302',
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ]);

        $first
            ->assertStatus(201)
            ->assertJsonPath('data.is_default', true)
            ->assertJsonPath('data.phone', '6281299990001')
            ->assertJsonPath('data.destination_code', '327302');

        $firstId = (int) $first->json('data.id');

        // Adding second address with is_default=true demotes first address cleanly
        $second = $this->postJson('/api/v1/me/addresses', [
            'label' => 'Kantor',
            'recipient_name' => 'Rina Kartika',
            'phone' => '081299990002',
            'address_line' => 'Jl. Sudirman Kav. 5',
            'province' => 'DKI Jakarta',
            'city' => 'Jakarta Selatan',
            'district' => 'Kebayoran Lama',
            'postal_code' => '12210',
            'destination_code' => '317405',
            'is_default' => true,
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])->assertStatus(201);

        $secondId = (int) $second->json('data.id');
        $this->assertFalse((bool) Address::query()->findOrFail($firstId)->is_default);
        $this->assertTrue((bool) Address::query()->findOrFail($secondId)->is_default);

        // Other user cannot view/update/delete owner's address (404)
        $this->app['auth']->forgetGuards();
        $this->patchJson("/api/v1/me/addresses/{$secondId}", ['label' => 'Hijack'], [
            'Authorization' => 'Bearer '.$otherToken,
        ])->assertStatus(404);

        $this->deleteJson("/api/v1/me/addresses/{$secondId}", [], [
            'Authorization' => 'Bearer '.$otherToken,
        ])->assertStatus(404);

        // Owner updates first address & promotes it via default endpoint, then deletes it -> remaining becomes default
        $this->app['auth']->forgetGuards();
        $this->patchJson("/api/v1/me/addresses/{$firstId}", [
            'label' => 'Rumah Utama',
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.label', 'Rumah Utama');

        $this->postJson("/api/v1/me/addresses/{$firstId}/default", [], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->deleteJson("/api/v1/me/addresses/{$firstId}", [], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])->assertOk();

        $this->assertTrue((bool) Address::query()->findOrFail($secondId)->is_default);
    }

    public function test_customer_orders_listing_exposes_checkout_code_and_allows_confirming_shipped_delivery(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();
        $customerToken = $customer->createToken('cust')->plainTextToken;

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Kaos Uji Customer Portal',
            'slug' => 'kaos-uji-customer-portal',
            'is_active' => true,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'store_id' => $store->id,
            'sku' => 'KUCP-01',
            'is_default' => true,
            'price' => 110000,
            'weight_grams' => 250,
            'is_active' => true,
        ]);

        Inventory::query()->create([
            'variant_id' => $variant->id,
            'qty_on_hand' => 10,
            'qty_reserved' => 0,
        ]);

        app(CartService::class)->addItem($customer, null, $variant->id, 1);

        $result = app(CheckoutService::class)->checkout(
            user: $customer,
            guestTokenHash: null,
            idempotencyKey: 'cust-portal-chk-001',
            payload: [
                'fulfillment_type' => 'delivery',
                'customer' => [
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'phone' => '6281234567890',
                ],
                'address' => [
                    'recipient_name' => $customer->name,
                    'phone' => '6281234567890',
                    'address_line' => 'Jl. Braga No. 1',
                    'province' => 'Jawa Barat',
                    'city' => 'Kota Bandung',
                    'district' => 'Sumur Bandung',
                    'postal_code' => '40111',
                    'destination_code' => '327301',
                ],
            ],
        );

        $order = $result->checkout->orders->firstOrFail();

        $this->getJson('/api/v1/orders?status=pending', [
            'Authorization' => 'Bearer '.$customerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.0.code', $order->code)
            ->assertJsonPath('data.0.checkout_code', $result->checkout->code);

        // Cannot confirm completion while still PENDING -> 409
        $this->postJson("/api/v1/orders/{$order->code}/complete", [], [
            'Authorization' => 'Bearer '.$customerToken,
        ])->assertStatus(409);

        // Move through PAID -> PACKED -> SHIPPED
        $lifecycle = app(OrderLifecycleService::class);
        $lifecycle->transition($order->id, OrderStatus::PAID, 'system', note: 'Lunas');
        $lifecycle->transition($order->id, OrderStatus::PACKED, 'store_admin', note: 'Dikemas');
        $lifecycle->transition($order->id, OrderStatus::SHIPPED, 'store_admin', note: 'Dikirim');

        // Customer confirms delivery -> COMPLETED
        $this->postJson("/api/v1/orders/{$order->code}/complete", [], [
            'Authorization' => 'Bearer '.$customerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::COMPLETED->value);

        $this->assertSame(OrderStatus::COMPLETED, $order->fresh()->status);
    }
}
