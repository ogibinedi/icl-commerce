<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApiErrorCode;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Category;
use App\Models\Checkout;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderLifecycleService;
use App\Support\GuestToken;
use Database\Seeders\CatalogTaxonomySeeder;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentMidtransApiTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_SERVER_KEY = 'SB-Mid-server-test-secret-key-999';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.midtrans.is_production' => false,
            'services.midtrans.server_key' => self::TEST_SERVER_KEY,
            'services.midtrans.client_key' => 'SB-Mid-client-test-key',
        ]);
    }

    public function test_midtrans_snap_initiation_reuse_retry_and_gateway_error_handling(): void
    {
        Http::preventStrayRequests();
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        [$checkout, $guestAccessToken] = $this->createSampleGuestCheckout(250000, 2);

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::sequence()
                ->push([
                    'token' => 'snap-token-attempt-1',
                    'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/attempt-1',
                ], 201)
                ->push([
                    'token' => 'snap-token-attempt-2',
                    'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/attempt-2',
                ], 201)
                ->push([
                    'error_messages' => ['Midtrans temporarily unavailable'],
                ], 500),
        ]);

        // Unauthorized caller gets 404
        $this->postJson("/api/v1/checkouts/{$checkout->code}/payments/midtrans")
            ->assertStatus(404);

        // First initiation calls Midtrans Snap and creates pending payment
        $first = $this->postJson("/api/v1/checkouts/{$checkout->code}/payments/midtrans", [], [
            'X-Guest-Access-Token' => $guestAccessToken,
        ]);

        $first
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.payment.provider', 'midtrans')
            ->assertJsonPath('data.payment.status', PaymentStatus::PENDING->value)
            ->assertJsonPath('data.payment.gross_amount', 500000)
            ->assertJsonPath('data.payment.snap_token', 'snap-token-attempt-1')
            ->assertJsonPath('data.payment.redirect_url', 'https://app.sandbox.midtrans.com/snap/v2/vtweb/attempt-1');

        $firstExternalId = (string) $first->json('data.payment.external_order_id');
        $firstPaymentId = (int) $first->json('data.payment.id');

        // Calling again without retry=true reuses existing pending session (no extra HTTP call)
        $reused = $this->postJson("/api/v1/checkouts/{$checkout->code}/payments/midtrans", [], [
            'X-Guest-Access-Token' => $guestAccessToken,
        ]);

        $reused
            ->assertOk()
            ->assertJsonPath('data.payment.id', $firstPaymentId)
            ->assertJsonPath('data.payment.snap_token', 'snap-token-attempt-1');

        Http::assertSentCount(1);
        Http::assertSent(static function (HttpClientRequest $req): bool {
            $body = $req->data();

            return $req->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
                && (int) ($body['transaction_details']['gross_amount'] ?? 0) === 500000;
        });

        // Explicit retry=true supersedes previous pending attempt and creates a new external_order_id
        $retried = $this->postJson("/api/v1/checkouts/{$checkout->code}/payments/midtrans", [
            'retry' => true,
        ], [
            'X-Guest-Access-Token' => $guestAccessToken,
        ]);

        $retried
            ->assertOk()
            ->assertJsonPath('data.payment.snap_token', 'snap-token-attempt-2');

        $secondExternalId = (string) $retried->json('data.payment.external_order_id');
        $this->assertNotSame($firstExternalId, $secondExternalId);

        $this->assertDatabaseHas('payments', [
            'id' => $firstPaymentId,
            'status' => PaymentStatus::EXPIRED->value,
        ]);

        // Gateway 500 maps cleanly to 502 EXTERNAL_GATEWAY_ERROR
        $this->postJson("/api/v1/checkouts/{$checkout->code}/payments/midtrans", [
            'retry' => true,
        ], [
            'X-Guest-Access-Token' => $guestAccessToken,
        ])
            ->assertStatus(502)
            ->assertJsonPath('error_code', ApiErrorCode::EXTERNAL_GATEWAY_ERROR->value);
    }

    public function test_midtrans_webhook_enforces_sha512_exact_amount_dedup_and_transitions_orders_to_paid(): void
    {
        Http::preventStrayRequests();
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        [$checkout, $guestAccessToken] = $this->createSampleGuestCheckout(175000, 2); // 350,000

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-wh-1',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/wh-1',
            ], 201),
        ]);

        $init = $this->postJson("/api/v1/checkouts/{$checkout->code}/payments/midtrans", [], [
            'X-Guest-Access-Token' => $guestAccessToken,
        ])->assertOk();

        $externalOrderId = (string) $init->json('data.payment.external_order_id');
        $paymentId = (int) $init->json('data.payment.id');
        /** @var Order $order */
        $order = $checkout->orders->firstOrFail();

        // 1. Invalid SHA-512 signature -> 403 FORBIDDEN, zero state changes
        $this->postJson('/api/v1/webhooks/midtrans', [
            'order_id' => $externalOrderId,
            'status_code' => '200',
            'gross_amount' => '350000.00',
            'signature_key' => 'tampered-signature',
            'transaction_id' => 'txn-bad-sig',
            'transaction_status' => 'settlement',
            'payment_type' => 'bank_transfer',
        ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', ApiErrorCode::FORBIDDEN->value);

        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);

        // 2. Valid SHA-512 signature but mismatched amount ("350000.50") -> 422 VALIDATION_ERROR
        $this->postJson('/api/v1/webhooks/midtrans', $this->signedWebhookPayload(
            externalOrderId: $externalOrderId,
            statusCode: '200',
            grossAmount: '350000.50',
            transactionId: 'txn-bad-amount',
            transactionStatus: 'settlement',
        ))
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);

        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
        $this->assertDatabaseCount('payment_events', 0);

        // 3. Valid SHA-512 settlement with exact amount ("350000.00") -> Payment PAID & Order PAID
        $validPayload = $this->signedWebhookPayload(
            externalOrderId: $externalOrderId,
            statusCode: '200',
            grossAmount: '350000.00',
            transactionId: 'txn-settle-001',
            transactionStatus: 'settlement',
            paymentType: 'qris',
        );

        $this->postJson('/api/v1/webhooks/midtrans', $validPayload)
            ->assertOk()
            ->assertJsonPath('data.payment_status', PaymentStatus::PAID->value)
            ->assertJsonPath('data.duplicate', false)
            ->assertJsonPath('data.late_settlement', false);

        $payment = Payment::query()->findOrFail($paymentId);
        $this->assertSame(PaymentStatus::PAID, $payment->status);
        $this->assertSame('qris', $payment->method);
        $this->assertNotNull($payment->verified_at);

        $this->assertSame(OrderStatus::PAID, $order->fresh()->status);
        $this->assertDatabaseCount('payment_events', 1);
        $this->assertSame(
            1,
            OrderStatusHistory::query()
                ->where('order_id', $order->id)
                ->where('to_status', OrderStatus::PAID->value)
                ->count(),
        );

        // 4. Re-sending the exact same webhook -> idempotent 200 OK with duplicate=true
        $this->postJson('/api/v1/webhooks/midtrans', $validPayload)
            ->assertOk()
            ->assertJsonPath('data.duplicate', true);

        $this->assertDatabaseCount('payment_events', 1);
        $this->assertSame(
            1,
            OrderStatusHistory::query()
                ->where('order_id', $order->id)
                ->where('to_status', OrderStatus::PAID->value)
                ->count(),
        );
    }

    public function test_midtrans_late_settlement_never_resurrects_expired_order_or_corrupts_stock(): void
    {
        Http::preventStrayRequests();
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        [$checkout, $guestAccessToken, $variant] = $this->createSampleGuestCheckout(200000, 1);

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-late-1',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/late-1',
            ], 201),
        ]);

        $init = $this->postJson("/api/v1/checkouts/{$checkout->code}/payments/midtrans", [], [
            'X-Guest-Access-Token' => $guestAccessToken,
        ])->assertOk();

        $externalOrderId = (string) $init->json('data.payment.external_order_id');
        /** @var Order $order */
        $order = $checkout->orders->firstOrFail();

        // Order expires and releases reserved stock back to 0
        Order::query()->whereKey($order->id)->update(['expires_at' => now()->subMinutes(10)]);
        $this->assertTrue(app(OrderLifecycleService::class)->expireIfStillPending($order->id));
        $this->assertSame(0, Inventory::query()->where('variant_id', $variant->id)->firstOrFail()->qty_reserved);

        // Late settlement webhook arrives after order expired
        $this->postJson('/api/v1/webhooks/midtrans', $this->signedWebhookPayload(
            externalOrderId: $externalOrderId,
            statusCode: '200',
            grossAmount: '200000.00',
            transactionId: 'txn-late-001',
            transactionStatus: 'settlement',
        ))
            ->assertOk()
            ->assertJsonPath('data.late_settlement', true);

        // Order MUST remain EXPIRED and stock MUST remain released
        $this->assertSame(OrderStatus::EXPIRED, $order->fresh()->status);
        $this->assertSame(0, Inventory::query()->where('variant_id', $variant->id)->firstOrFail()->qty_reserved);
    }

    /**
     * @return array{Checkout, string, ProductVariant}
     */
    private function createSampleGuestCheckout(int $unitPrice, int $qty): array
    {
        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Produk Midtrans Uji',
            'slug' => 'produk-midtrans-uji-'.uniqid(),
            'is_active' => true,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'store_id' => $store->id,
            'sku' => 'MID-SKU-'.strtoupper(uniqid()),
            'is_default' => true,
            'price' => $unitPrice,
            'weight_grams' => 300,
            'is_active' => true,
        ]);

        Inventory::query()->create([
            'variant_id' => $variant->id,
            'qty_on_hand' => 10,
            'qty_reserved' => 0,
        ]);

        $guestHash = GuestToken::hash(GuestToken::generate());
        app(CartService::class)->addItem(null, $guestHash, $variant->id, $qty);

        $result = app(CheckoutService::class)->checkout(
            user: null,
            guestTokenHash: $guestHash,
            idempotencyKey: 'mid-chk-'.uniqid(),
            payload: [
                'fulfillment_type' => 'delivery',
                'customer' => [
                    'name' => 'Pembeli Midtrans',
                    'email' => 'midtrans@example.com',
                    'phone' => '6281234567890',
                ],
                'address' => [
                    'recipient_name' => 'Pembeli Midtrans',
                    'phone' => '6281234567890',
                    'address_line' => 'Jl. Asia Afrika No. 8',
                    'province' => 'Jawa Barat',
                    'city' => 'Bandung',
                    'district' => 'Sumur Bandung',
                    'postal_code' => '40111',
                ],
            ],
        );

        return [$result->checkout, (string) $result->guestAccessToken, $variant];
    }

    /**
     * @return array<string, string>
     */
    private function signedWebhookPayload(
        string $externalOrderId,
        string $statusCode,
        string $grossAmount,
        string $transactionId,
        string $transactionStatus,
        string $paymentType = 'bank_transfer',
        ?string $fraudStatus = 'accept',
    ): array {
        $signature = hash('sha512', $externalOrderId.$statusCode.$grossAmount.self::TEST_SERVER_KEY);

        $payload = [
            'order_id' => $externalOrderId,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => $signature,
            'transaction_id' => $transactionId,
            'transaction_status' => $transactionStatus,
            'payment_type' => $paymentType,
        ];

        if ($fraudStatus !== null) {
            $payload['fraud_status'] = $fraudStatus;
        }

        return $payload;
    }
}
