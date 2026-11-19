<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApiErrorCode;
use App\Enums\OrderStatus;
use App\Enums\StoreRole;
use App\Enums\StoreStatus;
use App\Jobs\AutoCompleteDeliveredOrdersJob;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductAddonGroup;
use App\Models\ProductAddonOption;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use App\Services\OrderLifecycleService;
use App\Services\ShippingService;
use App\Support\GuestToken;
use Database\Seeders\CatalogTaxonomySeeder;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShippingAndTrackingApiTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_API_KEY = 'rajaongkir-test-secret-key-555';

    private const TEST_API_CO_ID_KEY = 'api-co-id-test-secret-key-777';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.shipping.driver' => 'api_co_id',
            'services.api_co_id.api_key' => self::TEST_API_CO_ID_KEY,
            'services.api_co_id.base_url' => 'https://use.api.co.id',
            'services.api_co_id.weight_unit' => 'kg',
            'services.rajaongkir.api_key' => self::TEST_API_KEY,
            'services.rajaongkir.base_url' => 'https://rajaongkir.komerce.id/api/v1',
            'commerce.orders.auto_complete_days_after_delivery' => 3,
        ]);
    }

    public function test_api_co_id_destination_search_supports_district_and_regency_fallback_with_cache(): void
    {
        Http::preventStrayRequests();

        Http::fake([
            'https://use.api.co.id/courier/v1/locations/provinces' => Http::response([
                'is_success' => true,
                'message' => 'Success',
                'data' => [
                    ['code' => '32', 'name' => 'Jawa Barat'],
                ],
            ], 200),
            'https://use.api.co.id/courier/v1/locations/cities*' => Http::response([
                'is_success' => true,
                'message' => 'Success',
                'data' => [
                    ['code' => '3273', 'name' => 'Kota Bandung'],
                ],
            ], 200),
            'https://use.api.co.id/courier/v1/locations/districts*' => Http::response([
                'is_success' => true,
                'message' => 'Success',
                'data' => [
                    ['code' => '327302', 'name' => 'Coblong'],
                ],
            ], 200),
            'https://use.api.co.id/regional/indonesia/districts?*' => Http::sequence()
                ->push([
                    'is_success' => true,
                    'message' => 'Success',
                    'data' => [
                        [
                            'code' => '327325',
                            'name' => 'COBLONG',
                            'regency_code' => '3273',
                            'regency' => 'KOTA BANDUNG',
                            'province_code' => '32',
                            'province' => 'JAWA BARAT',
                        ],
                    ],
                ], 200)
                ->push([
                    'is_success' => true,
                    'message' => 'Success',
                    'data' => [],
                ], 200),
            'https://use.api.co.id/regional/indonesia/regencies?*' => Http::response([
                'is_success' => true,
                'message' => 'Success',
                'data' => [
                    [
                        'code' => '3578',
                        'name' => 'KOTA SURABAYA',
                        'province_code' => '35',
                        'province' => 'JAWA TIMUR',
                    ],
                ],
            ], 200),
            'https://use.api.co.id/regional/indonesia/regencies/3578/districts*' => Http::response([
                'is_success' => true,
                'message' => 'Success',
                'data' => [
                    [
                        'code' => '357809',
                        'name' => 'GUBENG',
                        'regency_code' => '3578',
                        'regency' => 'KOTA SURABAYA',
                        'province_code' => '35',
                        'province' => 'JAWA TIMUR',
                    ],
                ],
            ], 200),
        ]);

        // Direct district match
        $this->getJson('/api/v1/shipping/destinations?q=Coblong')
            ->assertOk()
            ->assertJsonPath('data.destinations.0.id', '327325')
            ->assertJsonPath('data.destinations.0.district_name', 'Coblong')
            ->assertJsonPath('data.destinations.0.city_name', 'Kota Bandung')
            ->assertJsonPath('data.destinations.0.province_name', 'Jawa Barat');

        // Repeated normalized query uses cache (no duplicate API call)
        $this->getJson('/api/v1/shipping/destinations?q=%20COBLONG%20')
            ->assertOk()
            ->assertJsonPath('data.destinations.0.id', '327325');

        Http::assertSentCount(1);
        Http::assertSent(static function (HttpClientRequest $req): bool {
            return $req->hasHeader('x-api-co-id', self::TEST_API_CO_ID_KEY)
                && str_contains($req->url(), '/regional/indonesia/districts');
        });

        // City name without district match falls back cleanly to regency -> districts
        $this->getJson('/api/v1/shipping/destinations?q=Surabaya')
            ->assertOk()
            ->assertJsonPath('data.destinations.0.id', '357809')
            ->assertJsonPath('data.destinations.0.district_name', 'Gubeng')
            ->assertJsonPath('data.destinations.0.city_name', 'Kota Surabaya');

        Http::assertSentCount(4);

        // Cascading free location endpoints for dropdown UI (provinces -> cities -> districts)
        $this->getJson('/api/v1/shipping/locations/provinces')
            ->assertOk()
            ->assertJsonPath('data.provinces.0.code', '32')
            ->assertJsonPath('data.provinces.0.name', 'Jawa Barat');

        $this->getJson('/api/v1/shipping/locations/cities?province_code=32')
            ->assertOk()
            ->assertJsonPath('data.cities.0.code', '3273');

        $this->getJson('/api/v1/shipping/locations/districts?city_code=3273')
            ->assertOk()
            ->assertJsonPath('data.districts.0.code', '327302')
            ->assertJsonPath('data.districts.0.name', 'Coblong');

        // Repeated call uses cache (no duplicate upstream requests)
        $this->getJson('/api/v1/shipping/locations/provinces')->assertOk();
        $this->getJson('/api/v1/shipping/locations/cities?province_code=32')->assertOk();
        $this->getJson('/api/v1/shipping/locations/districts?city_code=3273')->assertOk();

        Http::assertSentCount(7);
    }

    public function test_api_co_id_rates_checkout_shares_single_hit_cache_handles_quota_and_tracks_waybill(): void
    {
        Http::preventStrayRequests();
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        [$store, $mainVariant, $addonVariant, $addonOption] = $this->createCatalogWithVolumetricProductAndAddon();
        $store->update(['origin_destination_code' => '317405']);

        $guestToken = GuestToken::generate();
        $this->postJson('/api/v1/cart/items', [
            'variant_id' => $mainVariant->id,
            'qty' => 2,
            'addon_option_ids' => [$addonOption->id],
        ], [
            'X-Guest-Token' => $guestToken,
        ])->assertStatus(201);

        Http::fake([
            'https://use.api.co.id/courier/v2/rates*' => Http::sequence()
                ->push([
                    'is_success' => true,
                    'message' => 'Success',
                    'data' => [
                        'quote_id' => 'qt_api_co_id_001',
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
                            [
                                'courier_code' => 'jne',
                                'courier_name' => 'JNE Express',
                                'service_code' => 'REG',
                                'service_name' => 'Reguler',
                                'etd' => '1-2 days',
                                'price' => 23000,
                                'handling_fee' => 0,
                                'total_price' => 23000,
                            ],
                        ],
                    ],
                ], 200)
                ->push([
                    'is_success' => false,
                    'error' => 'quota_exceeded',
                    'message' => 'Monthly quota exceeded',
                ], 429),
            'https://use.api.co.id/courier/v1/orders/track/*' => Http::response([
                'is_success' => true,
                'message' => 'OK',
                'data' => [
                    'resi' => 'NJV00112233',
                    'status' => 'delivered',
                    'courier_code' => 'ninja',
                    'history' => [
                        [
                            'status' => 'shipping',
                            'message' => 'Paket sedang menuju alamat penerima',
                            'occurred_at' => '2026-11-19T09:10:00+07:00',
                            'location' => 'BANDUNG',
                        ],
                        [
                            'status' => 'delivered',
                            'message' => 'Paket diterima oleh Siti',
                            'occurred_at' => '2026-11-19T13:15:00+07:00',
                            'location' => 'COBLONG, BANDUNG',
                        ],
                    ],
                ],
            ], 200),
        ]);

        // 1. Fetch all shipping rates -> hits api.co.id once (3500g => 3.5 kg)
        $ratesRes = $this->postJson('/api/v1/shipping/rates', [
            'destination_code' => '327325',
        ], [
            'X-Guest-Token' => $guestToken,
        ]);

        $ratesRes
            ->assertOk()
            ->assertJsonPath('data.stores.0.origin_destination_code', '317405')
            ->assertJsonPath('data.stores.0.total_weight_grams', 3500)
            ->assertJsonPath('data.stores.0.options.0.courier', 'ninja')
            ->assertJsonPath('data.stores.0.options.0.service', 'STANDARD')
            ->assertJsonPath('data.stores.0.options.0.cost', 19000)
            ->assertJsonPath('data.stores.0.options.0.etd_days', '2-3')
            ->assertJsonPath('data.stores.0.options.1.courier', 'jne')
            ->assertJsonPath('data.stores.0.options.1.etd_days', '1-2');

        // 2. Filtered rate request + authoritative checkout reuse the exact same cache key (STILL 1 API hit!)
        $this->postJson('/api/v1/shipping/rates', [
            'destination_code' => '327325',
            'couriers' => ['jne'],
        ], [
            'X-Guest-Token' => $guestToken,
        ])
            ->assertOk()
            ->assertJsonCount(1, 'data.stores.0.options')
            ->assertJsonPath('data.stores.0.options.0.courier', 'jne');

        $checkoutRes = $this->postJson('/api/v1/checkout', [
            'fulfillment_type' => 'delivery',
            'customer' => [
                'name' => 'Siti Rahma',
                'email' => 'siti@example.com',
                'phone' => '081234567891',
            ],
            'address' => [
                'address_line' => 'Jl. Dipatiukur No. 5',
                'province' => 'Jawa Barat',
                'city' => 'Kota Bandung',
                'district' => 'Coblong',
                'postal_code' => '40132',
                'destination_code' => '327325',
            ],
            'shipping_selections' => [
                $store->id => ['courier' => 'ninja', 'service' => 'STANDARD'],
            ],
        ], [
            'X-Guest-Token' => $guestToken,
            'Idempotency-Key' => 'api-co-id-chk-001',
        ]);

        $checkoutRes
            ->assertStatus(201)
            ->assertJsonPath('data.checkout.orders.0.shipping_cost', 19000)
            ->assertJsonPath('data.checkout.orders.0.total', 1319000);

        // Quota-saving check: /rates (unfiltered) + /rates (filtered) + /checkout made ONLY 1 call to api.co.id!
        Http::assertSentCount(1);
        Http::assertSent(static function (HttpClientRequest $req): bool {
            return $req->hasHeader('x-api-co-id', self::TEST_API_CO_ID_KEY)
                && str_contains($req->url(), '/courier/v2/rates')
                && str_contains($req->url(), 'origin_district_code=317405')
                && str_contains($req->url(), 'destination_district_code=327325')
                && str_contains($req->url(), 'weight=3.5');
        });

        // 3. Different uncached destination triggers 429 quota_exceeded -> mapped cleanly to 502 ExternalGatewayException
        $this->postJson('/api/v1/shipping/rates', [
            'store_id' => $store->id,
            'weight_grams' => 1000,
            'destination_code' => '357809',
        ])
            ->assertStatus(502)
            ->assertJsonPath('error_code', ApiErrorCode::EXTERNAL_GATEWAY_ERROR->value);

        // 4. Waybill tracking via api.co.id
        $orderId = (int) $checkoutRes->json('data.checkout.orders.0.id');
        $orderCode = (string) $checkoutRes->json('data.checkout.orders.0.code');
        $guestAccessToken = (string) $checkoutRes->json('data.guest_access_token');

        app(OrderLifecycleService::class)->transition($orderId, OrderStatus::PAID, 'system', note: 'Paid');
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $ownerToken = $owner->createToken('owner-ship')->plainTextToken;

        $this->postJson("/api/v1/stores/{$store->slug}/admin/orders/{$orderId}/pack", [], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])->assertOk();

        $this->postJson("/api/v1/stores/{$store->slug}/admin/orders/{$orderId}/ship", [
            'courier' => 'ninja',
            'service' => 'STANDARD',
            'tracking_number' => 'NJV00112233',
        ], [
            'Authorization' => 'Bearer '.$ownerToken,
        ])->assertOk();

        $this->getJson("/api/v1/orders/{$orderCode}/tracking", [
            'X-Guest-Access-Token' => $guestAccessToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.tracking.delivered', true)
            ->assertJsonPath('data.tracking.status', 'DELIVERED')
            ->assertJsonPath('data.shipment.status', 'delivered')
            ->assertJsonPath('data.tracking.manifests.1.city_name', 'COBLONG, BANDUNG');
    }

    public function test_destination_search_validates_caches_normalized_queries_and_handles_gateway_errors(): void
    {
        config(['services.shipping.driver' => 'rajaongkir']);
        Http::preventStrayRequests();

        Http::fake([
            'https://rajaongkir.komerce.id/api/v1/destination/domestic-destination*' => Http::sequence()
                ->push([
                    'meta' => ['code' => 200, 'status' => 'success'],
                    'data' => [
                        [
                            'id' => '17473',
                            'label' => 'DAGO, COBLONG, BANDUNG, JAWA BARAT, 40135',
                            'province_name' => 'JAWA BARAT',
                            'city_name' => 'BANDUNG',
                            'district_name' => 'COBLONG',
                            'subdistrict_name' => 'DAGO',
                            'zip_code' => '40135',
                        ],
                    ],
                ], 200)
                ->push([
                    'meta' => ['code' => 500, 'status' => 'error', 'message' => 'Gateway down'],
                ], 500),
        ]);

        // Short query rejected cleanly with 422 validation error (no outbound request)
        $this->getJson('/api/v1/shipping/destinations?q=a')
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);

        // First search calls gateway
        $this->getJson('/api/v1/shipping/destinations?q=Bandung')
            ->assertOk()
            ->assertJsonPath('data.destinations.0.id', '17473')
            ->assertJsonPath('data.destinations.0.city_name', 'BANDUNG');

        // Normalized variant hits cache cleanly without hitting RajaOngkir again
        $this->getJson('/api/v1/shipping/destinations?q=%20%20bandung%20')
            ->assertOk()
            ->assertJsonPath('data.destinations.0.id', '17473');

        Http::assertSentCount(1);
        Http::assertSent(static function (HttpClientRequest $req): bool {
            return $req->hasHeader('key', self::TEST_API_KEY)
                && str_contains($req->url(), '/destination/domestic-destination')
                && str_contains($req->url(), 'search=bandung');
        });

        // Distinct uncached query hits gateway and maps 500 error into ExternalGatewayException (502)
        $this->getJson('/api/v1/shipping/destinations?q=Surabaya')
            ->assertStatus(502)
            ->assertJsonPath('error_code', ApiErrorCode::EXTERNAL_GATEWAY_ERROR->value);

        Http::assertSentCount(2);
    }

    public function test_cart_rate_calculation_uses_chargeable_volumetric_weight_plus_addons_and_caches_rates(): void
    {
        config(['services.shipping.driver' => 'rajaongkir']);
        Http::preventStrayRequests();
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        [$store, $mainVariant, $addonVariant, $addonOption] = $this->createCatalogWithVolumetricProductAndAddon();
        $guestToken = GuestToken::generate();

        // Add qty=2: main volumetric (30*20*15/6000 = 1500g > 800g) + addon (250g) => 1750g * 2 = 3500g
        $this->postJson('/api/v1/cart/items', [
            'variant_id' => $mainVariant->id,
            'qty' => 2,
            'addon_option_ids' => [$addonOption->id],
        ], [
            'X-Guest-Token' => $guestToken,
        ])->assertStatus(201);

        Http::fake([
            'https://rajaongkir.komerce.id/api/v1/calculate/domestic-cost' => Http::response([
                'meta' => ['code' => 200, 'status' => 'success'],
                'data' => [
                    [
                        'name' => 'JNE Express',
                        'code' => 'jne',
                        'service' => 'YES',
                        'description' => 'Yakin Esok Sampai',
                        'cost' => 45000,
                        'etd' => '1-2',
                    ],
                    [
                        'name' => 'JNE Express',
                        'code' => 'jne',
                        'service' => 'REG',
                        'description' => 'Layanan Reguler',
                        'cost' => 24000,
                        'etd' => '2-3',
                    ],
                    [
                        'name' => 'SiCepat',
                        'code' => 'sicepat',
                        'service' => 'SIUNT',
                        'description' => 'SiUntung',
                        'cost' => 21000,
                        'etd' => '2-4',
                    ],
                ],
            ], 200),
        ]);

        // Options should be returned sorted lowest cost first
        $quote = $this->postJson('/api/v1/shipping/rates', [
            'destination_code' => '17473',
            'couriers' => ['jne', 'sicepat'],
        ], [
            'X-Guest-Token' => $guestToken,
        ]);

        $quote
            ->assertOk()
            ->assertJsonPath('data.destination_code', '17473')
            ->assertJsonPath('data.stores.0.store_id', $store->id)
            ->assertJsonPath('data.stores.0.origin_destination_code', '151')
            ->assertJsonPath('data.stores.0.total_weight_grams', 3500)
            ->assertJsonPath('data.stores.0.options.0.courier', 'sicepat')
            ->assertJsonPath('data.stores.0.options.0.cost', 21000)
            ->assertJsonPath('data.stores.0.options.1.courier', 'jne')
            ->assertJsonPath('data.stores.0.options.1.service', 'REG')
            ->assertJsonPath('data.stores.0.options.1.cost', 24000);

        // Repeat with reversed courier list order hits the same canonical cache key
        $this->postJson('/api/v1/shipping/rates', [
            'destination_code' => '17473',
            'couriers' => ['sicepat', 'jne'],
        ], [
            'X-Guest-Token' => $guestToken,
        ])->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(static function (HttpClientRequest $req): bool {
            $body = $req->data();

            return str_contains($req->url(), '/calculate/domestic-cost')
                && (string) ($body['origin'] ?? '') === '151'
                && (string) ($body['destination'] ?? '') === '17473'
                && (int) ($body['weight'] ?? 0) === 3500
                && (string) ($body['courier'] ?? '') === 'jne:sicepat';
        });

        // Unsupported courier validation
        $this->postJson('/api/v1/shipping/rates', [
            'destination_code' => '17473',
            'couriers' => ['kurir-tidak-ada'],
        ], [
            'X-Guest-Token' => $guestToken,
        ])->assertStatus(422);
    }

    public function test_checkout_with_shipping_selection_enforces_authoritative_rates_pack_ship_tracking_and_auto_complete(): void
    {
        config(['services.shipping.driver' => 'rajaongkir']);
        Http::preventStrayRequests();
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        [$store, $mainVariant, $addonVariant, $addonOption] = $this->createCatalogWithVolumetricProductAndAddon();
        $guestToken = GuestToken::generate();

        $this->postJson('/api/v1/cart/items', [
            'variant_id' => $mainVariant->id,
            'qty' => 2,
            'addon_option_ids' => [$addonOption->id],
        ], [
            'X-Guest-Token' => $guestToken,
        ])->assertStatus(201);

        Http::fake([
            'https://rajaongkir.komerce.id/api/v1/calculate/domestic-cost' => Http::response([
                'meta' => ['code' => 200, 'status' => 'success'],
                'data' => [
                    [
                        'name' => 'JNE Express',
                        'code' => 'jne',
                        'service' => 'REG',
                        'description' => 'Layanan Reguler',
                        'cost' => 28000,
                        'etd' => '2-3',
                    ],
                ],
            ], 200),
            'https://rajaongkir.komerce.id/api/v1/track/waybill' => Http::sequence()
                ->push([
                    'meta' => ['code' => 200, 'status' => 'success'],
                    'data' => [
                        'delivered' => false,
                        'summary' => [
                            'courier_code' => 'jne',
                            'waybill_number' => 'JNE8899001122',
                            'service_code' => 'REG',
                            'status' => 'ON PROCESS',
                        ],
                        'delivery_status' => [
                            'status' => 'ON PROCESS',
                        ],
                        'manifest' => [
                            [
                                'manifest_description' => 'Shipment received at Jakarta Sorting Center',
                                'manifest_date' => '2026-11-18',
                                'manifest_time' => '14:20',
                                'city_name' => 'JAKARTA',
                            ],
                        ],
                    ],
                ], 200)
                ->push([
                    'meta' => ['code' => 200, 'status' => 'success'],
                    'data' => [
                        'delivered' => true,
                        'summary' => [
                            'courier_code' => 'jne',
                            'waybill_number' => 'JNE8899001122',
                            'service_code' => 'REG',
                            'status' => 'DELIVERED',
                        ],
                        'delivery_status' => [
                            'status' => 'DELIVERED',
                            'pod_receiver' => 'Budi Santoso',
                            'pod_date' => now()->format('Y-m-d'),
                            'pod_time' => '16:10',
                        ],
                        'manifest' => [
                            [
                                'manifest_description' => 'Delivered to Budi Santoso',
                                'manifest_date' => now()->format('Y-m-d'),
                                'manifest_time' => '16:10',
                                'city_name' => 'BANDUNG',
                            ],
                        ],
                    ],
                ], 200),
        ]);

        // Missing destination_code when shipping_selections passed -> 422
        $this->postJson('/api/v1/checkout', [
            'fulfillment_type' => 'delivery',
            'customer' => [
                'name' => 'Budi Santoso',
                'email' => 'budi@example.com',
                'phone' => '081234567890',
            ],
            'address' => [
                'address_line' => 'Jl. Dago No. 10',
                'province' => 'Jawa Barat',
                'city' => 'Bandung',
                'postal_code' => '40135',
            ],
            'shipping_selections' => [
                $store->id => ['courier' => 'jne', 'service' => 'REG'],
            ],
        ], [
            'X-Guest-Token' => $guestToken,
            'Idempotency-Key' => 'ship-missing-dest-001',
        ])->assertStatus(422);

        // Client tries tampering with shipping_cost=1 -> backend ignores and resolves 28000 from gateway
        // Subtotal per unit: 500000 + 150000 = 650000 * 2 = 1300000; + 28000 shipping = 1328000
        $checkoutRes = $this->postJson('/api/v1/checkout', [
            'fulfillment_type' => 'delivery',
            'customer' => [
                'name' => 'Budi Santoso',
                'email' => 'budi@example.com',
                'phone' => '081234567890',
            ],
            'address' => [
                'address_line' => 'Jl. Dago No. 10',
                'province' => 'Jawa Barat',
                'city' => 'Bandung',
                'district' => 'Coblong',
                'postal_code' => '40135',
                'destination_code' => '17473',
            ],
            'shipping_cost' => 1,
            'shipping_selections' => [
                $store->id => ['courier' => 'jne', 'service' => 'REG'],
            ],
        ], [
            'X-Guest-Token' => $guestToken,
            'Idempotency-Key' => 'ship-valid-chk-001',
        ]);

        $checkoutRes
            ->assertStatus(201)
            ->assertJsonPath('data.checkout.grand_total', 1328000)
            ->assertJsonPath('data.checkout.orders.0.subtotal', 1300000)
            ->assertJsonPath('data.checkout.orders.0.shipping_cost', 28000)
            ->assertJsonPath('data.checkout.orders.0.total', 1328000)
            ->assertJsonPath('data.checkout.orders.0.courier_snapshot.courier', 'jne')
            ->assertJsonPath('data.checkout.orders.0.courier_snapshot.service', 'REG')
            ->assertJsonPath('data.checkout.orders.0.courier_snapshot.weight_grams', 3500)
            ->assertJsonPath('data.checkout.orders.0.shipment.courier', 'jne')
            ->assertJsonPath('data.checkout.orders.0.shipment.service', 'REG')
            ->assertJsonPath('data.checkout.orders.0.shipment.status', 'pending');

        $guestAccessToken = (string) $checkoutRes->json('data.guest_access_token');
        $orderId = (int) $checkoutRes->json('data.checkout.orders.0.id');
        $orderCode = (string) $checkoutRes->json('data.checkout.orders.0.code');

        // Stock is reserved (qty_on_hand untouched: main 10 / reserved 2, addon 8 / reserved 2)
        $mainInv = Inventory::query()->where('variant_id', $mainVariant->id)->firstOrFail();
        $addonInv = Inventory::query()->where('variant_id', $addonVariant->id)->firstOrFail();
        $this->assertSame(10, $mainInv->qty_on_hand);
        $this->assertSame(2, $mainInv->qty_reserved);
        $this->assertSame(8, $addonInv->qty_on_hand);
        $this->assertSame(2, $addonInv->qty_reserved);

        // Staff tries packing PENDING order before payment -> 409 InvalidStateTransition
        $staff = User::factory()->create();
        StoreMember::query()->create([
            'store_id' => $store->id,
            'user_id' => $staff->id,
            'role' => StoreRole::STAFF,
            'is_active' => true,
        ]);
        $staffToken = $staff->createToken('store-staff')->plainTextToken;

        $this->postJson("/api/v1/stores/{$store->slug}/admin/orders/{$orderId}/pack", [], [
            'Authorization' => 'Bearer '.$staffToken,
        ])
            ->assertStatus(409)
            ->assertJsonPath('error_code', ApiErrorCode::INVALID_STATE_TRANSITION->value);

        // Unauthenticated pack request -> 401
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/stores/{$store->slug}/admin/orders/{$orderId}/pack")
            ->assertStatus(401);

        // Non-member customer -> 403
        $outsider = User::factory()->create();
        $outsiderToken = $outsider->createToken('outsider')->plainTextToken;
        $this->postJson("/api/v1/stores/{$store->slug}/admin/orders/{$orderId}/pack", [], [
            'Authorization' => 'Bearer '.$outsiderToken,
        ])->assertStatus(403);

        // Different store admin targeting this order -> 404 (tenant isolation)
        $this->app['auth']->forgetGuards();
        $otherStore = Store::query()->create([
            'name' => 'Toko Lain',
            'slug' => 'toko-lain',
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

        $this->postJson("/api/v1/stores/{$otherStore->slug}/admin/orders/{$orderId}/pack", [], [
            'Authorization' => 'Bearer '.$otherToken,
        ])->assertStatus(404);

        // Mark order PAID via lifecycle service (simulating Midtrans/manual confirmation)
        app(OrderLifecycleService::class)->transition(
            orderId: $orderId,
            targetStatus: OrderStatus::PAID,
            actorType: 'system',
            note: 'Payment settled',
        );

        // Store Staff packs order (PAID -> PACKED)
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/stores/{$store->slug}/admin/orders/{$orderId}/pack", [
            'note' => 'RAM sudah terpasang dan lolos QC.',
        ], [
            'Authorization' => 'Bearer '.$staffToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::PACKED->value);

        // Store Staff ships order with waybill (PACKED -> SHIPPED):
        // Atomically deducts qty_on_hand & qty_reserved on both main and linked addon variants!
        $this->postJson("/api/v1/stores/{$store->slug}/admin/orders/{$orderId}/ship", [
            'courier' => 'jne',
            'service' => 'REG',
            'tracking_number' => 'JNE8899001122',
            'note' => 'Diserahkan ke kurir JNE pukul 13:00',
        ], [
            'Authorization' => 'Bearer '.$staffToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::SHIPPED->value)
            ->assertJsonPath('data.shipment.tracking_number', 'JNE8899001122')
            ->assertJsonPath('data.shipment.status', 'shipped');

        $mainInv->refresh();
        $addonInv->refresh();
        $this->assertSame(8, $mainInv->qty_on_hand);
        $this->assertSame(0, $mainInv->qty_reserved);
        $this->assertSame(6, $addonInv->qty_on_hand);
        $this->assertSame(0, $addonInv->qty_reserved);

        $this->assertDatabaseHas('stock_movements', [
            'variant_id' => $mainVariant->id,
            'order_id' => $orderId,
            'reason' => 'order_shipped_deduct',
            'delta_on_hand' => -2,
            'delta_reserved' => -2,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'variant_id' => $addonVariant->id,
            'order_id' => $orderId,
            'reason' => 'order_shipped_deduct',
            'delta_on_hand' => -2,
            'delta_reserved' => -2,
        ]);
        $this->assertSame(
            2,
            StockMovement::query()
                ->where('order_id', $orderId)
                ->where('reason', 'order_shipped_deduct')
                ->count(),
        );

        // Unauthorized buyer cannot access tracking (404)
        $this->getJson("/api/v1/orders/{$orderCode}/tracking")
            ->assertStatus(404);

        // First tracking check shows ON PROCESS -> order.delivered_at stays null
        $this->getJson("/api/v1/orders/{$orderCode}/tracking", [
            'X-Guest-Access-Token' => $guestAccessToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.order_status', OrderStatus::SHIPPED->value)
            ->assertJsonPath('data.delivered_at', null)
            ->assertJsonPath('data.tracking.delivered', false)
            ->assertJsonPath('data.tracking.status', 'ON PROCESS');

        // Second tracking check shows DELIVERED -> updates shipment.delivered_at & order.delivered_at
        $deliveredRes = $this->getJson("/api/v1/orders/{$orderCode}/tracking", [
            'X-Guest-Access-Token' => $guestAccessToken,
        ]);

        $deliveredRes
            ->assertOk()
            ->assertJsonPath('data.tracking.delivered', true)
            ->assertJsonPath('data.tracking.status', 'DELIVERED')
            ->assertJsonPath('data.shipment.status', 'delivered');

        $order = Order::query()->findOrFail($orderId);
        $shipment = Shipment::query()->where('order_id', $orderId)->firstOrFail();
        $this->assertNotNull($order->delivered_at);
        $this->assertNotNull($shipment->delivered_at);

        // After 2 days (< 3 days threshold), AutoComplete job does NOT complete the order
        $this->travel(2)->days();
        (new AutoCompleteDeliveredOrdersJob(100))->handle(app(ShippingService::class));
        $this->assertSame(OrderStatus::SHIPPED, $order->fresh()->status);

        // After 4 total days (> 3 days threshold), artisan command transitions SHIPPED -> COMPLETED
        $this->travel(2)->days();
        $this->artisan('commerce:auto-complete-orders --batch=100')
            ->expectsOutputToContain('Auto-completed 1 delivered order(s).')
            ->assertExitCode(0);

        $order->refresh();
        $this->assertSame(OrderStatus::COMPLETED, $order->status);
        $this->assertNotNull($order->completed_at);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $orderId,
            'from_status' => OrderStatus::SHIPPED->value,
            'to_status' => OrderStatus::COMPLETED->value,
            'actor_type' => 'system',
        ]);
    }

    /**
     * @return array{0: Store, 1: ProductVariant, 2: ProductVariant, 3: ProductAddonOption}
     */
    private function createCatalogWithVolumetricProductAndAddon(): array
    {
        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'laptop-komputer')->firstOrFail();

        $mainProduct = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Laptop Kerja ThinkBook 14',
            'slug' => 'laptop-kerja-thinkbook-14',
            'is_active' => true,
        ]);

        $mainVariant = ProductVariant::query()->create([
            'product_id' => $mainProduct->id,
            'store_id' => $store->id,
            'sku' => 'TB14-BASE-01',
            'is_default' => true,
            'price' => 500000,
            'weight_grams' => 800,
            'length_cm' => 30,
            'width_cm' => 20,
            'height_cm' => 15,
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
            'name' => 'Tas Laptop Proteksi 14 Inch',
            'slug' => 'tas-laptop-proteksi-14',
            'is_active' => true,
        ]);

        $addonVariant = ProductVariant::query()->create([
            'product_id' => $addonProduct->id,
            'store_id' => $store->id,
            'sku' => 'TAS-14-01',
            'is_default' => true,
            'price' => 150000,
            'weight_grams' => 250,
            'is_active' => true,
        ]);

        Inventory::query()->create([
            'variant_id' => $addonVariant->id,
            'qty_on_hand' => 8,
            'qty_reserved' => 0,
        ]);

        $addonGroup = ProductAddonGroup::query()->create([
            'product_id' => $mainProduct->id,
            'name' => 'Tambahan Perlindungan',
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

        return [$store, $mainVariant, $addonVariant, $addonOption];
    }
}
