<?php

namespace Tests\Feature\Api\V1;

use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\StoreRole;
use App\Enums\StoreStatus;
use App\Models\Category;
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
use Tests\TestCase;

class DashboardAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_web_and_api_endpoints_enforce_rbac_and_tenant_isolation(): void
    {
        $this->seed([StoreAndUserSeeder::class]);

        $superAdmin = User::query()->where('email', 'superadmin@icl-commerce.local')->firstOrFail();
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $admin = User::query()->where('email', 'admin@icl-commerce.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@icl-commerce.local')->firstOrFail();
        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();

        $otherStore = Store::query()->create([
            'name' => 'Cabang Bandung',
            'slug' => 'cabang-bandung',
            'status' => StoreStatus::ACTIVE,
            'origin_destination_code' => '22',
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

        // Unauthenticated
        $this->get('/stores/toko-utama/admin')->assertRedirect('/login');
        $this->getJson('/api/v1/stores/toko-utama/admin/dashboard')->assertStatus(401);
        $this->getJson('/api/v1/admin/dashboard')->assertStatus(401);

        // Customer blocked (403)
        $this->actingAs($customer)->get('/stores/toko-utama/admin')->assertStatus(403);
        $customerToken = $customer->createToken('cust')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/stores/toko-utama/admin/dashboard', ['Authorization' => 'Bearer '.$customerToken])
            ->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/admin/dashboard', ['Authorization' => 'Bearer '.$customerToken])
            ->assertStatus(403);

        // Store members (owner, admin, staff) access store dashboard with no-store header, blocked from platform /admin/dashboard
        foreach ([$owner, $admin, $staff] as $member) {
            $webRes = $this->actingAs($member)->get('/stores/toko-utama/admin');
            $webRes->assertOk()->assertSee('store-dashboard-panel', false);
            $this->assertStringContainsString('no-store', (string) $webRes->headers->get('Cache-Control'));

            $token = $member->createToken('member-dash')->plainTextToken;
            $this->app['auth']->forgetGuards();
            $this->getJson('/api/v1/stores/toko-utama/admin/dashboard?days=7', [
                'Authorization' => 'Bearer '.$token,
            ])
                ->assertOk()
                ->assertJsonPath('data.scope', 'store')
                ->assertJsonPath('data.period.days', 7);

            $this->app['auth']->forgetGuards();
            $this->getJson('/api/v1/admin/dashboard', [
                'Authorization' => 'Bearer '.$token,
            ])->assertStatus(403);
        }

        // Cross-tenant owner cannot read toko-utama dashboard
        $otherToken = $otherOwner->createToken('other-owner')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/stores/toko-utama/admin/dashboard', [
            'Authorization' => 'Bearer '.$otherToken,
        ])->assertStatus(403);

        // Super admin accesses platform dashboard (web & API), blocked from non-member store admin portal
        $adminWebRes = $this->actingAs($superAdmin)->get('/admin');
        $adminWebRes->assertOk()->assertSee('super-admin-panel', false);
        $this->assertStringContainsString('no-store', (string) $adminWebRes->headers->get('Cache-Control'));

        $this->actingAs($superAdmin)->get('/stores/toko-utama/admin')->assertStatus(403);

        $superToken = $superAdmin->createToken('super-dash')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/admin/dashboard?days=30&granularity=weekly', [
            'Authorization' => 'Bearer '.$superToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.scope', 'platform')
            ->assertJsonPath('data.period.granularity', 'weekly')
            ->assertJsonStructure([
                'data' => [
                    'kpis' => ['revenue', 'orders', 'customers', 'avg_order_value'],
                    'revenue_series',
                    'orders_overview' => ['total', 'breakdown'],
                    'pipeline',
                    'category_mix',
                    'top_products',
                    'recent_orders',
                    'alerts',
                    'platform_counts',
                ],
            ]);
    }

    public function test_dashboard_computes_accurate_store_and_platform_metrics_from_real_orders(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $superAdmin = User::query()->where('email', 'superadmin@icl-commerce.local')->firstOrFail();
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@icl-commerce.local')->firstOrFail();
        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();

        $storeA = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $storeB = Store::query()->create([
            'name' => 'Cabang Jakarta Selatan',
            'slug' => 'cabang-jaksel',
            'status' => StoreStatus::ACTIVE,
            'origin_destination_code' => '153',
            'supports_pickup' => false,
            'is_default' => false,
        ]);

        $catFashion = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();
        $catLaptop = Category::query()->where('slug', 'laptop-komputer')->firstOrFail();

        $varA1 = $this->makeVariant($storeA, $catFashion, 'DASH-KAO-01', 'Kaos Dash Satu', 100000, 20);
        $varB1 = $this->makeVariant($storeB, $catLaptop, 'DASH-LAP-01', 'Laptop Cabang B', 500000, 10);

        // Order 1 in Store A (logged-in customer, completed today -> counts in current 7-day revenue: 200,000)
        app(CartService::class)->addItem($customer, null, $varA1->id, 2);
        $chk1 = app(CheckoutService::class)->checkout(
            user: $customer,
            guestTokenHash: null,
            idempotencyKey: 'd8-00001',
            payload: $this->checkoutPayload('Buyer Satu', 'satu@example.com'),
        );
        $ord1 = $chk1->checkout->orders->firstOrFail();
        app(OrderLifecycleService::class)->transition($ord1->id, OrderStatus::PAID, 'system', null);
        app(OrderLifecycleService::class)->transition($ord1->id, OrderStatus::PACKED, 'store_member', $owner->id);
        app(OrderLifecycleService::class)->transition($ord1->id, OrderStatus::SHIPPED, 'store_member', $owner->id);
        app(OrderLifecycleService::class)->transition($ord1->id, OrderStatus::COMPLETED, 'customer', $customer->id);

        // Order 2 in Store A (guest buyer, awaiting manual verification with proof -> counts in orders, not revenue yet)
        $guestHash = GuestToken::hash(GuestToken::generate());
        app(CartService::class)->addItem(null, $guestHash, $varA1->id, 1);
        $chk2 = app(CheckoutService::class)->checkout(
            user: null,
            guestTokenHash: $guestHash,
            idempotencyKey: 'd8-00002',
            payload: $this->checkoutPayload('Tamu Dash', 'tamu@example.com'),
        );
        $ord2 = $chk2->checkout->orders->firstOrFail();
        app(OrderLifecycleService::class)->transition($ord2->id, OrderStatus::AWAITING_VERIFICATION, 'guest', null);

        Payment::query()->create([
            'checkout_id' => $chk2->checkout->id,
            'provider' => PaymentProvider::MANUAL_TRANSFER,
            'external_order_id' => $chk2->checkout->code.'-M1',
            'status' => PaymentStatus::PENDING,
            'gross_amount' => 100000,
            'proof_path' => 'manual-proofs/dummy.jpg',
        ]);

        // Order 3 in Store A placed 10 days ago (prior 7-day window comparison: 100,000 paid -> +100% revenue delta!)
        $guestHashOld = GuestToken::hash(GuestToken::generate());
        app(CartService::class)->addItem(null, $guestHashOld, $varA1->id, 1);
        $chkOld = app(CheckoutService::class)->checkout(
            user: null,
            guestTokenHash: $guestHashOld,
            idempotencyKey: 'd8-00003',
            payload: $this->checkoutPayload('Pembeli Lama', 'lama@example.com'),
        );
        $ordOld = $chkOld->checkout->orders->firstOrFail();
        app(OrderLifecycleService::class)->transition($ordOld->id, OrderStatus::PAID, 'system', null);
        Order::query()->whereKey($ordOld->id)->update([
            'created_at' => now()->subDays(10),
        ]);

        // Order 4 in Store B today (paid: 500,000) -> isolated out of Store A dashboard, included in Platform dashboard!
        app(CartService::class)->addItem($customer, null, $varB1->id, 1);
        $chkB = app(CheckoutService::class)->checkout(
            user: $customer,
            guestTokenHash: null,
            idempotencyKey: 'd8-00004',
            payload: $this->checkoutPayload('Buyer Cabang B', 'cabangb@example.com'),
        );
        $ordB = $chkB->checkout->orders->firstOrFail();
        app(OrderLifecycleService::class)->transition($ordB->id, OrderStatus::PAID, 'system', null);

        // Store A Dashboard (7 days)
        $ownerToken = $owner->createToken('dash-owner')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $storeRes = $this->getJson('/api/v1/stores/toko-utama/admin/dashboard?days=7', [
            'Authorization' => 'Bearer '.$ownerToken,
        ])->assertOk();

        $storeRes
            ->assertJsonPath('data.kpis.revenue.value', 200000)
            ->assertJsonPath('data.kpis.revenue.delta_percent', 100)
            ->assertJsonPath('data.kpis.orders.value', 2)
            ->assertJsonPath('data.kpis.customers.value', 2)
            ->assertJsonPath('data.kpis.avg_order_value.value', 200000)
            ->assertJsonPath('data.orders_overview.total', 2)
            ->assertJsonPath('data.alerts.pending_manual_verifications', 1)
            ->assertJsonPath('data.top_products.0.sku', 'DASH-KAO-01')
            ->assertJsonPath('data.top_products.0.units_sold', 2)
            ->assertJsonPath('data.top_products.0.revenue', 200000)
            ->assertJsonPath('data.category_mix.0.name', $catFashion->name);

        // Staff receives zeroed payment-verification & late-settlement review alerts
        $staffToken = $staff->createToken('dash-staff')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/stores/toko-utama/admin/dashboard?days=7', [
            'Authorization' => 'Bearer '.$staffToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.alerts.pending_manual_verifications', 0)
            ->assertJsonPath('data.alerts.needs_review_payments', 0);

        // Platform Dashboard (7 days) combines Store A (200k) + Store B (500k) = 700,000 revenue, 3 orders
        $superToken = $superAdmin->createToken('dash-super')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $platformRes = $this->getJson('/api/v1/admin/dashboard?days=7', [
            'Authorization' => 'Bearer '.$superToken,
        ])->assertOk();

        $platformRes
            ->assertJsonPath('data.kpis.revenue.value', 700000)
            ->assertJsonPath('data.kpis.orders.value', 3)
            ->assertJsonPath('data.orders_overview.total', 3)
            ->assertJsonPath('data.platform_counts.active_stores', 2);
    }

    private function makeVariant(
        Store $store,
        Category $category,
        string $sku,
        string $name,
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
    private function checkoutPayload(string $name, string $email): array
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
}
