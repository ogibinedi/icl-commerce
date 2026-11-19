<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApiErrorCode;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Mail\OrderCreatedMail;
use App\Mail\OrderPaidMail;
use App\Mail\OrderShippedMail;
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
use Database\Seeders\CatalogTaxonomySeeder;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MobileClientEndToEndTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_API_CO_ID_KEY = 'mobile-e2e-api-co-id-key-123';

    private const TEST_MIDTRANS_SERVER_KEY = 'SB-Mid-server-mobile-e2e-999';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.shipping.driver' => 'api_co_id',
            'services.api_co_id.api_key' => self::TEST_API_CO_ID_KEY,
            'services.api_co_id.base_url' => 'https://use.api.co.id',
            'services.api_co_id.weight_unit' => 'kg',
            'services.midtrans.is_production' => false,
            'services.midtrans.server_key' => self::TEST_MIDTRANS_SERVER_KEY,
            'services.midtrans.client_key' => 'SB-Mid-client-mobile-e2e',
        ]);
    }

    public function test_mobile_bearer_token_full_checkout_payment_fulfillment_and_tracking_lifecycle(): void
    {
        Mail::fake();
        Http::preventStrayRequests();
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        [$store, $mainVariant, $addonOption] = $this->createStoreAndCatalog();
        $otherUser = User::factory()->create();
        $otherAddress = Address::query()->create([
            'user_id' => $otherUser->id,
            'label' => 'Alamat Orang Lain',
            'recipient_name' => 'Orang Lain',
            'phone' => '6281111111111',
            'address_line' => 'Jl. Rahasia No. 99',
            'province' => 'DKI Jakarta',
            'city' => 'Jakarta Selatan',
            'district' => 'Setiabudi',
            'postal_code' => '12910',
            'destination_code' => '317405',
            'is_default' => true,
        ]);

        Http::fake([
            'https://use.api.co.id/courier/v1/locations/provinces' => Http::response([
                'is_success' => true,
                'message' => 'OK',
                'data' => [
                    ['code' => '32', 'name' => 'Jawa Barat'],
                ],
            ], 200),
            'https://use.api.co.id/courier/v1/locations/cities*' => Http::response([
                'is_success' => true,
                'message' => 'OK',
                'data' => [
                    ['code' => '3273', 'name' => 'Kota Bandung'],
                ],
            ], 200),
            'https://use.api.co.id/courier/v1/locations/districts*' => Http::response([
                'is_success' => true,
                'message' => 'OK',
                'data' => [
                    ['code' => '327325', 'name' => 'Coblong'],
                ],
            ], 200),
            'https://use.api.co.id/courier/v2/rates*' => Http::response([
                'is_success' => true,
                'message' => 'OK',
                'data' => [
                    'quote_id' => 'qt_mobile_001',
                    'rates' => [
                        [
                            'courier_code' => 'ninja',
                            'courier_name' => 'Ninja Express',
                            'service_code' => 'STANDARD',
                            'service_name' => 'Standard Delivery',
                            'etd' => '2-3 hari',
                            'price' => 18000,
                            'handling_fee' => 1000,
                            'total_price' => 19000,
                        ],
                    ],
                ],
            ], 200),
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-mobile-token-001',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/mobile-001',
            ], 201),
            'https://use.api.co.id/courier/v1/orders/track/*' => Http::response([
                'is_success' => true,
                'message' => 'OK',
                'data' => [
                    'resi' => 'NJV99887766',
                    'status' => 'delivered',
                    'courier_code' => 'ninja',
                    'history' => [
                        [
                            'status' => 'shipping',
                            'message' => 'Paket sedang dalam perjalanan',
                            'occurred_at' => '2026-11-19T10:00:00+07:00',
                            'location' => 'BANDUNG',
                        ],
                        [
                            'status' => 'delivered',
                            'message' => 'Paket diterima oleh Nadya',
                            'occurred_at' => '2026-11-19T14:30:00+07:00',
                            'location' => 'COBLONG, BANDUNG',
                        ],
                    ],
                ],
            ], 200),
        ]);

        // 0. Web storefront carries security headers without HSTS on HTTP
        $webRes = $this->get('/');
        $webRes->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeader('X-Permitted-Cross-Domain-Policies', 'none')
            ->assertHeaderMissing('Strict-Transport-Security');

        // 1. Mobile client registers with device_name and receives Bearer token (icl_ prefix)
        $registerRes = $this->postJson('/api/v1/auth/register', [
            'name' => 'Nadya Mobile',
            'email' => 'nadya.mobile@example.com',
            'phone' => '081234560001',
            'password' => 'MobileSecret123!',
            'password_confirmation' => 'MobileSecret123!',
            'device_name' => 'android-pixel-9',
        ]);

        $registerRes
            ->assertStatus(201)
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertJsonPath('data.auth_mode', 'token')
            ->assertJsonPath('data.token_type', 'Bearer');

        $customerToken = (string) $registerRes->json('data.token');
        $this->assertStringContainsString('|icl_', $customerToken);

        $authHeaders = ['Authorization' => 'Bearer '.$customerToken];

        // 2. Customer browses catalog and adds item + modular addon to cart using Bearer token only
        $this->getJson('/api/v1/products')->assertOk();

        $this->postJson('/api/v1/cart/items', [
            'variant_id' => $mainVariant->id,
            'qty' => 1,
            'addon_option_ids' => [$addonOption->id],
        ], $authHeaders)
            ->assertStatus(201)
            ->assertJsonPath('data.total_qty', 1)
            ->assertJsonPath('data.subtotal', 650000);

        // 3. Mobile cascading location lookup & shipping quote calculation
        $this->getJson('/api/v1/shipping/locations/provinces')->assertOk();
        $this->getJson('/api/v1/shipping/locations/cities?province_code=32')->assertOk();
        $this->getJson('/api/v1/shipping/locations/districts?city_code=3273')->assertOk();

        $this->postJson('/api/v1/shipping/rates', [
            'destination_code' => '327325',
        ], $authHeaders)
            ->assertOk()
            ->assertJsonPath('data.stores.0.options.0.courier', 'ninja')
            ->assertJsonPath('data.stores.0.options.0.cost', 19000);

        // 4. Customer saves delivery address in address book
        $addressRes = $this->postJson('/api/v1/me/addresses', [
            'label' => 'Kosan Coblong',
            'recipient_name' => 'Nadya Mobile',
            'phone' => '081234560001',
            'address_line' => 'Jl. Ganesha No. 10',
            'province' => 'Jawa Barat',
            'city' => 'Kota Bandung',
            'district' => 'Coblong',
            'postal_code' => '40132',
            'destination_code' => '327325',
        ], $authHeaders)->assertStatus(201);

        $addressId = (int) $addressRes->json('data.id');

        // Ownership isolation: cannot check out using another user's address_id
        $this->postJson('/api/v1/checkout', [
            'fulfillment_type' => 'delivery',
            'address_id' => $otherAddress->id,
            'shipping_selections' => [
                $store->id => ['courier' => 'ninja', 'service' => 'STANDARD'],
            ],
        ], array_merge($authHeaders, ['Idempotency-Key' => 'mobile-e2e-idor-check']))
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);

        // 5. Customer performs atomic checkout using own address_id
        $checkoutRes = $this->postJson('/api/v1/checkout', [
            'fulfillment_type' => 'delivery',
            'address_id' => $addressId,
            'shipping_selections' => [
                $store->id => ['courier' => 'ninja', 'service' => 'STANDARD'],
            ],
        ], array_merge($authHeaders, ['Idempotency-Key' => 'mobile-e2e-chk-001']));

        $checkoutRes
            ->assertStatus(201)
            ->assertJsonPath('data.checkout.orders.0.subtotal', 650000)
            ->assertJsonPath('data.checkout.orders.0.shipping_cost', 19000)
            ->assertJsonPath('data.checkout.orders.0.total', 669000)
            ->assertJsonPath('data.checkout.grand_total', 669000);

        $checkoutCode = (string) $checkoutRes->json('data.checkout.code');
        $orderId = (int) $checkoutRes->json('data.checkout.orders.0.id');
        $orderCode = (string) $checkoutRes->json('data.checkout.orders.0.code');

        Mail::assertQueued(OrderCreatedMail::class);

        // 6. Customer initiates Midtrans Snap payment, then gateway sends signed settlement webhook
        $paymentRes = $this->postJson("/api/v1/checkouts/{$checkoutCode}/payments/midtrans", [], $authHeaders)
            ->assertOk()
            ->assertJsonPath('data.payment.snap_token', 'snap-mobile-token-001');

        $externalOrderId = (string) $paymentRes->json('data.payment.external_order_id');
        $signature = hash('sha512', $externalOrderId.'200'.'669000.00'.self::TEST_MIDTRANS_SERVER_KEY);

        $this->postJson('/api/v1/webhooks/midtrans', [
            'order_id' => $externalOrderId,
            'status_code' => '200',
            'gross_amount' => '669000.00',
            'signature_key' => $signature,
            'transaction_id' => 'txn-mobile-e2e-001',
            'transaction_status' => 'settlement',
            'payment_type' => 'qris',
            'fraud_status' => 'accept',
        ])
            ->assertOk()
            ->assertJsonPath('data.payment_status', PaymentStatus::PAID->value);

        Mail::assertQueued(OrderPaidMail::class);

        // 7. Store owner logs in via mobile token, packs, and ships order
        $this->app['auth']->forgetGuards();
        $ownerLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@icl-commerce.local',
            'password' => 'password',
            'device_name' => 'ios-store-app',
        ])->assertOk();

        $ownerToken = (string) $ownerLogin->json('data.token');
        $ownerHeaders = ['Authorization' => 'Bearer '.$ownerToken];

        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/stores/{$store->slug}/admin/orders/{$orderId}/pack", [
            'note' => 'QC selesai.',
        ], $ownerHeaders)
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::PACKED->value);

        $this->postJson("/api/v1/stores/{$store->slug}/admin/orders/{$orderId}/ship", [
            'courier' => 'ninja',
            'service' => 'STANDARD',
            'tracking_number' => 'NJV99887766',
        ], $ownerHeaders)
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::SHIPPED->value);

        Mail::assertQueued(OrderShippedMail::class);

        // 8. Customer polls live waybill tracking & confirms order completion
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/orders/{$orderCode}/tracking", $authHeaders)
            ->assertOk()
            ->assertJsonPath('data.tracking.delivered', true)
            ->assertJsonPath('data.shipment.status', 'delivered');

        $this->postJson("/api/v1/orders/{$orderCode}/complete", [], $authHeaders)
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::COMPLETED->value);

        $this->assertSame(OrderStatus::COMPLETED, Order::query()->findOrFail($orderId)->status);

        // 9. Customer logs out & token is revoked permanently
        $this->postJson('/api/v1/auth/logout', [], $authHeaders)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', $authHeaders)->assertStatus(401);
    }

    public function test_security_hardening_blocks_deactivated_users_on_guest_token_routes_and_revokes_other_tokens_on_password_change(): void
    {
        $user = User::factory()->create([
            'password' => 'InitialPass123!',
            'is_active' => true,
        ]);

        $primaryToken = $user->createToken('primary-device')->plainTextToken;
        $stolenOldToken = $user->createToken('old-device')->plainTextToken;

        // HTTPS requests receive Strict-Transport-Security
        $this->getJson('https://localhost/api/v1/health')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        // Updating password keeps current token active while revoking other device tokens
        $this->putJson('/api/v1/me/password', [
            'current_password' => 'InitialPass123!',
            'password' => 'RotatedPass123!',
            'password_confirmation' => 'RotatedPass123!',
        ], [
            'Authorization' => 'Bearer '.$primaryToken,
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', [
            'Authorization' => 'Bearer '.$primaryToken,
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', [
            'Authorization' => 'Bearer '.$stolenOldToken,
        ])->assertStatus(401);

        // Deactivated user with an existing active token/session is blocked even on guest.token:* routes
        $user->forceFill(['is_active' => false])->save();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/cart', [
            'Authorization' => 'Bearer '.$primaryToken,
        ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', ApiErrorCode::FORBIDDEN->value);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/orders/ORD-NONEXISTENT', [
            'Authorization' => 'Bearer '.$primaryToken,
        ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', ApiErrorCode::FORBIDDEN->value);

        // Tampered Midtrans signature returns 403
        $this->postJson('/api/v1/webhooks/midtrans', [
            'order_id' => 'CHK-FAKE-01',
            'status_code' => '200',
            'gross_amount' => '100000.00',
            'signature_key' => 'invalid-signature',
            'transaction_id' => 'txn-invalid',
            'transaction_status' => 'settlement',
        ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', ApiErrorCode::FORBIDDEN->value);
    }

    /**
     * @return array{0: Store, 1: ProductVariant, 2: ProductAddonOption}
     */
    private function createStoreAndCatalog(): array
    {
        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $store->update(['origin_destination_code' => '317405']);
        $category = Category::query()->where('slug', 'laptop-komputer')->firstOrFail();

        $mainProduct = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Laptop Mobile Test 14',
            'slug' => 'laptop-mobile-test-14',
            'is_active' => true,
        ]);

        $mainVariant = ProductVariant::query()->create([
            'product_id' => $mainProduct->id,
            'store_id' => $store->id,
            'sku' => 'LMT14-BASE-01',
            'is_default' => true,
            'price' => 500000,
            'weight_grams' => 1000,
            'is_active' => true,
        ]);

        Inventory::query()->create([
            'variant_id' => $mainVariant->id,
            'qty_on_hand' => 10,
            'qty_reserved' => 0,
        ]);

        $addonProduct = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Tas Laptop Mobile Test',
            'slug' => 'tas-laptop-mobile-test',
            'is_active' => true,
        ]);

        $addonVariant = ProductVariant::query()->create([
            'product_id' => $addonProduct->id,
            'store_id' => $store->id,
            'sku' => 'TLMT-01',
            'is_default' => true,
            'price' => 150000,
            'weight_grams' => 250,
            'is_active' => true,
        ]);

        Inventory::query()->create([
            'variant_id' => $addonVariant->id,
            'qty_on_hand' => 10,
            'qty_reserved' => 0,
        ]);

        $addonGroup = ProductAddonGroup::query()->create([
            'product_id' => $mainProduct->id,
            'name' => 'Proteksi Tambahan',
            'selection_mode' => 'multiple',
            'is_required' => false,
            'sort_order' => 1,
        ]);

        $addonOption = ProductAddonOption::query()->create([
            'addon_group_id' => $addonGroup->id,
            'linked_variant_id' => $addonVariant->id,
            'label' => 'Tas Laptop 14 Inch',
            'condition_label' => 'Baru',
            'price' => 150000,
            'weight_grams' => 250,
            'is_default' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        return [$store, $mainVariant, $addonOption];
    }
}
