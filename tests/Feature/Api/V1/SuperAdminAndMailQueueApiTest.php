<?php

namespace Tests\Feature\Api\V1;

use App\Enums\OrderStatus;
use App\Enums\StoreRole;
use App\Enums\StoreStatus;
use App\Mail\OrderCreatedMail;
use App\Mail\OrderPaidMail;
use App\Mail\OrderShippedMail;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Support\GuestToken;
use Database\Seeders\CatalogTaxonomySeeder;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SuperAdminAndMailQueueApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_manage_stores_and_suspend_users(): void
    {
        $this->seed([StoreAndUserSeeder::class]);

        $superAdmin = User::query()->where('email', 'superadmin@icl-commerce.local')->firstOrFail();
        $storeOwner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();

        $superToken = $superAdmin->createToken('super')->plainTextToken;
        $ownerToken = $storeOwner->createToken('owner')->plainTextToken;

        // Non-super-admin rejected (403)
        $this->getJson('/api/v1/admin/stores', [
            'Authorization' => 'Bearer '.$ownerToken,
        ])->assertStatus(403);

        // Super admin lists & creates new store assigning existing user as owner
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/admin/stores', [
            'Authorization' => 'Bearer '.$superToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'toko-utama');

        $createdStore = $this->postJson('/api/v1/admin/stores', [
            'name' => 'Cabang Jakarta Barat',
            'slug' => 'cabang-jakbar',
            'origin_destination_code' => '317305',
            'supports_pickup' => true,
            'owner_email' => $customer->email,
        ], [
            'Authorization' => 'Bearer '.$superToken,
        ]);

        $createdStore
            ->assertStatus(201)
            ->assertJsonPath('data.slug', 'cabang-jakbar')
            ->assertJsonPath('data.supports_pickup', true)
            ->assertJsonPath('data.owners.0.email', $customer->email);

        $newStoreId = (int) $createdStore->json('data.id');
        $this->assertTrue(
            StoreMember::query()
                ->where('store_id', $newStoreId)
                ->where('user_id', $customer->id)
                ->where('role', StoreRole::OWNER->value)
                ->exists(),
        );

        // Update store status to suspended
        $this->patchJson("/api/v1/admin/stores/{$newStoreId}", [
            'status' => StoreStatus::SUSPENDED->value,
        ], [
            'Authorization' => 'Bearer '.$superToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended');

        // Super admin filters users & suspends customer (revokes tokens + blocks login)
        $customerToken = $customer->createToken('cust-active')->plainTextToken;

        $this->getJson('/api/v1/admin/users?role=super_admin', [
            'Authorization' => 'Bearer '.$superToken,
        ])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', $superAdmin->email);

        $this->patchJson("/api/v1/admin/users/{$customer->id}", [
            'is_active' => false,
        ], [
            'Authorization' => 'Bearer '.$superToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // Super admin cannot deactivate self (422)
        $this->patchJson("/api/v1/admin/users/{$superAdmin->id}", [
            'is_active' => false,
        ], [
            'Authorization' => 'Bearer '.$superToken,
        ])->assertStatus(422);

        // Suspended customer has tokens wiped and cannot login
        $this->assertSame(0, $customer->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', [
            'Authorization' => 'Bearer '.$customerToken,
        ])->assertStatus(401);

        $this->postJson('/api/v1/auth/login', [
            'email' => $customer->email,
            'password' => 'password',
        ])->assertStatus(422);
    }

    public function test_order_created_paid_and_shipped_emails_are_queued_with_expected_content(): void
    {
        Mail::fake();
        Storage::fake('local');

        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $ownerToken = $owner->createToken('owner-mail')->plainTextToken;

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Produk Email Notifikasi',
            'slug' => 'produk-email-notifikasi',
            'is_active' => true,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'store_id' => $store->id,
            'sku' => 'MAIL-SKU-01',
            'is_default' => true,
            'price' => 150000,
            'weight_grams' => 300,
            'is_active' => true,
        ]);
        Inventory::query()->create([
            'variant_id' => $variant->id,
            'qty_on_hand' => 10,
            'qty_reserved' => 0,
        ]);

        // 1. Checkout triggers OrderCreatedMail (ShouldQueue)
        $guestToken = GuestToken::generate();
        $guestHash = GuestToken::hash($guestToken);
        app(CartService::class)->addItem(null, $guestHash, $variant->id, 1);

        $result = app(CheckoutService::class)->checkout(
            user: null,
            guestTokenHash: $guestHash,
            idempotencyKey: 'mail-flow-chk-001',
            payload: [
                'fulfillment_type' => 'delivery',
                'customer' => [
                    'name' => 'Dewi Lestari',
                    'email' => 'dewi@example.com',
                    'phone' => '6281234567890',
                ],
                'address' => [
                    'recipient_name' => 'Dewi Lestari',
                    'phone' => '6281234567890',
                    'address_line' => 'Jl. Riau No. 10',
                    'province' => 'Jawa Barat',
                    'city' => 'Kota Bandung',
                    'district' => 'Bandung Wetan',
                    'postal_code' => '40115',
                    'destination_code' => '327309',
                ],
            ],
        );

        $checkout = $result->checkout;
        $order = $checkout->orders->firstOrFail();
        $accessToken = (string) $result->guestAccessToken;

        Mail::assertQueued(OrderCreatedMail::class, static fn (OrderCreatedMail $mail): bool => $mail->hasTo('dewi@example.com')
            && $mail->checkout->is($checkout));

        $createdMail = new OrderCreatedMail($checkout);
        $createdMail->assertSeeInHtml($checkout->code);
        $createdMail->assertSeeInHtml($order->code);

        // 2. Upload manual proof + Admin approve -> triggers OrderPaidMail
        $this->post("/api/v1/checkouts/{$checkout->code}/payments/manual/proof", [
            'proof' => UploadedFile::fake()->image('bukti.png', 200, 200),
            'bank_name' => 'BCA',
            'sender_name' => 'Dewi Lestari',
        ], [
            'Accept' => 'application/json',
            'X-Guest-Access-Token' => $accessToken,
        ])->assertOk();

        $payment = Payment::query()->where('checkout_id', $checkout->id)->latest('id')->firstOrFail();

        $this->postJson("/api/v1/stores/{$store->slug}/admin/payments/{$payment->id}/verify", [
            'decision' => 'approve',
            'note' => 'Mutasi cocok',
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])->assertOk();

        Mail::assertQueued(OrderPaidMail::class, static fn (OrderPaidMail $mail): bool => $mail->hasTo('dewi@example.com')
            && $mail->order->is($order));

        $paidMail = new OrderPaidMail($order->fresh());
        $paidMail->assertSeeInHtml($order->code);

        // 3. Pack + Ship -> triggers OrderShippedMail with tracking number
        $this->postJson("/api/v1/stores/{$store->slug}/admin/orders/{$order->id}/pack", [], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])->assertOk();

        $this->postJson("/api/v1/stores/{$store->slug}/admin/orders/{$order->id}/ship", [
            'courier' => 'jne',
            'service' => 'REG',
            'tracking_number' => 'JNE555666777',
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::SHIPPED->value);

        Mail::assertQueued(OrderShippedMail::class, static fn (OrderShippedMail $mail): bool => $mail->hasTo('dewi@example.com')
            && $mail->order->is($order));

        $shippedMail = new OrderShippedMail($order->fresh(['shipment', 'store', 'checkout']));
        $shippedMail->assertSeeInHtml('JNE555666777');
    }
}
