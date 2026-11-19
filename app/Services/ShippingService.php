<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\StoreStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\Store;
use App\Models\User;
use App\Repositories\Contracts\OrderRepositoryContract;
use App\Repositories\Contracts\ShipmentRepositoryContract;
use App\Repositories\Contracts\StoreRepositoryContract;
use App\Services\Contracts\ShippingGatewayInterface;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ShippingService
{
    public function __construct(
        private readonly ShippingGatewayInterface $gateway,
        private readonly CartService $cartService,
        private readonly StoreRepositoryContract $stores,
        private readonly OrderRepositoryContract $orders,
        private readonly ShipmentRepositoryContract $shipments,
        private readonly OrderLifecycleService $orderLifecycle,
        private readonly OrderNotificationService $notifications,
    ) {}

    /**
     * @return list<array{
     *     id: string,
     *     label: string,
     *     province_name: string,
     *     city_name: string,
     *     district_name: string,
     *     subdistrict_name: string,
     *     zip_code: string
     * }>
     */
    public function searchDestinations(string $query, int $limit = 10): array
    {
        $normalized = strtolower(trim((string) preg_replace('/\s+/', ' ', $query)));
        $boundedLimit = min(max($limit, 1), 25);

        if (mb_strlen($normalized) < 2) {
            return [];
        }

        $driver = $this->gatewayDriver();
        $ttlSeconds = max(60, (int) config('commerce.shipping.destination_cache_ttl_seconds', 86400));
        $cacheKey = 'shipping:destinations:v1:'.$driver.':'.sha1($normalized.'|'.$boundedLimit);

        /** @var list<array{id: string, label: string, province_name: string, city_name: string, district_name: string, subdistrict_name: string, zip_code: string}> $results */
        $results = Cache::remember(
            $cacheKey,
            now()->addSeconds($ttlSeconds),
            fn (): array => $this->gateway->searchDestinations($normalized, $boundedLimit),
        );

        return $results;
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function listProvinces(): array
    {
        $driver = $this->gatewayDriver();
        $ttlSeconds = max(60, (int) config('commerce.shipping.destination_cache_ttl_seconds', 86400));
        $cacheKey = 'shipping:locations:v1:'.$driver.':provinces';

        /** @var list<array{code: string, name: string}> $provinces */
        $provinces = Cache::remember(
            $cacheKey,
            now()->addSeconds($ttlSeconds),
            fn (): array => $this->gateway->listProvinces(),
        );

        return $provinces;
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function listCities(string $provinceCode): array
    {
        $normalizedCode = trim($provinceCode);
        if ($normalizedCode === '') {
            throw ValidationException::withMessages([
                'province_code' => ['Kode provinsi wajib diisi.'],
            ]);
        }

        $driver = $this->gatewayDriver();
        $ttlSeconds = max(60, (int) config('commerce.shipping.destination_cache_ttl_seconds', 86400));
        $cacheKey = 'shipping:locations:v1:'.$driver.':cities:'.sha1($normalizedCode);

        /** @var list<array{code: string, name: string}> $cities */
        $cities = Cache::remember(
            $cacheKey,
            now()->addSeconds($ttlSeconds),
            fn (): array => $this->gateway->listCities($normalizedCode),
        );

        return $cities;
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function listDistricts(string $cityCode): array
    {
        $normalizedCode = trim($cityCode);
        if ($normalizedCode === '') {
            throw ValidationException::withMessages([
                'city_code' => ['Kode kota/kabupaten wajib diisi.'],
            ]);
        }

        $driver = $this->gatewayDriver();
        $ttlSeconds = max(60, (int) config('commerce.shipping.destination_cache_ttl_seconds', 86400));
        $cacheKey = 'shipping:locations:v1:'.$driver.':districts:'.sha1($normalizedCode);

        /** @var list<array{code: string, name: string}> $districts */
        $districts = Cache::remember(
            $cacheKey,
            now()->addSeconds($ttlSeconds),
            fn (): array => $this->gateway->listDistricts($normalizedCode),
        );

        return $districts;
    }

    /**
     * @param  list<string>  $couriers
     * @return list<array{
     *     courier: string,
     *     courier_name: string,
     *     service: string,
     *     description: string,
     *     cost: int,
     *     etd_days: string
     * }>
     */
    public function calculateRatesForStore(
        Store $store,
        string $destinationCode,
        int $weightGrams,
        array $couriers = [],
    ): array {
        $originCode = trim((string) ($store->origin_destination_code ?? ''));
        if ($originCode === '') {
            throw ValidationException::withMessages([
                'store' => ["Toko {$store->name} belum mengatur kode asal pengiriman."],
            ]);
        }

        $normalizedDestination = trim($destinationCode);
        if ($normalizedDestination === '') {
            throw ValidationException::withMessages([
                'destination_code' => ['Kode tujuan pengiriman wajib diisi.'],
            ]);
        }

        $driver = $this->gatewayDriver();
        $effectiveWeight = max(1, $weightGrams);
        $hasCourierFilter = $couriers !== [];
        $normalizedCouriers = $this->normalizeCouriers($couriers);

        $ttlSeconds = max(30, (int) config('commerce.shipping.rates_cache_ttl_seconds', 300));

        if ($driver === 'api_co_id') {
            $cacheKey = 'shipping:rates:v1:api_co_id:'.sha1(
                $originCode.'|'.$normalizedDestination.'|'.$effectiveWeight,
            );

            /** @var list<array{courier: string, courier_name: string, service: string, description: string, cost: int, etd_days: string}> $allRates */
            $allRates = Cache::remember(
                $cacheKey,
                now()->addSeconds($ttlSeconds),
                fn (): array => $this->gateway->calculateDomesticCost(
                    originCode: $originCode,
                    destinationCode: $normalizedDestination,
                    weightGrams: $effectiveWeight,
                    couriers: [],
                ),
            );

            if (! $hasCourierFilter) {
                return $allRates;
            }

            return array_values(array_filter(
                $allRates,
                static fn (array $rate): bool => in_array(strtolower($rate['courier']), $normalizedCouriers, true),
            ));
        }

        $cacheKey = 'shipping:rates:v1:'.$driver.':'.sha1(
            $originCode.'|'.$normalizedDestination.'|'.$effectiveWeight.'|'.implode(',', $normalizedCouriers),
        );

        /** @var list<array{courier: string, courier_name: string, service: string, description: string, cost: int, etd_days: string}> $rates */
        $rates = Cache::remember(
            $cacheKey,
            now()->addSeconds($ttlSeconds),
            fn (): array => $this->gateway->calculateDomesticCost(
                originCode: $originCode,
                destinationCode: $normalizedDestination,
                weightGrams: $effectiveWeight,
                couriers: $normalizedCouriers,
            ),
        );

        return $rates;
    }

    /**
     * @param  list<string>  $couriers
     * @return array{
     *     destination_code: string,
     *     stores: list<array{
     *         store_id: int,
     *         store_name: string,
     *         store_slug: string,
     *         origin_destination_code: string,
     *         total_weight_grams: int,
     *         supports_pickup: bool,
     *         options: list<array{
     *             courier: string,
     *             courier_name: string,
     *             service: string,
     *             description: string,
     *             cost: int,
     *             etd_days: string
     *         }>
     *     }>
     * }
     */
    public function quoteForActorCart(
        ?User $user,
        ?string $guestTokenHash,
        string $destinationCode,
        array $couriers = [],
    ): array {
        $normalizedDestination = trim($destinationCode);
        $cart = $this->cartService->getCart($user, $guestTokenHash);

        if ($cart === null || $cart->items->isEmpty()) {
            throw ValidationException::withMessages([
                'cart' => ['Keranjang belanja kosong.'],
            ]);
        }

        /** @var array<int, array{store: Store, weight_grams: int}> $storeGroups */
        $storeGroups = [];

        foreach ($cart->items as $item) {
            $variant = $item->variant;
            $product = $variant?->product;
            $store = $product?->store;

            if ($variant === null || ! $variant->is_active || $product === null || ! $product->is_active || $store === null || $store->status !== StoreStatus::ACTIVE) {
                throw ValidationException::withMessages([
                    'cart' => ['Ada produk atau toko yang sudah tidak aktif di keranjang Anda.'],
                ]);
            }

            $baseWeight = Money::chargeableWeightGrams(
                $variant->weight_grams,
                $variant->length_cm,
                $variant->width_cm,
                $variant->height_cm,
            );

            $addonsUnitWeight = 0;
            foreach ($item->addons as $cartAddon) {
                $opt = $cartAddon->addonOption;
                if ($opt === null || ! $opt->is_active) {
                    throw ValidationException::withMessages([
                        'cart' => ['Ada opsi tambahan produk yang sudah tidak tersedia di keranjang Anda.'],
                    ]);
                }
                $addonsUnitWeight += $opt->weight_grams;
            }

            $itemTotalWeight = ($baseWeight + $addonsUnitWeight) * $item->qty;

            if (! isset($storeGroups[$store->id])) {
                $storeGroups[$store->id] = [
                    'store' => $store,
                    'weight_grams' => 0,
                ];
            }

            $storeGroups[$store->id]['weight_grams'] += $itemTotalWeight;
        }

        ksort($storeGroups, SORT_NUMERIC);

        $storeQuotes = [];

        foreach ($storeGroups as $group) {
            $store = $group['store'];
            $weightGrams = max(1, $group['weight_grams']);
            $options = $this->calculateRatesForStore($store, $normalizedDestination, $weightGrams, $couriers);

            $storeQuotes[] = [
                'store_id' => $store->id,
                'store_name' => $store->name,
                'store_slug' => $store->slug,
                'origin_destination_code' => (string) $store->origin_destination_code,
                'total_weight_grams' => $weightGrams,
                'supports_pickup' => (bool) $store->supports_pickup,
                'options' => $options,
            ];
        }

        return [
            'destination_code' => $normalizedDestination,
            'stores' => $storeQuotes,
        ];
    }

    /**
     * @param  list<string>  $couriers
     * @return array{
     *     destination_code: string,
     *     stores: list<array{
     *         store_id: int,
     *         store_name: string,
     *         store_slug: string,
     *         origin_destination_code: string,
     *         total_weight_grams: int,
     *         supports_pickup: bool,
     *         options: list<array{
     *             courier: string,
     *             courier_name: string,
     *             service: string,
     *             description: string,
     *             cost: int,
     *             etd_days: string
     *         }>
     *     }>
     * }
     */
    public function quoteForExplicitStore(
        int $storeId,
        string $destinationCode,
        int $weightGrams,
        array $couriers = [],
    ): array {
        $store = $this->stores->findActiveById($storeId);
        if ($store === null) {
            throw ValidationException::withMessages([
                'store_id' => ['Toko tidak ditemukan atau tidak aktif.'],
            ]);
        }

        $effectiveWeight = max(1, $weightGrams);
        $options = $this->calculateRatesForStore($store, $destinationCode, $effectiveWeight, $couriers);

        return [
            'destination_code' => trim($destinationCode),
            'stores' => [[
                'store_id' => $store->id,
                'store_name' => $store->name,
                'store_slug' => $store->slug,
                'origin_destination_code' => (string) $store->origin_destination_code,
                'total_weight_grams' => $effectiveWeight,
                'supports_pickup' => (bool) $store->supports_pickup,
                'options' => $options,
            ]],
        ];
    }

    /**
     * Resolve authoritative courier quote server-side for checkout.
     *
     * @return array{
     *     courier: string,
     *     courier_name: string,
     *     service: string,
     *     description: string,
     *     cost: int,
     *     etd_days: string,
     *     weight_grams: int,
     *     origin_destination_code: string,
     *     destination_code: string
     * }
     */
    public function resolveStoreQuoteForOrder(
        Store $store,
        string $destinationCode,
        int $weightGrams,
        string $courier,
        string $service,
    ): array {
        $driver = $this->gatewayDriver();
        $normalizedCourier = strtolower(trim($courier));
        $normalizedService = strtolower(trim($service));
        $supportedCouriers = $this->supportedCouriers();

        if ($driver !== 'api_co_id' && ! in_array($normalizedCourier, $supportedCouriers, true)) {
            throw ValidationException::withMessages([
                "shipping_selections.{$store->id}.courier" => ["Kurir '{$courier}' tidak didukung."],
            ]);
        }

        $effectiveWeight = max(1, $weightGrams);
        $options = $this->calculateRatesForStore(
            store: $store,
            destinationCode: $destinationCode,
            weightGrams: $effectiveWeight,
            couriers: $driver === 'api_co_id' ? [] : [$normalizedCourier],
        );

        foreach ($options as $option) {
            if (
                strtolower($option['courier']) === $normalizedCourier
                && strtolower($option['service']) === $normalizedService
            ) {
                return [
                    'courier' => $option['courier'],
                    'courier_name' => $option['courier_name'],
                    'service' => $option['service'],
                    'description' => $option['description'],
                    'cost' => $option['cost'],
                    'etd_days' => $option['etd_days'],
                    'weight_grams' => $effectiveWeight,
                    'origin_destination_code' => (string) $store->origin_destination_code,
                    'destination_code' => trim($destinationCode),
                ];
            }
        }

        throw ValidationException::withMessages([
            "shipping_selections.{$store->id}.service" => [
                "Layanan pengiriman {$courier} ({$service}) tidak tersedia untuk tujuan tersebut.",
            ],
        ]);
    }

    public function listStoreOrders(
        int $storeId,
        ?OrderStatus $status = null,
        int $perPage = 15,
        ?string $search = null,
    ): LengthAwarePaginator {
        return $this->orders->paginateForStore(
            storeId: $storeId,
            status: $status,
            perPage: min(max($perPage, 1), 50),
            search: $search,
        );
    }

    public function getStoreOrderDetail(int $storeId, int $orderId): Order
    {
        $order = $this->orders->findByIdForStore($storeId, $orderId);
        if ($order === null) {
            throw (new ModelNotFoundException)->setModel(Order::class, [$orderId]);
        }

        return $this->orders->loadDetails($order);
    }

    public function refundStoreOrder(
        int $storeId,
        int $orderId,
        User $admin,
        string $reason,
        bool $restockItems = false,
    ): Order {
        $order = $this->orders->findByIdForStore($storeId, $orderId);
        if ($order === null) {
            throw (new ModelNotFoundException)->setModel(Order::class, [$orderId]);
        }

        return $this->orderLifecycle->refundOrder(
            orderId: $order->id,
            adminId: $admin->id,
            reason: $reason,
            restockShippedItems: $restockItems,
        );
    }

    public function markOrderPacked(int $storeId, int $orderId, User $admin, ?string $note = null): Order
    {
        $order = $this->orders->findByIdForStore($storeId, $orderId);
        if ($order === null) {
            throw (new ModelNotFoundException)->setModel(Order::class, [$orderId]);
        }

        $updated = $this->orderLifecycle->transition(
            orderId: $order->id,
            targetStatus: OrderStatus::PACKED,
            actorType: 'store_admin',
            actorId: $admin->id,
            note: $note !== null && trim($note) !== '' ? trim($note) : 'Pesanan sedang dikemas oleh toko.',
        );

        return $this->orders->loadDetails($updated);
    }

    public function shipOrder(
        int $storeId,
        int $orderId,
        string $courier,
        string $trackingNumber,
        User $admin,
        ?string $service = null,
        ?string $note = null,
    ): Order {
        $existingOrder = $this->orders->findByIdForStore($storeId, $orderId);
        if ($existingOrder === null) {
            throw (new ModelNotFoundException)->setModel(Order::class, [$orderId]);
        }

        $normalizedCourier = strtolower(trim($courier));
        $normalizedTracking = trim($trackingNumber);
        $normalizedService = $service !== null && trim($service) !== '' ? trim($service) : null;

        $shippedOrder = DB::transaction(function () use (
            $existingOrder,
            $normalizedCourier,
            $normalizedTracking,
            $normalizedService,
            $admin,
            $note
        ): Order {
            $updated = $this->orderLifecycle->transition(
                orderId: $existingOrder->id,
                targetStatus: OrderStatus::SHIPPED,
                actorType: 'store_admin',
                actorId: $admin->id,
                note: $note !== null && trim($note) !== ''
                    ? trim($note)
                    : "Pesanan dikirim melalui {$normalizedCourier} dengan resi {$normalizedTracking}.",
            );

            $existingShipment = $this->shipments->findByOrderIdForUpdate($updated->id);
            $resolvedService = $normalizedService
                ?? $existingShipment?->service
                ?? ($updated->courier_snapshot['service'] ?? 'REG');
            $etdDays = $existingShipment?->etd_days
                ?? (isset($updated->courier_snapshot['etd_days']) ? (string) $updated->courier_snapshot['etd_days'] : null);

            $this->shipments->upsertForOrder($updated, [
                'courier' => $normalizedCourier,
                'service' => (string) $resolvedService,
                'etd_days' => $etdDays,
                'tracking_number' => $normalizedTracking,
                'status' => 'shipped',
                'shipped_at' => $updated->shipped_at ?? now(),
            ]);

            $courierSnapshot = is_array($updated->courier_snapshot) ? $updated->courier_snapshot : [];
            $courierSnapshot['courier'] = $normalizedCourier;
            $courierSnapshot['service'] = (string) $resolvedService;
            $courierSnapshot['tracking_number'] = $normalizedTracking;

            $updated->courier_snapshot = $courierSnapshot;
            $updated->save();

            return $updated;
        });

        $loadedOrder = $this->orders->loadDetails($shippedOrder);
        $this->notifications->notifyOrderShipped($loadedOrder);

        return $loadedOrder;
    }

    /**
     * @return array{order: Order, shipment: ?Shipment, tracking: ?array<string, mixed>}
     */
    public function trackOrderShipment(Order $order): array
    {
        $loadedOrder = $this->orders->loadDetails($order);
        $shipment = $loadedOrder->shipment;

        if ($shipment === null || trim((string) $shipment->tracking_number) === '') {
            return [
                'order' => $loadedOrder,
                'shipment' => $shipment,
                'tracking' => null,
            ];
        }

        $tracking = $this->syncShipmentWithGateway($shipment, $loadedOrder);
        $refreshedOrder = $this->orders->loadDetails($loadedOrder->refresh());

        return [
            'order' => $refreshedOrder,
            'shipment' => $refreshedOrder->shipment,
            'tracking' => $tracking,
        ];
    }

    /**
     * @return array{order: Order, shipment: Shipment, tracking: array<string, mixed>}
     */
    public function syncStoreOrderTracking(int $storeId, int $orderId): array
    {
        $order = $this->orders->findByIdForStore($storeId, $orderId);
        if ($order === null) {
            throw (new ModelNotFoundException)->setModel(Order::class, [$orderId]);
        }

        $loadedOrder = $this->orders->loadDetails($order);
        $shipment = $loadedOrder->shipment;

        if ($shipment === null || trim((string) $shipment->tracking_number) === '') {
            throw ValidationException::withMessages([
                'tracking_number' => ['Pesanan ini belum memiliki nomor resi untuk dilacak.'],
            ]);
        }

        $tracking = $this->syncShipmentWithGateway($shipment, $loadedOrder);
        $refreshedOrder = $this->orders->loadDetails($loadedOrder->refresh());

        /** @var Shipment $refreshedShipment */
        $refreshedShipment = $refreshedOrder->shipment;

        return [
            'order' => $refreshedOrder,
            'shipment' => $refreshedShipment,
            'tracking' => $tracking,
        ];
    }

    public function autoCompleteDeliveredOrders(?CarbonInterface $asOf = null, int $batchSize = 100): int
    {
        $days = max(1, (int) config('commerce.orders.auto_complete_days_after_delivery', 3));
        $cutoff = ($asOf?->copy() ?? now())->subDays($days);
        $orderIds = $this->orders->findDeliveredShippedOrderIdsForAutoComplete($cutoff, max(1, $batchSize));

        $completedCount = 0;

        foreach ($orderIds as $orderId) {
            try {
                $this->orderLifecycle->transition(
                    orderId: $orderId,
                    targetStatus: OrderStatus::COMPLETED,
                    actorType: 'system',
                    actorId: null,
                    note: "Pesanan diselesaikan otomatis setelah {$days} hari pengiriman diterima.",
                );
                $completedCount++;
            } catch (InvalidStateTransitionException) {
                continue;
            }
        }

        return $completedCount;
    }

    /**
     * @return array<string, mixed>
     */
    private function syncShipmentWithGateway(Shipment $shipment, Order $order): array
    {
        $rawPhone = is_array($order->address_snapshot) ? (string) ($order->address_snapshot['phone'] ?? '') : '';
        $digitsOnly = preg_replace('/\D+/', '', $rawPhone) ?? '';
        $lastPhoneDigits = strlen($digitsOnly) >= 5 ? substr($digitsOnly, -5) : null;

        $tracking = $this->gateway->trackWaybill(
            courier: $shipment->courier,
            trackingNumber: (string) $shipment->tracking_number,
            lastPhoneDigits: $lastPhoneDigits,
        );

        DB::transaction(function () use ($shipment, $order, $tracking): void {
            $lockedShipment = Shipment::query()->whereKey($shipment->id)->lockForUpdate()->first();
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->first();

            if ($lockedShipment === null || $lockedOrder === null) {
                return;
            }

            $lockedShipment->tracking_payload = $tracking['raw_payload'];

            if ($tracking['delivered'] === true) {
                $deliveredAt = $this->parseDeliveredTimestamp($tracking['delivered_at']);

                $lockedShipment->status = 'delivered';
                if ($lockedShipment->delivered_at === null) {
                    $lockedShipment->delivered_at = $deliveredAt;
                }

                if ($lockedOrder->status === OrderStatus::SHIPPED && $lockedOrder->delivered_at === null) {
                    $lockedOrder->delivered_at = $deliveredAt;
                    $lockedOrder->save();
                }
            }

            $lockedShipment->save();
        });

        unset($tracking['raw_payload']);

        return $tracking;
    }

    private function parseDeliveredTimestamp(?string $rawTimestamp): CarbonImmutable
    {
        if ($rawTimestamp === null || trim($rawTimestamp) === '') {
            return CarbonImmutable::now();
        }

        try {
            return CarbonImmutable::parse($rawTimestamp);
        } catch (Throwable) {
            return CarbonImmutable::now();
        }
    }

    /**
     * @return list<string>
     */
    private function supportedCouriers(): array
    {
        $configured = config(
            'commerce.shipping.supported_couriers',
            config('services.rajaongkir.default_couriers', ['jne', 'sicepat', 'jnt', 'pos', 'tiki']),
        );

        $couriers = array_values(array_unique(array_filter(array_map(
            static fn (mixed $item): string => strtolower(trim((string) $item)),
            is_array($configured) ? $configured : [],
        ))));

        return $couriers !== [] ? $couriers : ['jne', 'sicepat', 'jnt', 'pos', 'tiki'];
    }

    private function gatewayDriver(): string
    {
        return strtolower(trim((string) config('services.shipping.driver', 'api_co_id')));
    }

    /**
     * @param  list<string>  $couriers
     * @return list<string>
     */
    private function normalizeCouriers(array $couriers): array
    {
        $supported = $this->supportedCouriers();

        if ($couriers === []) {
            $normalized = $supported;
            sort($normalized);

            return $normalized;
        }

        $requested = array_values(array_unique(array_filter(array_map(
            static fn (string $courier): string => strtolower(trim($courier)),
            $couriers,
        ))));

        $invalid = array_values(array_diff($requested, $supported));
        if ($invalid !== []) {
            throw ValidationException::withMessages([
                'couriers' => ['Kurir tidak didukung: '.implode(', ', $invalid).'.'],
            ]);
        }

        sort($requested);

        return $requested;
    }
}
