<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApiErrorCode;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\StoreRole;
use App\Enums\StoreStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\ShippingQuoteChangedException;
use App\Mail\OrderPaidMail;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Checkout;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\Contracts\PaymentGatewayInterface;
use App\Services\Contracts\ShippingGatewayInterface;
use App\Services\OrderLifecycleService;
use App\Services\PaymentService;
use App\Support\GuestToken;
use App\Support\IpShield;
use Database\Seeders\CatalogTaxonomySeeder;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class HardeningImprovementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_p1_command_cancels_stale_awaiting_verification_orders_and_expires_manual_payment(): void
    {
        Storage::fake('local');
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        config(['commerce.checkout.manual_proof_grace_hours' => 24]);

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();
        $variant = $this->createVariantWithStock($store, $category, 'P1-GRACE-01', 150000, 10);

        $guestHash = GuestToken::hash(GuestToken::generate());
        app(CartService::class)->addItem(null, $guestHash, $variant->id, 2);
        $checkoutResult = app(CheckoutService::class)->checkout(
            user: null,
            guestTokenHash: $guestHash,
            idempotencyKey: 'p1-cmd-grace-001',
            payload: $this->deliveryPayload('Sari Grace', 'sari@example.com'),
        );

        $checkout = $checkoutResult->checkout;
        $order = $checkout->orders->firstOrFail();

        $proof = UploadedFile::fake()->image('proof-p1.png', 200, 200);
        app(PaymentService::class)->uploadManualProof(
            checkoutCode: $checkout->code,
            user: null,
            guestTokenHash: $guestHash,
            rawGuestAccessToken: (string) $checkoutResult->guestAccessToken,
            proofFile: $proof,
            metadata: ['bank_name' => 'BCA'],
        );

        $payment = Payment::query()->where('checkout_id', $checkout->id)->firstOrFail();

        // Still within 24h grace period -> command leaves order untouched even if original expires_at is past
        Order::query()->whereKey($order->id)->update(['expires_at' => now()->subHours(5)]);
        $this->artisan('commerce:release-expired-reservations')
            ->expectsOutput('Released 0 expired pending order(s).')
            ->assertSuccessful();
        $this->assertSame(OrderStatus::AWAITING_VERIFICATION, $order->fresh()->status);

        // Push latest awaiting_verification transition beyond grace window -> command sweeps and cancels order
        OrderStatusHistory::query()
            ->where('order_id', $order->id)
            ->where('to_status', OrderStatus::AWAITING_VERIFICATION->value)
            ->update(['created_at' => now()->subHours(25)]);

        $this->artisan('commerce:release-expired-reservations')
            ->expectsOutput('Released 1 expired pending order(s).')
            ->assertSuccessful();

        $this->assertSame(OrderStatus::CANCELLED, $order->fresh()->status);
        $this->assertSame(PaymentStatus::EXPIRED, $payment->fresh()->status);
        $this->assertSame(0, Inventory::query()->where('variant_id', $variant->id)->firstOrFail()->qty_reserved);
        $this->assertSame(
            1,
            StockMovement::query()->where('order_id', $order->id)->where('reason', 'order_cancelled_release')->count(),
        );
    }

    public function test_p2_gateways_never_run_inside_transactions_and_weight_drift_aborts_with_409(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $store->update(['origin_destination_code' => '317405']);
        $category = Category::query()->where('slug', 'laptop-komputer')->firstOrFail();
        $variant = $this->createVariantWithStock($store, $category, 'P2-TX-01', 400000, 10, 1000);

        $shippingTxLevels = [];
        $paymentTxLevels = [];

        $this->app->instance(ShippingGatewayInterface::class, new class($shippingTxLevels) implements ShippingGatewayInterface
        {
            /**
             * @param  list<int>  $levels
             */
            public function __construct(private array &$levels) {}

            public function searchDestinations(string $query, int $limit = 10, int $offset = 0): array
            {
                return [];
            }

            public function listProvinces(): array
            {
                return [];
            }

            public function listCities(string $provinceCode): array
            {
                return [];
            }

            public function listDistricts(string $cityCode): array
            {
                return [];
            }

            public function calculateDomesticCost(string $originCode, string $destinationCode, int $weightGrams, array $couriers): array
            {
                $this->levels[] = DB::transactionLevel();

                return [[
                    'courier' => 'jne',
                    'courier_name' => 'JNE Express',
                    'service' => 'REG',
                    'description' => 'Reguler',
                    'cost' => 20000,
                    'etd_days' => '2-3',
                ]];
            }

            public function trackWaybill(string $courier, string $trackingNumber, ?string $lastPhoneDigits = null): array
            {
                return [];
            }
        });

        $this->app->instance(PaymentGatewayInterface::class, new class($paymentTxLevels) implements PaymentGatewayInterface
        {
            /**
             * @param  list<int>  $levels
             */
            public function __construct(private array &$levels) {}

            public function createSnapTransaction(array $transactionPayload): array
            {
                $this->levels[] = DB::transactionLevel();

                return [
                    'snap_token' => 'snap-p2-tx-0',
                    'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/p2-tx',
                    'raw_response' => ['token' => 'snap-p2-tx-0'],
                ];
            }

            public function verifyWebhookSignature(string $externalOrderId, string $statusCode, string $grossAmount, string $signatureKey): bool
            {
                return true;
            }
        });

        // 1. Normal checkout & initiateMidtransPayment call external gateways at baseline transaction level
        $baselineLevel = DB::transactionLevel();
        $guestHash = GuestToken::hash(GuestToken::generate());
        app(CartService::class)->addItem(null, $guestHash, $variant->id, 1);

        $checkoutRes = app(CheckoutService::class)->checkout(
            user: null,
            guestTokenHash: $guestHash,
            idempotencyKey: 'p2-00001',
            payload: array_merge($this->deliveryPayload('Dian P2', 'dian@example.com'), [
                'shipping_selections' => [
                    $store->id => ['courier' => 'jne', 'service' => 'REG'],
                ],
            ]),
        );

        app(PaymentService::class)->initiateMidtransPayment(
            checkoutCode: $checkoutRes->checkout->code,
            user: null,
            guestTokenHash: $guestHash,
            rawGuestAccessToken: (string) $checkoutRes->guestAccessToken,
        );

        $this->assertSame([$baselineLevel], $shippingTxLevels, 'Shipping gateway ran outside service transaction.');
        $this->assertSame([$baselineLevel], $paymentTxLevels, 'Midtrans gateway ran outside service transaction.');

        // 2. Weight drift between pre-resolve and DB::transaction lock aborts cleanly with 409 without calling shipping gateway inside lock
        Cache::flush();
        $guestHash2 = GuestToken::hash(GuestToken::generate());
        $cart2 = app(CartService::class)->addItem(null, $guestHash2, $variant->id, 1);
        $cartItem2 = CartItem::query()->where('cart_id', $cart2->id)->firstOrFail();

        $mutated = false;
        Event::listen(TransactionBeginning::class, static function () use (&$mutated, $cartItem2): void {
            if (! $mutated && DB::transactionLevel() === 2) {
                $mutated = true;
                CartItem::query()->whereKey($cartItem2->id)->update(['qty' => 2]);
            }
        });

        $shippingCallsBeforeDrift = count($shippingTxLevels);

        try {
            app(CheckoutService::class)->checkout(
                user: null,
                guestTokenHash: $guestHash2,
                idempotencyKey: 'p2-00002',
                payload: array_merge($this->deliveryPayload('Dian Drift', 'drift@example.com'), [
                    'shipping_selections' => [
                        $store->id => ['courier' => 'jne', 'service' => 'REG'],
                    ],
                ]),
            );
            $this->fail('Expected ShippingQuoteChangedException when cart weight drifts mid-checkout.');
        } catch (ShippingQuoteChangedException $e) {
            $this->assertSame(ApiErrorCode::INVALID_STATE_TRANSITION, $e->errorCode);
            $this->assertSame(409, $e->httpStatus());
        }

        // Uncached pre-resolve ran 1 time before transaction; 0 gateway calls inside transaction!
        $this->assertCount($shippingCallsBeforeDrift + 1, $shippingTxLevels);
        $this->assertSame($baselineLevel, $shippingTxLevels[$shippingCallsBeforeDrift]);
        $this->assertDatabaseMissing('checkouts', ['idempotency_key' => 'p2-00002']);
        $this->assertSame(1, Inventory::query()->where('variant_id', $variant->id)->firstOrFail()->qty_reserved);
    }

    public function test_p3_late_settlement_sets_review_flags_handles_mixed_multi_store_and_exposes_admin_filters(): void
    {
        Mail::fake();
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        config([
            'services.midtrans.server_key' => 'dummy-p3-key',
        ]);

        $storeA = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $storeB = Store::query()->create([
            'name' => 'Toko Cabang B',
            'slug' => 'toko-cabang-b',
            'status' => StoreStatus::ACTIVE,
            'origin_destination_code' => '3273',
            'supports_pickup' => false,
            'is_default' => false,
        ]);

        $category = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();
        $varA = $this->createVariantWithStock($storeA, $category, 'P3-STORE-A', 100000, 10);
        $varB = $this->createVariantWithStock($storeB, $category, 'P3-STORE-B', 200000, 10);

        $guestHash = GuestToken::hash(GuestToken::generate());
        app(CartService::class)->addItem(null, $guestHash, $varA->id, 1);
        app(CartService::class)->addItem(null, $guestHash, $varB->id, 1);

        $checkoutResult = app(CheckoutService::class)->checkout(
            user: null,
            guestTokenHash: $guestHash,
            idempotencyKey: 'p3-00001',
            payload: $this->deliveryPayload('Maya Mixed', 'maya@example.com'),
        );

        $checkout = $checkoutResult->checkout;
        $orderA = $checkout->orders->firstWhere('store_id', $storeA->id);
        $orderB = $checkout->orders->firstWhere('store_id', $storeB->id);
        $this->assertNotNull($orderA);
        $this->assertNotNull($orderB);

        $externalOrderId = $checkout->code.'-M1-MIX';
        $payment = Payment::query()->create([
            'checkout_id' => $checkout->id,
            'external_order_id' => $externalOrderId,
            'provider' => PaymentProvider::MIDTRANS,
            'method' => 'snap',
            'status' => PaymentStatus::PENDING,
            'gross_amount' => $checkout->grand_total,
            'snap_token' => 'snap-p3-mix',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/p3-mix',
        ]);

        // Only Order B expires/cancels before Midtrans settlement arrives; Order A remains PENDING
        app(OrderLifecycleService::class)->transition(
            orderId: $orderB->id,
            targetStatus: OrderStatus::CANCELLED,
            actorType: 'guest',
            note: 'Batal sebelum settlement.',
        );

        $grossAmount = '300000.00';
        $signature = hash('sha512', $externalOrderId.'200'.$grossAmount.'dummy-p3-key');
        $webhookPayload = [
            'order_id' => $externalOrderId,
            'status_code' => '200',
            'gross_amount' => $grossAmount,
            'signature_key' => $signature,
            'transaction_id' => 'txn-p3-mix-001',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'payment_type' => 'qris',
        ];

        $this->postJson('/api/v1/webhooks/midtrans', $webhookPayload)
            ->assertOk()
            ->assertJsonPath('data.payment_status', PaymentStatus::PAID->value)
            ->assertJsonPath('data.late_settlement', true);

        // Idempotent duplicate replay stays 200 without duplicating events or errors
        $this->postJson('/api/v1/webhooks/midtrans', $webhookPayload)
            ->assertOk()
            ->assertJsonPath('data.duplicate', true);

        $payment->refresh();
        $this->assertTrue((bool) $payment->needs_review);
        $this->assertNotEmpty($payment->review_reason);
        $this->assertSame(OrderStatus::PAID, $orderA->fresh()->status, 'Open sibling order moves to PAID.');
        $this->assertSame(OrderStatus::CANCELLED, $orderB->fresh()->status, 'Closed sibling order remains CANCELLED.');
        Mail::assertQueued(OrderPaidMail::class);

        // Visibility in Super Admin & Store Admin payment listing endpoints
        $superAdmin = User::query()->where('email', 'superadmin@icl-commerce.local')->firstOrFail();
        $superToken = $superAdmin->createToken('super-p3')->plainTextToken;

        $this->getJson('/api/v1/admin/payments?needs_review=1', [
            'Authorization' => 'Bearer '.$superToken,
        ])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $payment->id)
            ->assertJsonPath('data.0.needs_review', true);

        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $ownerToken = $owner->createToken('owner-p3')->plainTextToken;

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/stores/{$storeA->slug}/admin/payments?needs_review=1", [
            'Authorization' => 'Bearer '.$ownerToken,
        ])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $payment->id);

        // Staff cannot access store payment review listing (403); non-superadmin cannot access admin payments (403)
        $staff = User::factory()->create();
        StoreMember::query()->create([
            'store_id' => $storeA->id,
            'user_id' => $staff->id,
            'role' => StoreRole::STAFF,
            'is_active' => true,
        ]);
        $staffToken = $staff->createToken('staff-p3')->plainTextToken;

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/stores/{$storeA->slug}/admin/payments?needs_review=1", [
            'Authorization' => 'Bearer '.$staffToken,
        ])->assertStatus(403);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/admin/payments', [
            'Authorization' => 'Bearer '.$ownerToken,
        ])->assertStatus(403);
    }

    public function test_p5_seeder_does_not_create_demo_accounts_in_production_environment(): void
    {
        $previousEnv = $this->app['env'];

        try {
            $this->app['env'] = 'production';
            $this->artisan('db:seed', [
                '--class' => StoreAndUserSeeder::class,
                '--force' => true,
            ])->assertSuccessful();
        } finally {
            $this->app['env'] = $previousEnv;
        }

        $this->assertDatabaseHas('stores', ['slug' => 'toko-utama']);
        $this->assertDatabaseMissing('users', ['email' => 'superadmin@icl-commerce.local']);
        $this->assertDatabaseMissing('users', ['email' => 'owner@icl-commerce.local']);
        $this->assertDatabaseMissing('users', ['email' => 'admin@icl-commerce.local']);
        $this->assertDatabaseMissing('users', ['email' => 'staff@icl-commerce.local']);
        $this->assertDatabaseMissing('users', ['email' => 'pembeli@icl-commerce.local']);
    }

    public function test_p7_upload_manual_proof_past_expiry_throws_409_without_rolled_back_expiry_mutation(): void
    {
        Storage::fake('local');
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();
        $variant = $this->createVariantWithStock($store, $category, 'P7-PROOF-01', 120000, 5);

        $guestHash = GuestToken::hash(GuestToken::generate());
        app(CartService::class)->addItem(null, $guestHash, $variant->id, 1);
        $checkoutResult = app(CheckoutService::class)->checkout(
            user: null,
            guestTokenHash: $guestHash,
            idempotencyKey: 'p7-proof-exp-001',
            payload: $this->deliveryPayload('Eka Expired', 'eka@example.com'),
        );

        $checkout = $checkoutResult->checkout;
        $order = $checkout->orders->firstOrFail();
        $checkout->update(['expires_at' => now()->subMinutes(10)]);
        $order->update(['expires_at' => now()->subMinutes(10)]);

        $proof = UploadedFile::fake()->image('expired-proof.png', 200, 200);

        try {
            app(PaymentService::class)->uploadManualProof(
                checkoutCode: $checkout->code,
                user: null,
                guestTokenHash: $guestHash,
                rawGuestAccessToken: (string) $checkoutResult->guestAccessToken,
                proofFile: $proof,
            );
            $this->fail('Expected InvalidStateTransitionException when uploading proof for expired checkout.');
        } catch (InvalidStateTransitionException $e) {
            $this->assertSame(ApiErrorCode::INVALID_STATE_TRANSITION, $e->errorCode);
        }

        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    private function createVariantWithStock(
        Store $store,
        Category $category,
        string $sku,
        int $price,
        int $stock,
        int $weightGrams = 300,
    ): ProductVariant {
        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Produk '.$sku,
            'slug' => strtolower($sku).'-'.uniqid(),
            'is_active' => true,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'store_id' => $store->id,
            'sku' => $sku,
            'is_default' => true,
            'price' => $price,
            'weight_grams' => $weightGrams,
            'is_active' => true,
        ]);

        Inventory::query()->create([
            'variant_id' => $variant->id,
            'qty_on_hand' => $stock,
            'qty_reserved' => 0,
        ]);

        return $variant;
    }

    /**
     * @return array<string, mixed>
     */
    private function deliveryPayload(string $name, string $email): array
    {
        return [
            'fulfillment_type' => 'delivery',
            'customer' => [
                'name' => $name,
                'email' => $email,
                'phone' => '6281234567890',
            ],
            'address' => [
                'recipient_name' => $name,
                'phone' => '6281234567890',
                'address_line' => 'Jl. Sudirman No. 12',
                'province' => 'Jawa Barat',
                'city' => 'Kota Bandung',
                'district' => 'Coblong',
                'postal_code' => '40132',
                'destination_code' => '327325',
            ],
        ];
    }

    public function test_p8_1_idempotency_key_is_scoped_per_actor_and_preserves_replay_and_conflict(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'laptop-komputer')->firstOrFail();
        $variant = $this->createVariantWithStock($store, $category, 'P8-IDEMP-01', 250000, 10);

        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $tokenA = $userA->createToken('p8-a')->plainTextToken;
        $tokenB = $userB->createToken('p8-b')->plainTextToken;
        $guestToken1 = GuestToken::generate();
        $guestToken2 = GuestToken::generate();

        $sharedKey = 'p8-00001';

        // Prepare identical item in 4 independent actor carts (passing headers per-call avoids defaultHeaders bleed).
        foreach ([$tokenA, $tokenB] as $token) {
            $this->app['auth']->forgetGuards();
            $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'qty' => 1], [
                'Authorization' => 'Bearer '.$token,
            ])->assertStatus(201);
        }

        foreach ([$guestToken1, $guestToken2] as $guestToken) {
            $this->app['auth']->forgetGuards();
            $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'qty' => 1], [
                'X-Guest-Token' => $guestToken,
            ])->assertStatus(201);
        }

        // User A, User B, Guest 1, and Guest 2 can ALL use the same Idempotency-Key independently (201 Created).
        $this->app['auth']->forgetGuards();
        $resUserA = $this->postJson(
            '/api/v1/checkout',
            $this->deliveryPayload('User A', 'usera@example.com'),
            ['Authorization' => 'Bearer '.$tokenA, 'Idempotency-Key' => $sharedKey],
        );
        $resUserA->assertStatus(201)->assertJsonPath('data.idempotent_replay', false);
        $codeA = $resUserA->json('data.checkout.code');

        $this->app['auth']->forgetGuards();
        $resUserB = $this->postJson(
            '/api/v1/checkout',
            $this->deliveryPayload('User B', 'userb@example.com'),
            ['Authorization' => 'Bearer '.$tokenB, 'Idempotency-Key' => $sharedKey],
        );
        $resUserB->assertStatus(201)->assertJsonPath('data.idempotent_replay', false);
        $codeB = $resUserB->json('data.checkout.code');

        $this->app['auth']->forgetGuards();
        $resGuest1 = $this->postJson(
            '/api/v1/checkout',
            $this->deliveryPayload('Guest Satu', 'g1@example.com'),
            ['X-Guest-Token' => $guestToken1, 'Idempotency-Key' => $sharedKey],
        );
        $resGuest1->assertStatus(201)->assertJsonPath('data.idempotent_replay', false);
        $codeG1 = $resGuest1->json('data.checkout.code');

        $this->app['auth']->forgetGuards();
        $resGuest2 = $this->postJson(
            '/api/v1/checkout',
            $this->deliveryPayload('Guest Dua', 'g2@example.com'),
            ['X-Guest-Token' => $guestToken2, 'Idempotency-Key' => $sharedKey],
        );
        $resGuest2->assertStatus(201)->assertJsonPath('data.idempotent_replay', false);
        $codeG2 = $resGuest2->json('data.checkout.code');

        $this->assertCount(4, array_unique([$codeA, $codeB, $codeG1, $codeG2]));

        $this->assertDatabaseHas('checkouts', [
            'code' => $codeA,
            'actor_scope' => 'user:'.$userA->id,
            'idempotency_key' => $sharedKey,
        ]);
        $this->assertDatabaseHas('checkouts', [
            'code' => $codeB,
            'actor_scope' => 'user:'.$userB->id,
            'idempotency_key' => $sharedKey,
        ]);
        $this->assertDatabaseHas('checkouts', [
            'code' => $codeG1,
            'actor_scope' => 'guest:'.GuestToken::hash($guestToken1),
            'idempotency_key' => $sharedKey,
        ]);
        $this->assertDatabaseHas('checkouts', [
            'code' => $codeG2,
            'actor_scope' => 'guest:'.GuestToken::hash($guestToken2),
            'idempotency_key' => $sharedKey,
        ]);

        // Replaying with exact payload by User A returns 200 replay of User A's own checkout.
        $this->app['auth']->forgetGuards();
        $this->postJson(
            '/api/v1/checkout',
            $this->deliveryPayload('User A', 'usera@example.com'),
            ['Authorization' => 'Bearer '.$tokenA, 'Idempotency-Key' => $sharedKey],
        )
            ->assertOk()
            ->assertJsonPath('data.idempotent_replay', true)
            ->assertJsonPath('data.checkout.code', $codeA);

        // Replaying with modified payload by same actor still rejects with 409 IDEMPOTENCY_CONFLICT.
        $this->app['auth']->forgetGuards();
        $this->postJson(
            '/api/v1/checkout',
            $this->deliveryPayload('User A Changed', 'usera@example.com'),
            ['Authorization' => 'Bearer '.$tokenA, 'Idempotency-Key' => $sharedKey],
        )
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', ApiErrorCode::IDEMPOTENCY_CONFLICT->value);
    }

    public function test_audit_hardening_fixes_actor_scope_guest_access_header_only_and_atomic_ip_shield(): void
    {
        // 1. Checkout::resolveActorScope rejects empty user & guest identity instead of grouping into guest:anonymous.
        $threw = false;
        try {
            Checkout::resolveActorScope(null, null);
        } catch (InvalidArgumentException) {
            $threw = true;
        }
        $this->assertTrue($threw, 'Expected InvalidArgumentException when resolving empty actor scope.');

        // 2. IpShield::recordStrike atomically increments strike counters until reaching ban threshold.
        config([
            'commerce.security.ip_shield.enabled' => true,
            'commerce.security.ip_shield.strike_window_seconds' => 300,
            'commerce.security.ip_shield.strike_threshold' => 5,
            'commerce.security.ip_shield.ban_minutes' => 15,
        ]);

        $shield = app(IpShield::class);
        $ip = '198.51.100.240';
        $shield->clear($ip);

        $this->assertFalse($shield->recordStrike($ip, 'test_strike', 2));
        $this->assertFalse($shield->recordStrike($ip, 'test_strike', 2));
        $this->assertTrue($shield->recordStrike($ip, 'test_strike', 2));
        $this->assertTrue($shield->isTemporarilyBanned($ip));
        $shield->clear($ip);

        // 3. Query string ?access_token= is no longer accepted for guest lookup; only X-Guest-Access-Token header works.
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'laptop-komputer')->firstOrFail();
        $variant = $this->createVariantWithStock($store, $category, 'AUD-ACC-01', 150000, 5);

        $guestToken = GuestToken::generate();
        $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'qty' => 1], [
            'X-Guest-Token' => $guestToken,
        ])->assertStatus(201);

        $checkoutRes = $this->postJson(
            '/api/v1/checkout',
            $this->deliveryPayload('Audit Guest', 'auditguest@example.com'),
            ['X-Guest-Token' => $guestToken, 'Idempotency-Key' => 'p9-00001'],
        )->assertStatus(201);

        $checkoutCode = (string) $checkoutRes->json('data.checkout.code');
        $orderCode = (string) $checkoutRes->json('data.checkout.orders.0.code');
        $rawAccessToken = (string) $checkoutRes->json('data.guest_access_token');

        // Without X-Guest-Token and with query ?access_token=, requests must NOT authorize (404).
        $this->getJson("/api/v1/checkouts/{$checkoutCode}?access_token=".urlencode($rawAccessToken))
            ->assertStatus(404);
        $this->getJson("/api/v1/orders/{$orderCode}?access_token=".urlencode($rawAccessToken))
            ->assertStatus(404);
        $this->postJson("/api/v1/checkouts/{$checkoutCode}/payments/manual?access_token=".urlencode($rawAccessToken))
            ->assertStatus(404);

        // Using X-Guest-Access-Token header without X-Guest-Token succeeds cleanly.
        $this->getJson("/api/v1/checkouts/{$checkoutCode}", ['X-Guest-Access-Token' => $rawAccessToken])
            ->assertOk()
            ->assertJsonPath('data.code', $checkoutCode);
        $this->getJson("/api/v1/orders/{$orderCode}", ['X-Guest-Access-Token' => $rawAccessToken])
            ->assertOk()
            ->assertJsonPath('data.code', $orderCode);
    }
}
