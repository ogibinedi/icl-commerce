<?php

namespace Tests\Concurrency;

use App\Enums\ApiErrorCode;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\StoreStatus;
use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Product;
use App\Models\ProductAddonGroup;
use App\Models\ProductAddonOption;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderLifecycleService;
use App\Support\GuestToken;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class StockAndCheckoutConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();

        parent::tearDown();
    }

    /**
     * Gate Test 1: Overselling prevention under real parallel MariaDB connections on last unit.
     */
    public function test_1_concurrent_checkouts_prevent_overselling_on_last_stock(): void
    {
        [, $variant] = $this->createStoreAndVariant('LAST-UNIT-1', 150000, 1);

        $cartService = app(CartService::class);
        $workers = [];
        $startAt = microtime(true) + 0.5;

        for ($i = 1; $i <= 5; $i++) {
            $guestHash = GuestToken::hash(GuestToken::generate());
            $cartService->addItem(null, $guestHash, $variant->id, 1);

            $workers[] = [
                'action' => 'checkout',
                'start_at' => $startAt,
                'user_id' => null,
                'guest_token_hash' => $guestHash,
                'idempotency_key' => "conc-last-unit-{$i}",
                'payload' => $this->deliveryPayload("Buyer {$i}", "buyer{$i}@example.com"),
            ];
        }

        $results = $this->runWorkersInParallel($workers);

        $successes = array_values(array_filter($results, static fn (array $r): bool => ($r['ok'] ?? false) === true));
        $stockFailures = array_values(array_filter(
            $results,
            static fn (array $r): bool => ($r['ok'] ?? false) === false
                && ($r['error_code'] ?? null) === ApiErrorCode::INSUFFICIENT_STOCK->value,
        ));

        $this->assertCount(1, $successes, 'Exactly 1 concurrent checkout may reserve the last available unit.');
        $this->assertCount(4, $stockFailures, 'All other 4 concurrent checkouts must fail with INSUFFICIENT_STOCK.');

        $inventory = Inventory::query()->where('variant_id', $variant->id)->firstOrFail();
        $this->assertSame(1, $inventory->qty_on_hand);
        $this->assertSame(1, $inventory->qty_reserved);
        $this->assertSame(0, $inventory->availableQty());
        $this->assertDatabaseCount('checkouts', 1);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    /**
     * Gate Test 2: Overselling prevention on shared linked_variant_id modular addon SKU + clean rollback.
     */
    public function test_2_concurrent_checkouts_prevent_overselling_on_shared_linked_addon_variant(): void
    {
        [$store, $category] = $this->createStoreAndCategory();

        $ramVariant = $this->createVariant($store, $category, 'RAM 16GB Cabutan', 'CONC-RAM-16', 450000, 1);
        $bareboneVariant = $this->createVariant($store, $category, 'PC Barebone i5', 'CONC-BAREBONE', 3000000, 5);

        $group = ProductAddonGroup::query()->create([
            'product_id' => $bareboneVariant->product_id,
            'name' => 'RAM Tambahan',
            'is_required' => true,
            'selection_mode' => 'single',
            'sort_order' => 1,
        ]);

        $ramAddon = ProductAddonOption::query()->create([
            'addon_group_id' => $group->id,
            'linked_variant_id' => $ramVariant->id,
            'label' => 'RAM 16GB DDR4 Cabutan',
            'condition_label' => 'Cabutan',
            'price' => 450000,
            'weight_grams' => 100,
            'is_default' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $cartService = app(CartService::class);
        $workers = [];
        $startAt = microtime(true) + 0.5;

        // 2 buyers want Barebone + Linked RAM 16GB, 2 buyers want RAM 16GB standalone
        for ($i = 1; $i <= 4; $i++) {
            $guestHash = GuestToken::hash(GuestToken::generate());
            if ($i <= 2) {
                $cartService->addItem(null, $guestHash, $bareboneVariant->id, 1, [$ramAddon->id]);
            } else {
                $cartService->addItem(null, $guestHash, $ramVariant->id, 1);
            }

            $workers[] = [
                'action' => 'checkout',
                'start_at' => $startAt,
                'user_id' => null,
                'guest_token_hash' => $guestHash,
                'idempotency_key' => "conc-addon-{$i}",
                'payload' => $this->deliveryPayload("Addon Buyer {$i}", "addon{$i}@example.com"),
            ];
        }

        $results = $this->runWorkersInParallel($workers);

        $successes = array_values(array_filter($results, static fn (array $r): bool => ($r['ok'] ?? false) === true));
        $stockFailures = array_values(array_filter(
            $results,
            static fn (array $r): bool => ($r['ok'] ?? false) === false
                && ($r['error_code'] ?? null) === ApiErrorCode::INSUFFICIENT_STOCK->value,
        ));

        $this->assertCount(1, $successes);
        $this->assertCount(3, $stockFailures);

        $ramInv = Inventory::query()->where('variant_id', $ramVariant->id)->firstOrFail();
        $bareboneInv = Inventory::query()->where('variant_id', $bareboneVariant->id)->firstOrFail();

        $this->assertSame(1, $ramInv->qty_reserved, 'Linked RAM variant must be reserved exactly once.');
        $this->assertLessThanOrEqual(1, $bareboneInv->qty_reserved, 'Failed barebone checkouts must roll back barebone reservation.');
        $this->assertDatabaseCount('orders', 1);
    }

    /**
     * Gate Test 3: Opposite item ordering ([V_high, V_low] vs [V_low, V_high]) avoids InnoDB deadlocks
     * via canonical variant_id ASC locking.
     */
    public function test_3_multi_item_opposite_order_checkouts_avoid_deadlock(): void
    {
        [$store, $category] = $this->createStoreAndCategory();

        $variantLow = $this->createVariant($store, $category, 'Produk A', 'DEADLOCK-A', 100000, 20);
        $variantHigh = $this->createVariant($store, $category, 'Produk B', 'DEADLOCK-B', 200000, 20);
        $this->assertLessThan($variantHigh->id, $variantLow->id);

        $cartService = app(CartService::class);
        $workers = [];
        $startAt = microtime(true) + 0.5;

        for ($i = 1; $i <= 6; $i++) {
            $guestHash = GuestToken::hash(GuestToken::generate());
            if ($i % 2 === 0) {
                $cartService->addItem(null, $guestHash, $variantLow->id, 1);
                $cartService->addItem(null, $guestHash, $variantHigh->id, 1);
            } else {
                $cartService->addItem(null, $guestHash, $variantHigh->id, 1);
                $cartService->addItem(null, $guestHash, $variantLow->id, 1);
            }

            $workers[] = [
                'action' => 'checkout',
                'start_at' => $startAt,
                'user_id' => null,
                'guest_token_hash' => $guestHash,
                'idempotency_key' => "conc-deadlock-{$i}",
                'payload' => $this->deliveryPayload("Buyer DL {$i}", "dl{$i}@example.com"),
            ];
        }

        $results = $this->runWorkersInParallel($workers);

        foreach ($results as $idx => $result) {
            $this->assertTrue(
                ($result['ok'] ?? false) === true,
                sprintf('Worker #%d failed unexpectedly: %s', $idx, (string) json_encode($result)),
            );
        }

        $this->assertSame(6, Inventory::query()->where('variant_id', $variantLow->id)->firstOrFail()->qty_reserved);
        $this->assertSame(6, Inventory::query()->where('variant_id', $variantHigh->id)->firstOrFail()->qty_reserved);
        $this->assertDatabaseCount('checkouts', 6);
        $this->assertDatabaseCount('orders', 6);
    }

    /**
     * Gate Test 4: Idempotency replay, payload mismatch conflict (409), and concurrent duplicate key race.
     */
    public function test_4_idempotency_replay_conflict_and_concurrent_duplicate_key(): void
    {
        [, $variant] = $this->createStoreAndVariant('IDEMP-SKU-1', 250000, 10);

        $cartService = app(CartService::class);
        $checkoutService = app(CheckoutService::class);
        $guestHash = GuestToken::hash(GuestToken::generate());
        $cartService->addItem(null, $guestHash, $variant->id, 2);

        $payload = $this->deliveryPayload('Sari Wulandari', 'sari@example.com');
        $key = 'idemp-race-key-001';
        $startAt = microtime(true) + 0.5;

        // 4 parallel processes firing exact same Idempotency-Key + same payload simultaneously
        $workers = [];
        for ($i = 1; $i <= 4; $i++) {
            $workers[] = [
                'action' => 'checkout',
                'start_at' => $startAt,
                'user_id' => null,
                'guest_token_hash' => $guestHash,
                'idempotency_key' => $key,
                'payload' => $payload,
            ];
        }

        $results = $this->runWorkersInParallel($workers);

        $okResults = array_values(array_filter($results, static fn (array $r): bool => ($r['ok'] ?? false) === true));
        $createdResults = array_values(array_filter($okResults, static fn (array $r): bool => ($r['replayed'] ?? true) === false));
        $replayedResults = array_values(array_filter($okResults, static fn (array $r): bool => ($r['replayed'] ?? false) === true));

        $this->assertCount(4, $okResults, 'All 4 duplicate-key concurrent callers must cleanly receive the checkout.');
        $this->assertCount(1, $createdResults, 'Exactly 1 caller creates the checkout.');
        $this->assertCount(3, $replayedResults, 'The remaining 3 callers receive an idempotent replay.');

        // Every successful worker must return the exact same checkout_code
        $codes = array_values(array_unique(array_column($okResults, 'checkout_code')));
        $this->assertCount(1, $codes);

        // Database must have exactly 1 checkout, 1 order, and qty_reserved = 2 (NEVER double-reserved)
        $this->assertDatabaseCount('checkouts', 1);
        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(2, Inventory::query()->where('variant_id', $variant->id)->firstOrFail()->qty_reserved);

        // Sequential replay AFTER cart is cleared still returns the original checkout
        $replayed = $checkoutService->checkout(null, $guestHash, $key, $payload);
        $this->assertTrue($replayed->replayed);
        $this->assertSame($codes[0], $replayed->checkout->code);

        // Same key with DIFFERENT payload throws IdempotencyConflictException (409)
        $differentPayload = $this->deliveryPayload('Sari Berbeda', 'sari@example.com');
        $this->expectException(IdempotencyConflictException::class);
        $checkoutService->checkout(null, $guestHash, $key, $differentPayload);
    }

    /**
     * Gate Test 5: Expired reservation release job releases main + linked addon stock and is idempotent under concurrent runs.
     */
    public function test_5_expired_reservation_release_job_is_idempotent_under_concurrent_runs(): void
    {
        [$store, $category] = $this->createStoreAndCategory();

        $ssdVariant = $this->createVariant($store, $category, 'SSD NVMe 512GB', 'EXP-SSD-512', 650000, 4);
        $bareboneVariant = $this->createVariant($store, $category, 'PC Mini i3', 'EXP-MINI-I3', 2800000, 4);

        $group = ProductAddonGroup::query()->create([
            'product_id' => $bareboneVariant->product_id,
            'name' => 'Storage',
            'is_required' => true,
            'selection_mode' => 'single',
            'sort_order' => 1,
        ]);
        $ssdAddon = ProductAddonOption::query()->create([
            'addon_group_id' => $group->id,
            'linked_variant_id' => $ssdVariant->id,
            'label' => 'SSD 512GB NVMe',
            'condition_label' => 'Baru',
            'price' => 650000,
            'weight_grams' => 80,
            'is_default' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $guestHash = GuestToken::hash(GuestToken::generate());
        app(CartService::class)->addItem(null, $guestHash, $bareboneVariant->id, 2, [$ssdAddon->id]);

        $result = app(CheckoutService::class)->checkout(
            null,
            $guestHash,
            'exp-job-key-001',
            $this->deliveryPayload('Expiry Buyer', 'exp@example.com'),
        );

        /** @var Order $order */
        $order = $result->checkout->orders->firstOrFail();

        // Force expires_at into the past
        Order::query()->whereKey($order->id)->update(['expires_at' => now()->subMinutes(5)]);

        $this->assertSame(2, Inventory::query()->where('variant_id', $bareboneVariant->id)->firstOrFail()->qty_reserved);
        $this->assertSame(2, Inventory::query()->where('variant_id', $ssdVariant->id)->firstOrFail()->qty_reserved);

        // Fire 3 concurrent ReleaseExpiredReservationsJob workers at the exact same instant
        $startAt = microtime(true) + 0.5;
        $workers = [
            ['action' => 'release_expired_job', 'start_at' => $startAt],
            ['action' => 'release_expired_job', 'start_at' => $startAt],
            ['action' => 'release_expired_job', 'start_at' => $startAt],
        ];

        $results = $this->runWorkersInParallel($workers);
        foreach ($results as $r) {
            $this->assertTrue(($r['ok'] ?? false) === true);
        }

        $order->refresh();
        $this->assertSame(OrderStatus::EXPIRED, $order->status);
        $this->assertSame(0, Inventory::query()->where('variant_id', $bareboneVariant->id)->firstOrFail()->qty_reserved);
        $this->assertSame(0, Inventory::query()->where('variant_id', $ssdVariant->id)->firstOrFail()->qty_reserved);

        // Exactly 1 transition history PENDING -> EXPIRED and 1 release movement per variant
        $this->assertSame(
            1,
            OrderStatusHistory::query()
                ->where('order_id', $order->id)
                ->where('to_status', OrderStatus::EXPIRED->value)
                ->count(),
        );
        $this->assertSame(
            2,
            StockMovement::query()
                ->where('order_id', $order->id)
                ->where('reason', 'order_expired_release')
                ->count(),
        );
    }

    /**
     * Gate Test 6: Race condition between payment confirmation (PENDING -> PAID) and expiry job
     * (PENDING -> EXPIRED) is serialized by row lock so stock is never corrupted.
     */
    public function test_6_concurrent_payment_confirmation_and_expiry_job_never_corrupt_stock(): void
    {
        [, $variant] = $this->createStoreAndVariant('RACE-PAY-EXP', 300000, 5);

        $guestHash = GuestToken::hash(GuestToken::generate());
        app(CartService::class)->addItem(null, $guestHash, $variant->id, 2);

        $result = app(CheckoutService::class)->checkout(
            null,
            $guestHash,
            'race-pay-exp-001',
            $this->deliveryPayload('Race Buyer', 'race@example.com'),
        );

        /** @var Order $order */
        $order = $result->checkout->orders->firstOrFail();
        Order::query()->whereKey($order->id)->update(['expires_at' => now()->subSeconds(5)]);

        $startAt = microtime(true) + 0.5;
        $results = $this->runWorkersInParallel([
            ['action' => 'transition_paid', 'order_id' => $order->id, 'start_at' => $startAt],
            ['action' => 'expire_order', 'order_id' => $order->id, 'start_at' => $startAt],
        ]);

        $payResult = $results[0];
        $expireResult = $results[1];

        $order->refresh();
        $inv = Inventory::query()->where('variant_id', $variant->id)->firstOrFail();

        if ($order->status === OrderStatus::PAID) {
            $this->assertTrue(($payResult['ok'] ?? false) === true);
            $this->assertTrue(($expireResult['ok'] ?? false) === true);
            $this->assertFalse((bool) ($expireResult['expired'] ?? true));
            $this->assertSame(2, $inv->qty_reserved, 'Paid order must keep stock reserved.');
            $this->assertSame(
                0,
                StockMovement::query()->where('order_id', $order->id)->where('reason', 'order_expired_release')->count(),
            );
        } else {
            $this->assertSame(OrderStatus::EXPIRED, $order->status);
            $this->assertTrue(($expireResult['ok'] ?? false) === true);
            $this->assertTrue((bool) ($expireResult['expired'] ?? false));
            $this->assertFalse(($payResult['ok'] ?? true));
            $this->assertSame(ApiErrorCode::INVALID_STATE_TRANSITION->value, $payResult['error_code'] ?? null);
            $this->assertSame(0, $inv->qty_reserved, 'Expired order must release reserved stock cleanly.');
            $this->assertSame(
                1,
                StockMovement::query()->where('order_id', $order->id)->where('reason', 'order_expired_release')->count(),
            );
        }
    }

    /**
     * Gate Test 7: Full warehouse state machine accounting (PENDING -> PAID -> PACKED -> SHIPPED),
     * cancellation release, and illegal state transition enforcement.
     */
    public function test_7_order_state_machine_stock_accounting_and_illegal_transitions(): void
    {
        [$store, $category] = $this->createStoreAndCategory();

        $ramVariant = $this->createVariant($store, $category, 'RAM 8GB', 'SM-RAM-8', 250000, 10);
        $pcVariant = $this->createVariant($store, $category, 'PC Office', 'SM-PC-1', 2500000, 10);

        $group = ProductAddonGroup::query()->create([
            'product_id' => $pcVariant->product_id,
            'name' => 'RAM',
            'is_required' => true,
            'selection_mode' => 'single',
            'sort_order' => 1,
        ]);
        $ramAddon = ProductAddonOption::query()->create([
            'addon_group_id' => $group->id,
            'linked_variant_id' => $ramVariant->id,
            'label' => 'RAM 8GB DDR4',
            'condition_label' => 'Baru',
            'price' => 250000,
            'weight_grams' => 80,
            'is_default' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $cartService = app(CartService::class);
        $checkoutService = app(CheckoutService::class);
        $lifecycle = app(OrderLifecycleService::class);

        $guestHash = GuestToken::hash(GuestToken::generate());
        $cartService->addItem(null, $guestHash, $pcVariant->id, 3, [$ramAddon->id]);

        $checkoutResult = $checkoutService->checkout(
            null,
            $guestHash,
            'sm-ship-flow-001',
            $this->deliveryPayload('Warehouse Test', 'wh@example.com'),
        );

        /** @var Order $order */
        $order = $checkoutResult->checkout->orders->firstOrFail();

        // Illegal jump PENDING -> SHIPPED must throw and keep inventory untouched
        try {
            $lifecycle->transition($order->id, OrderStatus::SHIPPED, 'store_admin');
            $this->fail('Expected InvalidStateTransitionException for PENDING -> SHIPPED.');
        } catch (InvalidStateTransitionException) {
            // expected
        }

        $this->assertSame(10, Inventory::query()->where('variant_id', $pcVariant->id)->firstOrFail()->qty_on_hand);
        $this->assertSame(3, Inventory::query()->where('variant_id', $pcVariant->id)->firstOrFail()->qty_reserved);

        // Valid warehouse lifecycle: PENDING -> PAID -> PACKED -> SHIPPED
        $lifecycle->transition($order->id, OrderStatus::PAID, 'payment_webhook');
        $lifecycle->transition($order->id, OrderStatus::PACKED, 'store_admin');

        // Still reserved prior to dispatch
        $this->assertSame(10, Inventory::query()->where('variant_id', $pcVariant->id)->firstOrFail()->qty_on_hand);
        $this->assertSame(3, Inventory::query()->where('variant_id', $pcVariant->id)->firstOrFail()->qty_reserved);

        $shipped = $lifecycle->transition($order->id, OrderStatus::SHIPPED, 'store_admin', null, 'Resi JNE-123');
        $this->assertSame(OrderStatus::SHIPPED, $shipped->status);
        $this->assertNotNull($shipped->shipped_at);

        // On SHIPPED, BOTH qty_on_hand and qty_reserved decrease atomically for BOTH main variant & linked addon
        $pcInv = Inventory::query()->where('variant_id', $pcVariant->id)->firstOrFail();
        $ramInv = Inventory::query()->where('variant_id', $ramVariant->id)->firstOrFail();

        $this->assertSame(7, $pcInv->qty_on_hand);
        $this->assertSame(0, $pcInv->qty_reserved);
        $this->assertSame(7, $ramInv->qty_on_hand);
        $this->assertSame(0, $ramInv->qty_reserved);

        $this->assertSame(
            2,
            StockMovement::query()
                ->where('order_id', $order->id)
                ->where('reason', 'order_shipped_deduct')
                ->where('delta_on_hand', -3)
                ->where('delta_reserved', -3)
                ->count(),
        );

        // Complete order -> final state blocks any further transition
        $completed = $lifecycle->transition($order->id, OrderStatus::COMPLETED, 'system');
        $this->assertSame(OrderStatus::COMPLETED, $completed->status);
        $this->assertNotNull($completed->completed_at);

        $this->expectException(InvalidStateTransitionException::class);
        $lifecycle->transition($order->id, OrderStatus::CANCELLED, 'store_admin');
    }

    /**
     * Gate Test 8 (Phase 4): Simultaneous duplicate Midtrans webhooks are serialized via lockForUpdate()
     * and payment_events unique dedup key so order transitions & events happen exactly once.
     */
    public function test_8_concurrent_duplicate_midtrans_webhooks_are_deduplicated_atomically(): void
    {
        [, $variant] = $this->createStoreAndVariant('WH-CONC-1', 180000, 5);

        $guestHash = GuestToken::hash(GuestToken::generate());
        app(CartService::class)->addItem(null, $guestHash, $variant->id, 2);

        $result = app(CheckoutService::class)->checkout(
            null,
            $guestHash,
            'wh-conc-key-001',
            $this->deliveryPayload('Webhook Race Buyer', 'whrace@example.com'),
        );

        $checkout = $result->checkout;
        /** @var Order $order */
        $order = $checkout->orders->firstOrFail();

        $externalOrderId = $checkout->code.'-M1-RACE';
        $payment = Payment::query()->create([
            'checkout_id' => $checkout->id,
            'external_order_id' => $externalOrderId,
            'provider' => PaymentProvider::MIDTRANS,
            'method' => 'snap',
            'status' => PaymentStatus::PENDING,
            'gross_amount' => $checkout->grand_total,
            'snap_token' => 'snap-race-token',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/race',
        ]);

        $serverKey = 'SB-Mid-server-conc-test-key';
        $grossAmount = '360000.00';
        $signature = hash('sha512', $externalOrderId.'200'.$grossAmount.$serverKey);

        $webhookPayload = [
            'order_id' => $externalOrderId,
            'status_code' => '200',
            'gross_amount' => $grossAmount,
            'signature_key' => $signature,
            'transaction_id' => 'txn-conc-dup-001',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'payment_type' => 'qris',
        ];

        $startAt = microtime(true) + 0.5;
        $workers = [];
        for ($i = 1; $i <= 4; $i++) {
            $workers[] = [
                'action' => 'midtrans_webhook',
                'start_at' => $startAt,
                'server_key' => $serverKey,
                'payload' => $webhookPayload,
            ];
        }

        $results = $this->runWorkersInParallel($workers);

        $okResults = array_values(array_filter($results, static fn (array $r): bool => ($r['ok'] ?? false) === true));
        $freshResults = array_values(array_filter($okResults, static fn (array $r): bool => ($r['duplicate'] ?? true) === false));
        $dupResults = array_values(array_filter($okResults, static fn (array $r): bool => ($r['duplicate'] ?? false) === true));

        $this->assertCount(4, $okResults);
        $this->assertCount(1, $freshResults, 'Exactly 1 webhook worker processes the settlement.');
        $this->assertCount(3, $dupResults, 'The remaining 3 simultaneous webhooks are deduplicated.');

        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        $this->assertSame(OrderStatus::PAID, $order->fresh()->status);
        $this->assertSame(1, PaymentEvent::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(
            1,
            OrderStatusHistory::query()
                ->where('order_id', $order->id)
                ->where('to_status', OrderStatus::PAID->value)
                ->count(),
        );
    }

    public function test_9_parallel_verification_sweeper_releases_stale_orders_once_and_preserves_fresh_ones(): void
    {
        Storage::fake('local');
        [$store, $variant] = $this->createStoreAndVariant('SWEEP-9', 200000, 10);

        [$staleOrder, $stalePayment] = $this->createAwaitingVerificationOrder(
            variant: $variant,
            qty: 3,
            key: 'sweep-stale-chk-1',
            enteredHoursAgo: 25,
        );
        [$freshOrder, $freshPayment] = $this->createAwaitingVerificationOrder(
            variant: $variant,
            qty: 2,
            key: 'sweep-fresh-chk-2',
            enteredHoursAgo: 2,
        );

        $this->assertSame(5, Inventory::query()->where('variant_id', $variant->id)->firstOrFail()->qty_reserved);

        $asOf = now()->utc()->toIso8601ZuluString();
        $startAt = microtime(true) + 0.5;
        $results = $this->runWorkersInParallel([
            ['action' => 'sweep_expired', 'as_of' => $asOf, 'start_at' => $startAt],
            ['action' => 'sweep_expired', 'as_of' => $asOf, 'start_at' => $startAt],
        ]);

        $totalReleased = array_sum(array_map(static fn (array $r): int => (int) ($r['released'] ?? 0), $results));
        $this->assertSame(1, $totalReleased, 'Exactly 1 stale awaiting_verification order is cancelled.');

        $this->assertSame(OrderStatus::CANCELLED, $staleOrder->fresh()->status);
        $this->assertSame(PaymentStatus::EXPIRED, $stalePayment->fresh()->status);
        $this->assertSame(OrderStatus::AWAITING_VERIFICATION, $freshOrder->fresh()->status);
        $this->assertSame(PaymentStatus::PENDING, $freshPayment->fresh()->status);

        $inventory = Inventory::query()->where('variant_id', $variant->id)->firstOrFail();
        $this->assertSame(2, $inventory->qty_reserved, 'Only the fresh order keeps its 2 reserved units.');
        $this->assertSame(
            1,
            StockMovement::query()->where('order_id', $staleOrder->id)->where('reason', 'order_cancelled_release')->count(),
        );
    }

    public function test_10_parallel_verification_sweeper_races_admin_approve_with_single_consistent_winner(): void
    {
        Storage::fake('local');
        [$store, $variant] = $this->createStoreAndVariant('RACE-VER-10', 220000, 6);
        $admin = User::factory()->create();

        [$order, $payment] = $this->createAwaitingVerificationOrder(
            variant: $variant,
            qty: 2,
            key: 'race-sweep-approve-001',
            enteredHoursAgo: 25,
        );

        $asOf = now()->utc()->toIso8601ZuluString();
        $startAt = microtime(true) + 0.5;
        $results = $this->runWorkersInParallel([
            ['action' => 'sweep_expired', 'as_of' => $asOf, 'start_at' => $startAt],
            [
                'action' => 'verify_manual_payment',
                'store_id' => $store->id,
                'payment_id' => $payment->id,
                'decision' => 'approve',
                'admin_id' => $admin->id,
                'start_at' => $startAt,
            ],
        ]);

        $this->assertCount(2, $results);

        $finalOrder = $order->fresh();
        $finalPayment = $payment->fresh();
        $finalReserved = Inventory::query()->where('variant_id', $variant->id)->firstOrFail()->qty_reserved;

        $approveWon = $finalOrder->status === OrderStatus::PAID
            && $finalPayment->status === PaymentStatus::PAID
            && $finalReserved === 2;

        $sweeperWon = $finalOrder->status === OrderStatus::CANCELLED
            && $finalPayment->status === PaymentStatus::EXPIRED
            && $finalReserved === 0;

        $this->assertTrue(
            $approveWon xor $sweeperWon,
            sprintf(
                'State must match a single winner cleanly (order=%s, payment=%s, reserved=%d).',
                $finalOrder->status->value,
                $finalPayment->status->value,
                $finalReserved,
            ),
        );
    }

    public function test_11_parallel_payment_paths_follow_canonical_locks_without_deadlocks(): void
    {
        [$store, $variant] = $this->createStoreAndVariant('LOCK-P4-11', 240000, 10);
        $admin = User::factory()->create();

        // Part A: verifyManualPayment (reject) vs uploadManualProof
        [$orderA, $paymentA, $accessTokenA] = $this->createAwaitingVerificationOrder(
            variant: $variant,
            qty: 1,
            key: 'lock-order-manual-001',
            enteredHoursAgo: 1,
        );

        $startA = microtime(true) + 0.5;
        $resultsA = $this->runWorkersInParallel([
            [
                'action' => 'verify_manual_payment',
                'store_id' => $store->id,
                'payment_id' => $paymentA->id,
                'decision' => 'reject',
                'admin_id' => $admin->id,
                'note' => 'Resi buram.',
                'start_at' => $startA,
            ],
            [
                'action' => 'upload_manual_proof',
                'checkout_code' => $orderA->checkout->code,
                'guest_access_token' => $accessTokenA,
                'start_at' => $startA,
            ],
        ]);

        foreach ($resultsA as $res) {
            if (($res['ok'] ?? false) === true && ! empty($res['proof_path'])) {
                Storage::disk('local')->delete((string) $res['proof_path']);
            }
            if (($res['ok'] ?? false) === false) {
                $this->assertNotSame(
                    ApiErrorCode::INTERNAL_ERROR->value,
                    $res['error_code'] ?? null,
                    'No unhandled deadlock or 500 error allowed: '.($res['message'] ?? ''),
                );
            }
        }
        if (is_string($paymentA->proof_path) && $paymentA->proof_path !== '') {
            Storage::disk('local')->delete($paymentA->proof_path);
        }

        // Part B: handleMidtransWebhook vs initiateMidtransPayment (force_retry = true)
        $guestHash = GuestToken::hash(GuestToken::generate());
        app(CartService::class)->addItem(null, $guestHash, $variant->id, 1);
        $checkoutResult = app(CheckoutService::class)->checkout(
            user: null,
            guestTokenHash: $guestHash,
            idempotencyKey: 'lock-order-midtrans-001',
            payload: $this->deliveryPayload('Roni', 'roni@example.com'),
        );
        $checkoutB = $checkoutResult->checkout;
        $externalOrderId = $checkoutB->code.'-M1-LOCK';
        $paymentB = Payment::query()->create([
            'checkout_id' => $checkoutB->id,
            'external_order_id' => $externalOrderId,
            'provider' => PaymentProvider::MIDTRANS,
            'method' => 'snap',
            'status' => PaymentStatus::PENDING,
            'gross_amount' => $checkoutB->grand_total,
            'snap_token' => 'snap-initial-lock',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/lock',
        ]);

        $serverKey = 'conc-lock-key';
        $grossAmount = number_format((float) $checkoutB->grand_total, 2, '.', '');
        $signature = hash('sha512', $externalOrderId.'200'.$grossAmount.$serverKey);

        $startB = microtime(true) + 0.5;
        $resultsB = $this->runWorkersInParallel([
            [
                'action' => 'midtrans_webhook',
                'server_key' => $serverKey,
                'payload' => [
                    'order_id' => $externalOrderId,
                    'status_code' => '200',
                    'gross_amount' => $grossAmount,
                    'signature_key' => $signature,
                    'transaction_id' => 'txn-lock-001',
                    'transaction_status' => 'settlement',
                    'fraud_status' => 'accept',
                    'payment_type' => 'qris',
                ],
                'start_at' => $startB,
            ],
            [
                'action' => 'initiate_midtrans',
                'checkout_code' => $checkoutB->code,
                'guest_access_token' => (string) $checkoutResult->guestAccessToken,
                'force_retry' => true,
                'start_at' => $startB,
            ],
        ]);

        foreach ($resultsB as $res) {
            if (($res['ok'] ?? false) === false) {
                $this->assertNotSame(
                    ApiErrorCode::INTERNAL_ERROR->value,
                    $res['error_code'] ?? null,
                    'No unhandled deadlock or 500 error allowed: '.($res['message'] ?? ''),
                );
            }
        }

        // Webhook settlement always completes consistently; force_retry either created before settlement or saw PAID and threw 409.
        $this->assertSame(PaymentStatus::PAID, $paymentB->fresh()->status);
        $this->assertSame(OrderStatus::PAID, $checkoutB->orders->firstOrFail()->fresh()->status);
    }

    /**
     * @return array{Order, Payment, string}
     */
    private function createAwaitingVerificationOrder(
        ProductVariant $variant,
        int $qty,
        string $key,
        int $enteredHoursAgo,
    ): array {
        $guestHash = GuestToken::hash(GuestToken::generate());
        app(CartService::class)->addItem(null, $guestHash, $variant->id, $qty);
        $checkoutResult = app(CheckoutService::class)->checkout(
            user: null,
            guestTokenHash: $guestHash,
            idempotencyKey: $key,
            payload: $this->deliveryPayload('Budi Verifikasi', 'budi@example.com'),
        );

        $checkout = $checkoutResult->checkout;
        $order = $checkout->orders->firstOrFail();
        $accessToken = (string) $checkoutResult->guestAccessToken;

        $payment = Payment::query()->create([
            'checkout_id' => $checkout->id,
            'external_order_id' => $checkout->code.'-T1',
            'provider' => PaymentProvider::MANUAL_TRANSFER,
            'method' => 'bank_transfer',
            'status' => PaymentStatus::PENDING,
            'gross_amount' => $checkout->grand_total,
            'proof_path' => 'payment-proofs/'.$checkout->code.'/conc-test-proof.png',
        ]);

        app(OrderLifecycleService::class)->transition(
            orderId: $order->id,
            targetStatus: OrderStatus::AWAITING_VERIFICATION,
            actorType: 'guest',
            note: 'Bukti transfer test konkurensi.',
        );

        OrderStatusHistory::query()
            ->where('order_id', $order->id)
            ->where('to_status', OrderStatus::AWAITING_VERIFICATION->value)
            ->update(['created_at' => now()->subHours($enteredHoursAgo)]);

        return [$order->fresh('checkout'), $payment->fresh(), $accessToken];
    }

    /**
     * @return array{Store, Category}
     */
    private function createStoreAndCategory(): array
    {
        $store = Store::query()->create([
            'name' => 'Toko Uji Konkurensi',
            'slug' => 'toko-uji-konkurensi',
            'status' => StoreStatus::ACTIVE,
            'origin_destination_code' => '151',
            'supports_pickup' => false,
            'is_default' => true,
        ]);

        $category = Category::query()->create([
            'name' => 'Komponen PC',
            'slug' => 'komponen-pc',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        return [$store, $category];
    }

    /**
     * @return array{Store, ProductVariant}
     */
    private function createStoreAndVariant(string $sku, int $price, int $stock): array
    {
        [$store, $category] = $this->createStoreAndCategory();
        $variant = $this->createVariant($store, $category, 'Produk Uji '.$sku, $sku, $price, $stock);

        return [$store, $variant];
    }

    private function createVariant(
        Store $store,
        Category $category,
        string $name,
        string $sku,
        int $price,
        int $stock,
    ): ProductVariant {
        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => $name,
            'slug' => strtolower($sku),
            'is_active' => true,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'store_id' => $store->id,
            'sku' => $sku,
            'is_default' => true,
            'price' => $price,
            'weight_grams' => 500,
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
                'address_line' => 'Jl. Merdeka No. 10',
                'province' => 'DKI Jakarta',
                'city' => 'Jakarta Pusat',
                'district' => 'Gambir',
                'postal_code' => '10110',
                'destination_code' => '151',
            ],
        ];
    }

    /**
     * Spawn real parallel PHP processes against the committed MariaDB test database.
     *
     * @param  list<array<string, mixed>>  $jobs
     * @return list<array<string, mixed>>
     */
    private function runWorkersInParallel(array $jobs): array
    {
        $workerScript = base_path('tests/Concurrency/worker.php');
        $dbConfig = config('database.connections.mariadb');

        $env = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mariadb',
            'DB_HOST' => (string) ($dbConfig['host'] ?? '127.0.0.1'),
            'DB_PORT' => (string) ($dbConfig['port'] ?? '3306'),
            'DB_DATABASE' => (string) ($dbConfig['database'] ?? 'icl_commerce_test'),
            'DB_USERNAME' => (string) ($dbConfig['username'] ?? ''),
            'DB_PASSWORD' => (string) ($dbConfig['password'] ?? ''),
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'SESSION_DRIVER' => 'array',
            'MAIL_MAILER' => 'array',
        ];

        /** @var list<Process> $processes */
        $processes = [];
        foreach ($jobs as $job) {
            $process = new Process(
                [PHP_BINARY, $workerScript, json_encode($job, JSON_THROW_ON_ERROR)],
                base_path(),
                $env,
            );
            $process->setTimeout(30);
            $process->start();
            $processes[] = $process;
        }

        $results = [];
        foreach ($processes as $index => $process) {
            $process->wait();

            $stdout = trim($process->getOutput());
            $stderr = trim($process->getErrorOutput());
            $this->assertTrue(
                $process->isSuccessful(),
                sprintf('Worker #%d crashed (exit %d). Stdout: %s | Stderr: %s', $index, (int) $process->getExitCode(), $stdout, $stderr),
            );

            $decoded = json_decode($stdout, true);
            $this->assertIsArray(
                $decoded,
                sprintf('Worker #%d returned invalid JSON. Stdout: %s | Stderr: %s', $index, $stdout, $stderr),
            );

            $results[] = $decoded;
        }

        return $results;
    }
}
