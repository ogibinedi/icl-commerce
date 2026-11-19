<?php

namespace App\Services;

use App\Enums\FulfillmentType;
use App\Enums\OrderStatus;
use App\Enums\StoreStatus;
use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidStateTransitionException;
use App\Exceptions\ShippingQuoteChangedException;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Checkout;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemAddon;
use App\Models\OrderStatusHistory;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Repositories\Contracts\CartRepositoryContract;
use App\Repositories\Contracts\CheckoutRepositoryContract;
use App\Repositories\Contracts\InventoryRepositoryContract;
use App\Repositories\Contracts\OrderRepositoryContract;
use App\Support\CheckoutResult;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(
        private readonly CartRepositoryContract $carts,
        private readonly CheckoutRepositoryContract $checkouts,
        private readonly OrderRepositoryContract $orders,
        private readonly InventoryRepositoryContract $inventories,
        private readonly CartService $cartService,
        private readonly OrderLifecycleService $orderLifecycle,
        private readonly ShippingService $shippingService,
        private readonly OrderNotificationService $notifications,
    ) {}

    /**
     * Execute an atomic, idempotent checkout with canonical variant_id ASC stock reservation.
     *
     * @param  array<string, mixed>  $payload
     */
    public function checkout(
        ?User $user,
        ?string $guestTokenHash,
        string $idempotencyKey,
        array $payload,
    ): CheckoutResult {
        $fulfillmentType = FulfillmentType::from((string) ($payload['fulfillment_type'] ?? FulfillmentType::DELIVERY->value));
        $customerSnapshot = $this->buildCustomerSnapshot($payload['customer'] ?? []);
        $addressSnapshot = $this->resolveAddressSnapshot($user, $fulfillmentType, $payload);
        $storeNotes = $this->normalizeStoreNotes($payload['store_notes'] ?? []);
        $shippingSelections = $this->normalizeShippingSelections($payload['shipping_selections'] ?? []);

        $actorScope = Checkout::resolveActorScope($user?->id, $guestTokenHash);

        $requestHash = $this->computeRequestHash(
            $user,
            $guestTokenHash,
            $fulfillmentType,
            $customerSnapshot,
            isset($payload['address_id']) ? (int) $payload['address_id'] : null,
            $addressSnapshot,
            $storeNotes,
            $shippingSelections,
        );

        $existing = $this->checkouts->findByActorAndIdempotencyKey($actorScope, $idempotencyKey);
        if ($existing !== null) {
            return $this->resolveIdempotentReplay($existing, $requestHash);
        }

        if ($shippingSelections !== []) {
            if ($fulfillmentType !== FulfillmentType::DELIVERY) {
                throw ValidationException::withMessages([
                    'shipping_selections' => ['Pilihan kurir hanya berlaku untuk pengiriman delivery.'],
                ]);
            }

            if (trim((string) ($addressSnapshot['destination_code'] ?? '')) === '') {
                throw ValidationException::withMessages([
                    'address.destination_code' => ['Kode tujuan pengiriman wajib diisi saat memilih layanan kurir.'],
                ]);
            }
        }

        $cart = $this->findCartForActor($user, $guestTokenHash);
        if ($cart === null) {
            throw ValidationException::withMessages([
                'cart' => ['Keranjang belanja Anda masih kosong.'],
            ]);
        }

        $preResolvedQuotes = $shippingSelections !== []
            ? $this->preResolveShippingQuotes($cart, (string) ($addressSnapshot['destination_code'] ?? ''), $shippingSelections)
            : [];

        $rawGuestAccessToken = $user === null ? bin2hex(random_bytes(24)) : null;
        $guestAccessTokenHash = $rawGuestAccessToken !== null ? hash('sha256', $rawGuestAccessToken) : null;

        try {
            $checkout = DB::transaction(function () use (
                $cart,
                $user,
                $guestTokenHash,
                $guestAccessTokenHash,
                $actorScope,
                $idempotencyKey,
                $requestHash,
                $fulfillmentType,
                $customerSnapshot,
                $addressSnapshot,
                $storeNotes,
                $shippingSelections,
                $preResolvedQuotes
            ): ?Checkout {
                // Lock the cart row first to serialize concurrent checkouts from the same cart
                // without acquiring any gap lock on checkouts.idempotency_key.
                Cart::query()->whereKey($cart->id)->lockForUpdate()->first();

                // Current-read cart items so a second concurrent request immediately sees cleared items.
                $items = CartItem::query()
                    ->where('cart_id', $cart->id)
                    ->lockForUpdate()
                    ->with([
                        'variant.inventory',
                        'variant.optionValues.attribute',
                        'variant.optionValues.option',
                        'variant.product.store',
                        'variant.product.addonGroups.options.linkedVariant.inventory',
                        'addons.addonOption.group',
                        'addons.addonOption.linkedVariant.inventory',
                    ])
                    ->orderBy('id')
                    ->get();

                if ($items->isEmpty()) {
                    return null;
                }

                $prepared = $this->validateAndPrepareOrderPlan($items, $fulfillmentType);

                $destinationCode = trim((string) ($addressSnapshot['destination_code'] ?? ''));
                $storeShipping = [];
                $checkoutGrandTotal = $prepared['grand_total'];

                if ($shippingSelections !== []) {
                    if (count($shippingSelections) !== count($prepared['stores'])) {
                        throw ValidationException::withMessages([
                            'shipping_selections' => ['Pilihan kurir harus sesuai dengan setiap toko di keranjang.'],
                        ]);
                    }

                    foreach ($prepared['stores'] as $storeId => $storePlan) {
                        if (! isset($shippingSelections[$storeId])) {
                            throw ValidationException::withMessages([
                                "shipping_selections.{$storeId}" => ["Pilihan kurir untuk toko {$storePlan['store']->name} belum dipilih."],
                            ]);
                        }

                        $weightGrams = max(1, $storePlan['total_weight_grams']);
                        $quote = $preResolvedQuotes[$storeId] ?? null;

                        if ($quote === null || $quote['weight_grams'] !== $weightGrams) {
                            throw new ShippingQuoteChangedException(
                                details: [
                                    'store_id' => $storeId,
                                    'expected_weight_grams' => $quote['weight_grams'] ?? null,
                                    'actual_weight_grams' => $weightGrams,
                                ],
                            );
                        }

                        $storeShipping[$storeId] = $quote;
                        $checkoutGrandTotal += $quote['cost'];
                    }
                }

                // Canonical locking order: strictly variant_id ASC across both main variants & linked addons.
                foreach ($prepared['required_by_variant'] as $variantId => $qtyNeeded) {
                    if (! $this->inventories->reserveStock($variantId, $qtyNeeded)) {
                        $current = $this->inventories->findByVariantId($variantId);

                        throw new InsufficientStockException(
                            'Stok beberapa item tidak mencukupi.',
                            [[
                                'variant_id' => $variantId,
                                'sku' => $prepared['sku_by_variant'][$variantId] ?? null,
                                'requested' => $qtyNeeded,
                                'available' => $current?->availableQty() ?? 0,
                            ]],
                        );
                    }
                }

                $now = now();
                $ttlMinutes = max(1, (int) config('commerce.checkout.ttl_minutes', 60));
                $expiresAt = $now->copy()->addMinutes($ttlMinutes);

                $checkout = Checkout::query()->create([
                    'code' => $this->generateCode('CHK'),
                    'user_id' => $user?->id,
                    'guest_token_hash' => $user === null ? $guestTokenHash : null,
                    'guest_access_token_hash' => $guestAccessTokenHash,
                    'actor_scope' => $actorScope,
                    'idempotency_key' => $idempotencyKey,
                    'request_hash' => $requestHash,
                    'grand_total' => $checkoutGrandTotal,
                    'customer_snapshot' => $customerSnapshot,
                    'address_snapshot' => $addressSnapshot,
                    'expires_at' => $expiresAt,
                ]);

                $actorType = $user !== null ? 'customer' : 'guest';

                foreach ($prepared['stores'] as $storeId => $storePlan) {
                    $quote = $storeShipping[$storeId] ?? null;
                    $shippingCost = $quote !== null ? $quote['cost'] : 0;

                    $order = Order::query()->create([
                        'checkout_id' => $checkout->id,
                        'store_id' => $storeId,
                        'user_id' => $user?->id,
                        'code' => $this->generateCode('ORD'),
                        'fulfillment_type' => $fulfillmentType,
                        'status' => OrderStatus::PENDING,
                        'subtotal' => $storePlan['subtotal'],
                        'shipping_cost' => $shippingCost,
                        'total' => $storePlan['subtotal'] + $shippingCost,
                        'courier_snapshot' => $quote,
                        'address_snapshot' => $addressSnapshot,
                        'expires_at' => $expiresAt,
                    ]);

                    if ($quote !== null) {
                        Shipment::query()->create([
                            'order_id' => $order->id,
                            'courier' => $quote['courier'],
                            'service' => $quote['service'],
                            'etd_days' => $quote['etd_days'] !== '' ? $quote['etd_days'] : null,
                            'status' => 'pending',
                        ]);
                    }

                    OrderStatusHistory::query()->create([
                        'order_id' => $order->id,
                        'from_status' => null,
                        'to_status' => OrderStatus::PENDING->value,
                        'actor_type' => $actorType,
                        'actor_id' => $user?->id,
                        'note' => $storeNotes[$storeId] ?? 'Pesanan dibuat melalui checkout.',
                        'created_at' => $now,
                    ]);

                    foreach ($storePlan['lines'] as $line) {
                        /** @var OrderItem $orderItem */
                        $orderItem = OrderItem::query()->create([
                            'order_id' => $order->id,
                            'variant_id' => $line['variant_id'],
                            'sku_snapshot' => $line['sku_snapshot'],
                            'product_name_snapshot' => $line['product_name_snapshot'],
                            'attributes_snapshot' => $line['attributes_snapshot'],
                            'price_snapshot' => $line['price_snapshot'],
                            'weight_grams_snapshot' => $line['weight_grams_snapshot'],
                            'qty' => $line['qty'],
                            'subtotal' => $line['subtotal'],
                            'note' => $line['note'],
                        ]);

                        foreach ($line['addons'] as $addonLine) {
                            OrderItemAddon::query()->create([
                                'order_item_id' => $orderItem->id,
                                'addon_option_id' => $addonLine['addon_option_id'],
                                'linked_variant_id' => $addonLine['linked_variant_id'],
                                'group_name_snapshot' => $addonLine['group_name_snapshot'],
                                'label_snapshot' => $addonLine['label_snapshot'],
                                'condition_label_snapshot' => $addonLine['condition_label_snapshot'],
                                'sku_snapshot' => $addonLine['sku_snapshot'],
                                'price_snapshot' => $addonLine['price_snapshot'],
                                'weight_grams_snapshot' => $addonLine['weight_grams_snapshot'],
                                'qty' => $addonLine['qty'],
                                'subtotal' => $addonLine['subtotal'],
                            ]);
                        }
                    }

                    // Append-only stock movement entries in canonical variant_id ASC order.
                    foreach ($storePlan['reserved_by_variant'] as $variantId => $reservedQty) {
                        StockMovement::query()->create([
                            'store_id' => $storeId,
                            'variant_id' => $variantId,
                            'order_id' => $order->id,
                            'actor_id' => $user?->id,
                            'delta_on_hand' => 0,
                            'delta_reserved' => $reservedQty,
                            'reason' => 'checkout_reserve',
                            'note' => "Reservasi stok checkout pesanan {$order->code}.",
                            'created_at' => $now,
                        ]);
                    }
                }

                $this->carts->clearItems($cart);

                return $checkout;
            }, 3);
        } catch (QueryException $e) {
            if ($this->isDuplicateIdempotencyKeyException($e)) {
                $existingAfterRace = $this->checkouts->findByActorAndIdempotencyKey($actorScope, $idempotencyKey);
                if ($existingAfterRace !== null) {
                    return $this->resolveIdempotentReplay($existingAfterRace, $requestHash);
                }
            }

            throw $e;
        }

        if ($checkout === null) {
            // Cart was emptied while waiting for lock; check if a concurrent request with the same key committed.
            $existingAfterWait = $this->checkouts->findByActorAndIdempotencyKey($actorScope, $idempotencyKey);
            if ($existingAfterWait !== null) {
                return $this->resolveIdempotentReplay($existingAfterWait, $requestHash);
            }

            throw ValidationException::withMessages([
                'cart' => ['Keranjang belanja Anda masih kosong.'],
            ]);
        }

        $loadedCheckout = $this->checkouts->loadDetails($checkout);
        $this->notifications->notifyCheckoutCreated($loadedCheckout);

        return new CheckoutResult(
            checkout: $loadedCheckout,
            replayed: false,
            guestAccessToken: $rawGuestAccessToken,
        );
    }

    public function getAuthorizedCheckout(
        string $code,
        ?User $user,
        ?string $guestTokenHash,
        ?string $rawGuestAccessToken,
    ): Checkout {
        $checkout = $this->checkouts->findByCode($code);
        if ($checkout === null || ! $this->canAccessCheckout($checkout, $user, $guestTokenHash, $rawGuestAccessToken)) {
            abort(404, 'Checkout tidak ditemukan.');
        }

        return $this->checkouts->loadDetails($checkout);
    }

    public function paginateUserOrders(User $user, ?OrderStatus $status = null, int $perPage = 15): LengthAwarePaginator
    {
        return $this->orders->paginateForUser($user->id, $status, min(max($perPage, 1), 50));
    }

    public function getAuthorizedOrder(
        string $code,
        ?User $user,
        ?string $guestTokenHash,
        ?string $rawGuestAccessToken,
    ): Order {
        $order = $this->orders->findByCode($code);
        if ($order === null) {
            abort(404, 'Pesanan tidak ditemukan.');
        }

        $order->loadMissing('checkout');
        if (! $this->canAccessOrder($order, $user, $guestTokenHash, $rawGuestAccessToken)) {
            abort(404, 'Pesanan tidak ditemukan.');
        }

        return $this->orders->loadDetails($order);
    }

    public function cancelPendingOrderByBuyer(
        string $code,
        ?User $user,
        ?string $guestTokenHash,
        ?string $rawGuestAccessToken,
        ?string $reason = null,
    ): Order {
        $order = $this->getAuthorizedOrder($code, $user, $guestTokenHash, $rawGuestAccessToken);

        if ($order->status !== OrderStatus::PENDING) {
            throw new InvalidStateTransitionException($order->status, OrderStatus::CANCELLED);
        }

        return $this->orderLifecycle->transition(
            orderId: $order->id,
            targetStatus: OrderStatus::CANCELLED,
            actorType: $user !== null ? 'customer' : 'guest',
            actorId: $user?->id,
            note: $reason !== null && trim($reason) !== '' ? trim($reason) : 'Pesanan dibatalkan oleh pembeli.',
        );
    }

    public function confirmOrderDeliveryByBuyer(
        string $code,
        ?User $user,
        ?string $guestTokenHash,
        ?string $rawGuestAccessToken,
    ): Order {
        $order = $this->getAuthorizedOrder($code, $user, $guestTokenHash, $rawGuestAccessToken);

        if ($order->status !== OrderStatus::SHIPPED) {
            throw new InvalidStateTransitionException($order->status, OrderStatus::COMPLETED);
        }

        return $this->orderLifecycle->transition(
            orderId: $order->id,
            targetStatus: OrderStatus::COMPLETED,
            actorType: $user !== null ? 'customer' : 'guest',
            actorId: $user?->id,
            note: 'Pesanan dikonfirmasi selesai diterima oleh pembeli.',
        );
    }

    private function resolveIdempotentReplay(Checkout $existing, string $requestHash): CheckoutResult
    {
        if (! hash_equals($existing->request_hash, $requestHash)) {
            throw new IdempotencyConflictException;
        }

        return new CheckoutResult(
            checkout: $this->checkouts->loadDetails($existing),
            replayed: true,
            guestAccessToken: null,
        );
    }

    private function canAccessCheckout(
        Checkout $checkout,
        ?User $user,
        ?string $guestTokenHash,
        ?string $rawGuestAccessToken,
    ): bool {
        if ($user !== null && $checkout->user_id !== null && $checkout->user_id === $user->id) {
            return true;
        }

        if (
            $rawGuestAccessToken !== null
            && $rawGuestAccessToken !== ''
            && $checkout->guest_access_token_hash !== null
            && hash_equals($checkout->guest_access_token_hash, hash('sha256', $rawGuestAccessToken))
        ) {
            return true;
        }

        if (
            $guestTokenHash !== null
            && $guestTokenHash !== ''
            && $checkout->guest_token_hash !== null
            && hash_equals($checkout->guest_token_hash, $guestTokenHash)
        ) {
            return true;
        }

        return false;
    }

    private function canAccessOrder(
        Order $order,
        ?User $user,
        ?string $guestTokenHash,
        ?string $rawGuestAccessToken,
    ): bool {
        if ($user !== null && $order->user_id !== null && $order->user_id === $user->id) {
            return true;
        }

        if ($order->checkout !== null) {
            return $this->canAccessCheckout($order->checkout, $user, $guestTokenHash, $rawGuestAccessToken);
        }

        return false;
    }

    private function findCartForActor(?User $user, ?string $guestTokenHash): ?Cart
    {
        if ($user !== null) {
            return $this->carts->findByUserId($user->id);
        }

        if ($guestTokenHash !== null && $guestTokenHash !== '') {
            return $this->carts->findByGuestTokenHash($guestTokenHash);
        }

        return null;
    }

    /**
     * @param  Collection<int, CartItem>  $items
     * @return array{
     *     grand_total: int,
     *     required_by_variant: array<int, int>,
     *     sku_by_variant: array<int, string>,
     *     stores: array<int, array{
     *         subtotal: int,
     *         reserved_by_variant: array<int, int>,
     *         lines: list<array<string, mixed>>,
     *     }>,
     * }
     */
    private function validateAndPrepareOrderPlan(Collection $items, FulfillmentType $fulfillmentType): array
    {
        /** @var array<int, int> $requiredByVariant */
        $requiredByVariant = [];
        /** @var array<int, string> $skuByVariant */
        $skuByVariant = [];
        /** @var array<int, array{store: Store, subtotal: int, total_weight_grams: int, reserved_by_variant: array<int, int>, lines: list<array<string, mixed>>}> $stores */
        $stores = [];
        $grandTotal = 0;

        foreach ($items as $item) {
            /** @var ?ProductVariant $variant */
            $variant = $item->variant;
            if (
                $variant === null
                || ! $variant->is_active
                || $variant->product === null
                || ! $variant->product->is_active
                || $variant->product->store === null
                || $variant->product->store->status !== StoreStatus::ACTIVE
            ) {
                throw ValidationException::withMessages([
                    'cart' => ['Terdapat produk atau varian di keranjang yang sudah tidak tersedia.'],
                ]);
            }

            $store = $variant->product->store;
            if ($fulfillmentType === FulfillmentType::PICKUP && ! $store->supports_pickup) {
                throw ValidationException::withMessages([
                    'fulfillment_type' => ["Toko {$store->name} belum mendukung pengambilan di toko."],
                ]);
            }

            $addonIds = $item->addons
                ->pluck('addon_option_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();
            $validatedAddons = $this->cartService->validateAddonOptions($variant, $addonIds);

            $storeId = $store->id;
            if (! isset($stores[$storeId])) {
                $stores[$storeId] = [
                    'store' => $store,
                    'subtotal' => 0,
                    'total_weight_grams' => 0,
                    'reserved_by_variant' => [],
                    'lines' => [],
                ];
            }

            $requiredByVariant[$variant->id] = ($requiredByVariant[$variant->id] ?? 0) + $item->qty;
            $skuByVariant[$variant->id] = $variant->sku;
            $stores[$storeId]['reserved_by_variant'][$variant->id] = ($stores[$storeId]['reserved_by_variant'][$variant->id] ?? 0) + $item->qty;

            $addonLines = [];
            $addonsUnitPrice = 0;
            $addonsUnitWeight = 0;

            foreach ($validatedAddons as $addonOption) {
                $addonsUnitPrice += $addonOption->price;
                $addonsUnitWeight += $addonOption->weight_grams;
                $linkedVariant = $addonOption->linkedVariant;

                if ($addonOption->linked_variant_id !== null) {
                    $linkedId = $addonOption->linked_variant_id;
                    $requiredByVariant[$linkedId] = ($requiredByVariant[$linkedId] ?? 0) + $item->qty;
                    if ($linkedVariant !== null) {
                        $skuByVariant[$linkedId] = $linkedVariant->sku;
                    }
                    $stores[$storeId]['reserved_by_variant'][$linkedId] = ($stores[$storeId]['reserved_by_variant'][$linkedId] ?? 0) + $item->qty;
                }

                $addonLines[] = [
                    'addon_option_id' => $addonOption->id,
                    'linked_variant_id' => $addonOption->linked_variant_id,
                    'group_name_snapshot' => $addonOption->group?->name ?? 'Tambahan',
                    'label_snapshot' => $addonOption->label,
                    'condition_label_snapshot' => $addonOption->condition_label,
                    'sku_snapshot' => $linkedVariant?->sku,
                    'price_snapshot' => $addonOption->price,
                    'weight_grams_snapshot' => $addonOption->weight_grams,
                    'qty' => $item->qty,
                    'subtotal' => $addonOption->price * $item->qty,
                ];
            }

            $lineSubtotal = ($variant->price + $addonsUnitPrice) * $item->qty;
            $chargeableWeight = Money::chargeableWeightGrams(
                $variant->weight_grams,
                $variant->length_cm,
                $variant->width_cm,
                $variant->height_cm,
            );

            $stores[$storeId]['subtotal'] += $lineSubtotal;
            $stores[$storeId]['total_weight_grams'] += ($chargeableWeight + $addonsUnitWeight) * $item->qty;
            $grandTotal += $lineSubtotal;

            $stores[$storeId]['lines'][] = [
                'variant_id' => $variant->id,
                'sku_snapshot' => $variant->sku,
                'product_name_snapshot' => $variant->product->name,
                'attributes_snapshot' => $this->buildVariantAttributesSnapshot($variant),
                'price_snapshot' => $variant->price,
                'weight_grams_snapshot' => $chargeableWeight,
                'qty' => $item->qty,
                'subtotal' => $lineSubtotal,
                'note' => $item->note,
                'addons' => $addonLines,
            ];
        }

        // Canonical ascending ordering guarantees deadlock-free lock acquisition on MariaDB.
        ksort($requiredByVariant, SORT_NUMERIC);
        ksort($stores, SORT_NUMERIC);
        foreach ($stores as &$storePlan) {
            ksort($storePlan['reserved_by_variant'], SORT_NUMERIC);
        }
        unset($storePlan);

        return [
            'grand_total' => $grandTotal,
            'required_by_variant' => $requiredByVariant,
            'sku_by_variant' => $skuByVariant,
            'stores' => $stores,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function buildVariantAttributesSnapshot(ProductVariant $variant): array
    {
        if (is_array($variant->attributes_snapshot) && $variant->attributes_snapshot !== []) {
            $result = [];
            foreach ($variant->attributes_snapshot as $key => $val) {
                $result[(string) $key] = (string) $val;
            }

            return $result;
        }

        $result = [];
        foreach ($variant->optionValues as $ov) {
            if ($ov->attribute !== null && $ov->option !== null) {
                $result[$ov->attribute->code] = $ov->option->value;
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $customer
     * @return array{name: string, email: string, phone: string}
     */
    private function buildCustomerSnapshot(array $customer): array
    {
        return [
            'name' => trim((string) ($customer['name'] ?? '')),
            'email' => strtolower(trim((string) ($customer['email'] ?? ''))),
            'phone' => trim((string) ($customer['phone'] ?? '')),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return ?array{
     *     recipient_name: string,
     *     phone: string,
     *     address_line: string,
     *     province: string,
     *     city: string,
     *     district: ?string,
     *     postal_code: string,
     *     destination_code: ?string,
     * }
     */
    private function resolveAddressSnapshot(?User $user, FulfillmentType $fulfillmentType, array $payload): ?array
    {
        if ($fulfillmentType === FulfillmentType::PICKUP) {
            return null;
        }

        if (isset($payload['address_id']) && $payload['address_id'] !== null) {
            if ($user === null) {
                throw ValidationException::withMessages([
                    'address_id' => ['Alamat tersimpan hanya tersedia untuk pengguna yang masuk.'],
                ]);
            }

            $saved = Address::query()
                ->whereKey((int) $payload['address_id'])
                ->where('user_id', $user->id)
                ->first();

            if ($saved === null) {
                throw ValidationException::withMessages([
                    'address_id' => ['Alamat pengiriman tidak ditemukan.'],
                ]);
            }

            return [
                'recipient_name' => $saved->recipient_name,
                'phone' => $saved->phone,
                'address_line' => $saved->address_line,
                'province' => $saved->province,
                'city' => $saved->city,
                'district' => $saved->district,
                'postal_code' => $saved->postal_code,
                'destination_code' => $saved->destination_code,
            ];
        }

        /** @var array<string, mixed> $address */
        $address = $payload['address'] ?? [];

        return [
            'recipient_name' => trim((string) ($address['recipient_name'] ?? '')),
            'phone' => trim((string) ($address['phone'] ?? '')),
            'address_line' => trim((string) ($address['address_line'] ?? '')),
            'province' => trim((string) ($address['province'] ?? '')),
            'city' => trim((string) ($address['city'] ?? '')),
            'district' => isset($address['district']) && trim((string) $address['district']) !== ''
                ? trim((string) $address['district'])
                : null,
            'postal_code' => trim((string) ($address['postal_code'] ?? '')),
            'destination_code' => isset($address['destination_code']) && trim((string) $address['destination_code']) !== ''
                ? trim((string) $address['destination_code'])
                : null,
        ];
    }

    /**
     * @param  array<int|string, mixed>  $rawNotes
     * @return array<int, string>
     */
    private function normalizeStoreNotes(array $rawNotes): array
    {
        $normalized = [];
        foreach ($rawNotes as $storeId => $note) {
            $trimmed = trim((string) $note);
            if ($trimmed !== '') {
                $normalized[(int) $storeId] = $trimmed;
            }
        }
        ksort($normalized, SORT_NUMERIC);

        return $normalized;
    }

    /**
     * @param  array<int|string, mixed>  $rawSelections
     * @return array<int, array{courier: string, service: string}>
     */
    private function normalizeShippingSelections(array $rawSelections): array
    {
        $normalized = [];

        foreach ($rawSelections as $storeId => $selection) {
            if (! is_array($selection)) {
                continue;
            }

            $courier = strtolower(trim((string) ($selection['courier'] ?? '')));
            $service = trim((string) ($selection['service'] ?? ''));

            if ($courier !== '' && $service !== '') {
                $normalized[(int) $storeId] = [
                    'courier' => $courier,
                    'service' => $service,
                ];
            }
        }

        ksort($normalized, SORT_NUMERIC);

        return $normalized;
    }

    /**
     * Pre-resolve shipping quotes before entering the stock reservation transaction
     * so external HTTP calls never happen while holding InnoDB row locks.
     *
     * @param  array<int, array{courier: string, service: string}>  $shippingSelections
     * @return array<int, array{
     *     courier: string,
     *     courier_name: string,
     *     service: string,
     *     description: string,
     *     cost: int,
     *     etd_days: string,
     *     weight_grams: int,
     *     origin_destination_code: string,
     *     destination_code: string
     * }>
     */
    private function preResolveShippingQuotes(
        Cart $cart,
        string $destinationCode,
        array $shippingSelections,
    ): array {
        $loadedCart = $this->carts->loadDetails($cart);

        /** @var array<int, array{store: Store, weight_grams: int}> $storeWeights */
        $storeWeights = [];

        foreach ($loadedCart->items as $item) {
            $variant = $item->variant;
            $store = $variant?->product?->store;
            if ($variant === null || $store === null) {
                continue;
            }

            $baseWeight = Money::chargeableWeightGrams(
                $variant->weight_grams,
                $variant->length_cm,
                $variant->width_cm,
                $variant->height_cm,
            );
            $addonsWeight = 0;
            foreach ($item->addons as $cartAddon) {
                $addonsWeight += (int) ($cartAddon->addonOption?->weight_grams ?? 0);
            }

            if (! isset($storeWeights[$store->id])) {
                $storeWeights[$store->id] = [
                    'store' => $store,
                    'weight_grams' => 0,
                ];
            }

            $storeWeights[$store->id]['weight_grams'] += ($baseWeight + $addonsWeight) * $item->qty;
        }

        $quotes = [];
        foreach ($storeWeights as $storeId => $group) {
            if (! isset($shippingSelections[$storeId])) {
                continue;
            }

            $quotes[$storeId] = $this->shippingService->resolveStoreQuoteForOrder(
                store: $group['store'],
                destinationCode: $destinationCode,
                weightGrams: max(1, $group['weight_grams']),
                courier: $shippingSelections[$storeId]['courier'],
                service: $shippingSelections[$storeId]['service'],
            );
        }

        return $quotes;
    }

    /**
     * @param  array{name: string, email: string, phone: string}  $customerSnapshot
     * @param  ?array<string, ?string>  $addressSnapshot
     * @param  array<int, string>  $storeNotes
     * @param  array<int, array{courier: string, service: string}>  $shippingSelections
     */
    private function computeRequestHash(
        ?User $user,
        ?string $guestTokenHash,
        FulfillmentType $fulfillmentType,
        array $customerSnapshot,
        ?int $addressId,
        ?array $addressSnapshot,
        array $storeNotes,
        array $shippingSelections = [],
    ): string {
        $canonical = [
            'actor' => $user !== null ? 'user:'.$user->id : 'guest:'.($guestTokenHash ?? ''),
            'fulfillment_type' => $fulfillmentType->value,
            'customer' => $customerSnapshot,
            'address_id' => $addressId,
            'address' => $addressSnapshot,
            'store_notes' => $storeNotes,
            'shipping_selections' => $shippingSelections,
        ];

        return hash('sha256', (string) json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function generateCode(string $prefix): string
    {
        return sprintf('%s-%s-%s', $prefix, now()->utc()->format('Ymd'), Str::upper(Str::random(8)));
    }

    private function isDuplicateIdempotencyKeyException(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return $sqlState === '23000'
            && $driverCode === 1062
            && str_contains($exception->getMessage(), 'idempotency_key');
    }
}
