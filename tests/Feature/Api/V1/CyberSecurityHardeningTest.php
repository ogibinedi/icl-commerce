<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApiErrorCode;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\CatalogService;
use App\Support\IpShield;
use Database\Seeders\CatalogTaxonomySeeder;
use Database\Seeders\StoreAndUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class CyberSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_ip_shield_blocks_cidrs_and_temporarily_bans_hit_and_signature_attackers(): void
    {
        config([
            'commerce.security.blocked_ips' => ['203.0.113.0/24'],
            'commerce.security.ip_shield.enabled' => true,
            'commerce.security.ip_shield.strike_window_seconds' => 300,
            'commerce.security.ip_shield.strike_threshold' => 10,
            'commerce.security.ip_shield.ban_minutes' => 15,
            'services.midtrans.server_key' => 'SB-Mid-server-shield-test',
        ]);

        // Static CIDR blocklist -> 403 FORBIDDEN
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.55'])
            ->getJson('/api/v1/products')
            ->assertStatus(403)
            ->assertJsonPath('error_code', ApiErrorCode::FORBIDDEN->value);

        // Non-blocked IP works normally
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.25'])
            ->getJson('/api/v1/health')
            ->assertOk();

        // Repeated tampered Midtrans signatures (5 strikes each) trigger automatic temporary ban (threshold = 10)
        $badWebhook = [
            'order_id' => 'CHK-ATTACK-01',
            'status_code' => '200',
            'gross_amount' => '100000.00',
            'signature_key' => 'forged-signature',
            'transaction_id' => 'txn-attack-1',
            'transaction_status' => 'settlement',
        ];

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->postJson('/api/v1/webhooks/midtrans', $badWebhook)
            ->assertStatus(403);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->postJson('/api/v1/webhooks/midtrans', $badWebhook)
            ->assertStatus(403);

        // Next request from offending IP is auto-banned at edge middleware (429 + Retry-After)
        $bannedRes = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->getJson('/api/v1/products');

        $bannedRes
            ->assertStatus(429)
            ->assertJsonPath('error_code', ApiErrorCode::RATE_LIMITED->value)
            ->assertHeader('Retry-After');
    }

    public function test_proxy_header_spoofing_cannot_bypass_rate_limits_and_multi_account_ip_burst_is_capped(): void
    {
        config([
            'commerce.security.trusted_proxies' => [],
            'commerce.security.rate_limits.checkout_per_minute' => 2,
            'commerce.security.rate_limits.ip_burst_multiplier' => 1,
            'commerce.security.ip_shield.enabled' => true,
            'commerce.security.ip_shield.strike_threshold' => 50,
        ]);

        RateLimiter::clear('ip-chk:198.51.100.90');

        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $userC = User::factory()->create();

        $tokenA = $userA->createToken('dev-a')->plainTextToken;
        $tokenB = $userB->createToken('dev-b')->plainTextToken;
        $tokenC = $userC->createToken('dev-c')->plainTextToken;

        // Even with spoofed X-Forwarded-For and different user accounts, same REMOTE_ADDR hits IP burst limit!
        foreach ([$tokenA, $tokenB] as $idx => $token) {
            $this->app['auth']->forgetGuards();
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.90'])
                ->withHeaders([
                    'Authorization' => 'Bearer '.$token,
                    'X-Forwarded-For' => '10.0.0.'.($idx + 10),
                ])
                ->postJson('/api/v1/checkout', [])
                ->assertStatus(422);
        }

        $this->app['auth']->forgetGuards();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.90'])
            ->withHeaders([
                'Authorization' => 'Bearer '.$tokenC,
                'X-Forwarded-For' => '10.0.0.99',
            ])
            ->postJson('/api/v1/checkout', [])
            ->assertStatus(429)
            ->assertJsonPath('error_code', ApiErrorCode::RATE_LIMITED->value);
    }

    public function test_webhook_cidr_allowlist_and_typed_payload_validation_enforced(): void
    {
        config([
            'commerce.security.midtrans_webhook_allowed_cidrs' => ['192.0.2.0/24'],
        ]);

        // Disallowed IP rejected before reaching signature/DB logic
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.5'])
            ->postJson('/api/v1/webhooks/midtrans', [
                'order_id' => 'CHK-CIDR-01',
                'status_code' => '200',
                'gross_amount' => '100000.00',
                'signature_key' => 'abc',
                'transaction_id' => 'txn-1',
                'transaction_status' => 'settlement',
            ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', ApiErrorCode::FORBIDDEN->value);

        // Allowed CIDR rejects malformed nested payload cleanly via validation (422)
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.15'])
            ->postJson('/api/v1/webhooks/midtrans', [
                'order_id' => ['injected' => 'array'],
                'status_code' => '200',
                'gross_amount' => '100000.00',
                'signature_key' => 'abc',
                'transaction_id' => 'txn-1',
                'transaction_status' => 'settlement',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);
    }

    public function test_sql_like_wildcard_dos_sql_injection_and_shipping_code_validation_are_mitigated(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'laptop-komputer')->firstOrFail();

        $literalProduct = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Laptop 100% Original',
            'slug' => 'laptop-100-original',
            'is_active' => true,
        ]);
        $variantA = ProductVariant::query()->create([
            'product_id' => $literalProduct->id,
            'store_id' => $store->id,
            'sku' => 'LAP-100-PCT',
            'is_default' => true,
            'price' => 5000000,
            'weight_grams' => 1500,
            'is_active' => true,
        ]);
        Inventory::query()->create(['variant_id' => $variantA->id, 'qty_on_hand' => 5, 'qty_reserved' => 0]);

        $otherProduct = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Monitor Standar 24',
            'slug' => 'monitor-standar-24',
            'is_active' => true,
        ]);
        $variantB = ProductVariant::query()->create([
            'product_id' => $otherProduct->id,
            'store_id' => $store->id,
            'sku' => 'MON-24-STD',
            'is_default' => true,
            'price' => 1500000,
            'weight_grams' => 2500,
            'is_active' => true,
        ]);
        Inventory::query()->create(['variant_id' => $variantB->id, 'qty_on_hand' => 5, 'qty_reserved' => 0]);

        // Unescaped "%" wildcard would match BOTH products; escaped LIKE matches ONLY "100%"
        $this->getJson('/api/v1/products?q='.urlencode('100%'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'laptop-100-original');

        // Classic SQL injection payloads safely return empty paginated result (no SQL error)
        $this->getJson('/api/v1/products?q='.urlencode("' OR 1=1 -- "))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Malformed shipping location codes are rejected before touching outbound shipping API
        $this->getJson('/api/v1/shipping/locations/cities?province_code='.urlencode('../../etc/passwd'))
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);

        $this->getJson('/api/v1/shipping/locations/districts?city_code='.urlencode("3273' UNION SELECT 1--"))
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);

        // Store admin filter type validation
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();
        $ownerToken = $owner->createToken('owner-sec')->plainTextToken;

        $this->getJson("/api/v1/stores/{$store->slug}/admin/products?category_id=not-an-int", [
            'Authorization' => 'Bearer '.$ownerToken,
        ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value);
    }

    public function test_csp_cors_no_store_cache_headers_xss_escaping_and_cached_sitemap_invalidation(): void
    {
        $this->seed([StoreAndUserSeeder::class, CatalogTaxonomySeeder::class]);

        $customer = User::query()->where('email', 'pembeli@icl-commerce.local')->firstOrFail();
        $token = $customer->createToken('sec-headers')->plainTextToken;

        // Sensitive API route has strict CSP, COOP/CORP, and no-store cache headers
        $meRes = $this->getJson('/api/v1/me', [
            'Authorization' => 'Bearer '.$token,
        ]);
        $meRes->assertOk()
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');

        $this->assertStringContainsString("script-src 'self'", (string) $meRes->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString("'unsafe-eval'", (string) $meRes->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', (string) $meRes->headers->get('Cache-Control'));

        // Public products endpoint does not force no-store
        $pubRes = $this->getJson('/api/v1/products');
        $pubRes->assertOk();
        $this->assertStringNotContainsString('no-store', (string) $pubRes->headers->get('Cache-Control'));

        // Untrusted third-party Origin receives no permissive wildcard CORS header
        $corsRes = $this->options('/api/v1/products', [], [
            'Origin' => 'https://attacker.example',
            'Access-Control-Request-Method' => 'GET',
        ]);
        $this->assertNotSame('https://attacker.example', $corsRes->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $corsRes->headers->get('Access-Control-Allow-Origin'));

        // XSS payload inside product name/description is safely escaped in HTML & hex-encoded in JSON-LD
        $store = Store::query()->where('slug', 'toko-utama')->firstOrFail();
        $category = Category::query()->where('slug', 'kaos-atasan')->firstOrFail();
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->firstOrFail();

        $xssProduct = app(CatalogService::class)->createProduct($store->id, [
            'category_id' => $category->id,
            'product_type' => 'physical',
            'name' => 'Kaos Uji </script><script>alert("xss")</script>',
            'description' => '<img src=x onerror=alert(1)> Deskripsi Aman',
            'is_active' => true,
            'variants' => [
                [
                    'sku' => 'XSS-SEC-01',
                    'price' => 125000,
                    'weight_grams' => 200,
                    'qty_on_hand' => 3,
                    'is_default' => true,
                    'is_active' => true,
                ],
            ],
        ], $owner->id);

        $pdpRes = $this->get('/products/'.$xssProduct->slug);
        $pdpRes->assertOk()
            ->assertDontSee('<script>alert("xss")</script>', false)
            ->assertDontSee('<img src=x onerror=alert(1)>', false);

        // Sitemap XML uses cache across repeated requests (0 SQL queries on cache hit) and invalidates when updated
        Cache::forget('seo:sitemap:xml:v1');
        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee($xssProduct->slug, false);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/sitemap.xml')->assertOk();
        $queriesOnCachedHit = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(0, $queriesOnCachedHit);

        // Updating product invalidates sitemap cache immediately
        app(CatalogService::class)->updateProduct($xssProduct, [
            'slug' => 'kaos-uji-aman-terbaru',
        ], $owner->id);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('kaos-uji-aman-terbaru', false);
    }

    public function test_failed_login_and_web_search_rate_limit_trigger_ip_shield_ban(): void
    {
        config([
            'commerce.security.ip_shield.enabled' => true,
            'commerce.security.ip_shield.strike_window_seconds' => 300,
            'commerce.security.ip_shield.strike_threshold' => 4,
            'commerce.security.ip_shield.ban_minutes' => 15,
            'commerce.security.rate_limits.web_search_per_minute' => 2,
        ]);

        // Credential stuffing failures accumulate strikes (2 strikes per failure -> 2 failures = temp ban)
        for ($i = 1; $i <= 2; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.200'])
                ->postJson('/api/v1/auth/login', [
                    'email' => "victim{$i}@example.com",
                    'password' => 'wrong-password',
                ])
                ->assertStatus(422);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.200'])
            ->getJson('/api/v1/products')
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        // Web catalog search flood triggers throttle:web-search and records lowered public strikes into IpShield
        RateLimiter::clear('web-search:198.51.100.201');
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.201'])->get('/catalog')->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.201'])->get('/catalog')->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.201'])->get('/catalog')->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.201'])->get('/catalog')->assertStatus(429);

        // Lowered public 429 weight (1 per hit) does not trip threshold 4 after only 2 public 429 hits
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.201'])
            ->getJson('/api/v1/products')
            ->assertOk();

        // 2 more public 429 hits reach threshold 4 and trigger automatic temporary ban
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.201'])->get('/catalog')->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.201'])->get('/catalog')->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.201'])
            ->getJson('/api/v1/products')
            ->assertStatus(429)
            ->assertJsonPath('error_code', ApiErrorCode::RATE_LIMITED->value)
            ->assertHeader('Retry-After');
    }

    public function test_cgnat_authenticated_user_429_does_not_ban_shared_ip_while_sensitive_routes_stay_strict(): void
    {
        $cgnatIp = '198.51.100.220';

        config([
            'commerce.security.ip_shield.enabled' => true,
            'commerce.security.ip_shield.strike_window_seconds' => 300,
            'commerce.security.ip_shield.strike_threshold' => 4,
            'commerce.security.ip_shield.ban_minutes' => 15,
            'commerce.security.ip_shield.rate_limit_public_weight' => 1,
            'commerce.security.ip_shield.rate_limit_auth_webhook_weight' => 2,
            'commerce.security.rate_limits.api_per_minute' => 2,
            'commerce.security.rate_limits.auth_per_minute' => 1,
            'commerce.security.rate_limits.ip_burst_multiplier' => 20,
        ]);

        app(IpShield::class)->clear($cgnatIp);
        RateLimiter::clear('ip-api:'.$cgnatIp);
        RateLimiter::clear('ip-auth:'.$cgnatIp);

        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $tokenA = $userA->createToken('cgnat-a')->plainTextToken;
        $tokenB = $userB->createToken('cgnat-b')->plainTextToken;

        RateLimiter::clear('u:'.$userA->id);
        RateLimiter::clear('u:'.$userB->id);
        RateLimiter::clear('|'.$cgnatIp);

        // User A triggers 429 six times on normal /api/v1/me endpoint behind shared CGNAT IP.
        for ($i = 0; $i < 2; $i++) {
            $this->app['auth']->forgetGuards();
            $this->withServerVariables(['REMOTE_ADDR' => $cgnatIp])
                ->withToken($tokenA)
                ->getJson('/api/v1/me')
                ->assertOk();
        }

        for ($i = 0; $i < 6; $i++) {
            $this->app['auth']->forgetGuards();
            $this->withServerVariables(['REMOTE_ADDR' => $cgnatIp])
                ->withToken($tokenA)
                ->getJson('/api/v1/me')
                ->assertStatus(429);
        }

        // Shared CGNAT IP must NOT be banned by User A's authenticated API 429s.
        $this->assertFalse(app(IpShield::class)->isTemporarilyBanned($cgnatIp));

        $this->app['auth']->forgetGuards();
        $this->withServerVariables(['REMOTE_ADDR' => $cgnatIp])
            ->withToken($tokenB)
            ->getJson('/api/v1/me')
            ->assertOk();

        // However, authenticated abuse on strict auth route (/api/v1/me/password) still accrues strict IP strikes (weight 2 * 2 = 4).
        $this->app['auth']->forgetGuards();
        $this->withServerVariables(['REMOTE_ADDR' => $cgnatIp])
            ->withToken($tokenB)
            ->putJson('/api/v1/me/password', [
                'current_password' => 'wrong',
                'password' => 'NewPass1234!',
                'password_confirmation' => 'NewPass1234!',
            ])
            ->assertStatus(422);

        for ($i = 0; $i < 2; $i++) {
            $this->app['auth']->forgetGuards();
            $this->withServerVariables(['REMOTE_ADDR' => $cgnatIp])
                ->withToken($tokenB)
                ->putJson('/api/v1/me/password', [
                    'current_password' => 'wrong',
                    'password' => 'NewPass1234!',
                    'password_confirmation' => 'NewPass1234!',
                ])
                ->assertStatus(429);
        }

        $this->assertTrue(app(IpShield::class)->isTemporarilyBanned($cgnatIp));

        $this->app['auth']->forgetGuards();
        $this->withServerVariables(['REMOTE_ADDR' => $cgnatIp])
            ->getJson('/api/v1/products')
            ->assertStatus(429)
            ->assertJsonPath('error_code', ApiErrorCode::RATE_LIMITED->value)
            ->assertHeader('Retry-After');
    }
}
