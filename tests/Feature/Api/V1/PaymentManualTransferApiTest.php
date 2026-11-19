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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentManualTransferApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_transfer_private_proof_upload_protects_stock_and_allows_store_admin_approval(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        [$checkout, $guestAccessToken, $store] = $this->createManualCheckout();
        /** @var Order $order */
        $order = $checkout->orders->firstOrFail();

        // 1. Initiate manual transfer instruction
        $this->postJson("/api/v1/checkouts/{$checkout->code}/payments/manual", [
            'bank_code' => 'BCA',
        ], [
            'X-Guest-Access-Token' => $guestAccessToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.payment.provider', PaymentProvider::MANUAL_TRANSFER->value)
            ->assertJsonPath('data.bank_accounts.0.bank_code', 'BCA');

        // 2. Malicious PHP payload disguised with .jpg extension must be rejected (422)
        $fakePhpAsJpg = UploadedFile::fake()->createWithContent('evil.jpg', '<?php echo "pwn"; ?>');
        $this->post("/api/v1/checkouts/{$checkout->code}/payments/manual/proof", [
            'proof' => $fakePhpAsJpg,
        ], [
            'Accept' => 'application/json',
            'X-Guest-Access-Token' => $guestAccessToken,
        ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);

        // 3. Valid PNG proof uploads to PRIVATE local disk and transitions order PENDING -> AWAITING_VERIFICATION
        $validProof = UploadedFile::fake()->image('bukti-transfer.png', 400, 600);
        $upload = $this->post("/api/v1/checkouts/{$checkout->code}/payments/manual/proof", [
            'proof' => $validProof,
            'bank_name' => 'BCA',
            'sender_name' => 'Andi Pratama',
            'transfer_note' => 'Transfer via m-BCA',
        ], [
            'Accept' => 'application/json',
            'X-Guest-Access-Token' => $guestAccessToken,
        ]);

        $upload
            ->assertOk()
            ->assertJsonPath('data.payment.has_proof', true)
            ->assertJsonPath('data.payment.manual_proof.bank_name', 'BCA')
            ->assertJsonMissingPath('data.payment.proof_path')
            ->assertJsonPath('data.checkout.orders.0.status', OrderStatus::AWAITING_VERIFICATION->value);

        $paymentId = (int) $upload->json('data.payment.id');
        $payment = Payment::query()->findOrFail($paymentId);

        $this->assertNotNull($payment->proof_path);
        Storage::disk('local')->assertExists($payment->proof_path);
        Storage::disk('public')->assertMissing($payment->proof_path);

        // 4. Orders in AWAITING_VERIFICATION are NOT auto-expired by ReleaseExpiredReservationsJob
        Order::query()->whereKey($order->id)->update(['expires_at' => now()->subHours(2)]);
        $this->assertSame(0, app(OrderLifecycleService::class)->releaseExpiredOrders(now()));
        $this->assertSame(OrderStatus::AWAITING_VERIFICATION, $order->fresh()->status);

        // 5. Role & Cross-Store Authorization checks:
        // Staff member of same store cannot verify manual payments (403)
        $staff = User::factory()->create();
        StoreMember::query()->create([
            'store_id' => $store->id,
            'user_id' => $staff->id,
            'role' => StoreRole::STAFF,
            'is_active' => true,
        ]);
        $staffToken = $staff->createToken('staff')->plainTextToken;

        $this->postJson("/api/v1/stores/{$store->slug}/admin/payments/{$paymentId}/verify", [
            'decision' => 'approve',
        ], [
            'Authorization' => 'Bearer '.$staffToken,
        ])->assertStatus(403);

        // Owner of another store cannot see or download proof (404)
        $this->app['auth']->forgetGuards();
        $otherStore = Store::query()->create([
            'name' => 'Toko Sebelah',
            'slug' => 'toko-sebelah',
            'status' => StoreStatus::ACTIVE,
            'origin_destination_code' => '23',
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

        $this->get("/api/v1/stores/{$otherStore->slug}/admin/payments/{$paymentId}/proof", [
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$otherToken,
        ])->assertStatus(404);

        // 6. Store Owner lists manual payments, downloads private proof, and approves -> PAID
        $this->app['auth']->forgetGuards();
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $ownerToken = $owner->createToken('owner')->plainTextToken;

        $this->getJson("/api/v1/stores/{$store->slug}/admin/payments/manual?status=pending", [
            'Authorization' => 'Bearer '.$ownerToken,
        ])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $paymentId);

        $this->get("/api/v1/stores/{$store->slug}/admin/payments/{$paymentId}/proof", [
            'Authorization' => 'Bearer '.$ownerToken,
        ])
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->postJson("/api/v1/stores/{$store->slug}/admin/payments/{$paymentId}/verify", [
            'decision' => 'approve',
            'note' => 'Mutasi BCA cocok 100%.',
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', PaymentStatus::PAID->value)
            ->assertJsonPath('data.orders.0.status', OrderStatus::PAID->value);

        $payment->refresh();
        $this->assertSame(PaymentStatus::PAID, $payment->status);
        $this->assertSame($owner->id, $payment->verified_by);
        $this->assertSame(OrderStatus::PAID, $order->fresh()->status);
    }

    public function test_manual_transfer_rejection_returns_order_to_pending_with_refreshed_expiry_for_reupload(): void
    {
        Storage::fake('local');

        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        [$checkout, $guestAccessToken, $store] = $this->createManualCheckout();
        /** @var Order $order */
        $order = $checkout->orders->firstOrFail();

        // Buyer uploads valid PDF receipt
        $pdfProof = UploadedFile::fake()->createWithContent('struk.pdf', "%PDF-1.4\n%fake-valid-pdf-stream");
        $upload = $this->post("/api/v1/checkouts/{$checkout->code}/payments/manual/proof", [
            'proof' => $pdfProof,
            'bank_name' => 'Mandiri',
        ], [
            'Accept' => 'application/json',
            'X-Guest-Access-Token' => $guestAccessToken,
        ])->assertOk();

        $firstPaymentId = (int) $upload->json('data.payment.id');
        $this->assertSame(OrderStatus::AWAITING_VERIFICATION, $order->fresh()->status);

        // Admin rejects blurry proof -> Payment FAILED, Order returns to PENDING with refreshed expires_at
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $ownerToken = $owner->createToken('owner-reject')->plainTextToken;

        $this->postJson("/api/v1/stores/{$store->slug}/admin/payments/{$firstPaymentId}/verify", [
            'decision' => 'reject',
            'note' => 'Nominal transfer kurang Rp 10.000.',
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', PaymentStatus::FAILED->value)
            ->assertJsonPath('data.orders.0.status', OrderStatus::PENDING->value);

        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
        $this->assertTrue($order->fresh()->expires_at->isFuture());

        // Buyer can immediately upload a new proof (creates a new Payment attempt)
        $this->app['auth']->forgetGuards();
        $secondProof = UploadedFile::fake()->image('bukti-baru.png', 400, 500);
        $reupload = $this->post("/api/v1/checkouts/{$checkout->code}/payments/manual/proof", [
            'proof' => $secondProof,
            'bank_name' => 'Mandiri',
        ], [
            'Accept' => 'application/json',
            'X-Guest-Access-Token' => $guestAccessToken,
        ])->assertOk();

        $secondPaymentId = (int) $reupload->json('data.payment.id');
        $this->assertNotSame($firstPaymentId, $secondPaymentId);
        $this->assertSame(OrderStatus::AWAITING_VERIFICATION, $order->fresh()->status);
    }

    /**
     * @return array{Checkout, string, Store}
     */
    private function createManualCheckout(): array
    {
        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Produk Transfer Manual',
            'slug' => 'produk-transfer-manual-'.uniqid(),
            'is_active' => true,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'store_id' => $store->id,
            'sku' => 'MAN-SKU-'.strtoupper(uniqid()),
            'is_default' => true,
            'price' => 300000,
            'weight_grams' => 300,
            'is_active' => true,
        ]);

        Inventory::query()->create([
            'variant_id' => $variant->id,
            'qty_on_hand' => 5,
            'qty_reserved' => 0,
        ]);

        $guestHash = GuestToken::hash(GuestToken::generate());
        app(CartService::class)->addItem(null, $guestHash, $variant->id, 1);

        $result = app(CheckoutService::class)->checkout(
            user: null,
            guestTokenHash: $guestHash,
            idempotencyKey: 'man-chk-'.uniqid(),
            payload: [
                'fulfillment_type' => 'delivery',
                'customer' => [
                    'name' => 'Andi Pratama',
                    'email' => 'andi@example.com',
                    'phone' => '6281234567891',
                ],
                'address' => [
                    'recipient_name' => 'Andi Pratama',
                    'phone' => '6281234567891',
                    'address_line' => 'Jl. Diponegoro No. 5',
                    'province' => 'Jawa Barat',
                    'city' => 'Bandung',
                    'district' => 'Cibeunying Kaler',
                    'postal_code' => '40122',
                ],
            ],
        );

        return [$result->checkout, (string) $result->guestAccessToken, $store];
    }
}
