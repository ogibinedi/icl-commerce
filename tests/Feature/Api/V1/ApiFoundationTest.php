<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ApiErrorCode;
use App\Enums\OrderStatus;
use App\Enums\StoreRole;
use App\Enums\StoreStatus;
use App\Exceptions\ExternalGatewayException;
use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidStateTransitionException;
use App\Http\Responses\ApiResponse;
use App\Models\Store;
use App\Models\User;
use App\Repositories\Contracts\StoreRepositoryContract;
use App\Support\GuestToken;
use App\Support\StoreContext;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiFoundationTest extends TestCase
{
    public function test_api_domain_and_validation_exceptions_return_standardized_error_json(): void
    {
        Route::middleware('api')->prefix('api/v1/_test')->group(function () {
            Route::get('/stock-error', function () {
                throw new InsufficientStockException('Stok varian habis.', [
                    ['variant_id' => 7, 'requested' => 2, 'available' => 0],
                ]);
            });

            Route::get('/idempotency-error', function () {
                throw new IdempotencyConflictException;
            });

            Route::get('/transition-error', function () {
                throw new InvalidStateTransitionException(OrderStatus::PENDING, OrderStatus::SHIPPED);
            });

            Route::get('/gateway-error', function () {
                throw new ExternalGatewayException;
            });

            Route::get('/paginated', function () {
                $paginator = new LengthAwarePaginator(
                    [['id' => 1], ['id' => 2]],
                    10,
                    2,
                    1,
                );

                return ApiResponse::paginated($paginator);
            });

            Route::post('/validate', function (Request $request) {
                $request->validate(['qty' => ['required', 'integer', 'min:1']]);

                return response()->json(['ok' => true]);
            });
        });

        $this->getJson('/api/v1/_test/stock-error')
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', ApiErrorCode::INSUFFICIENT_STOCK->value)
            ->assertJsonPath('details.0.variant_id', 7);

        $this->getJson('/api/v1/_test/idempotency-error')
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', ApiErrorCode::IDEMPOTENCY_CONFLICT->value);

        $this->getJson('/api/v1/_test/transition-error')
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', ApiErrorCode::INVALID_STATE_TRANSITION->value)
            ->assertJsonPath('details.from', 'pending')
            ->assertJsonPath('details.to', 'shipped');

        $this->getJson('/api/v1/_test/gateway-error')
            ->assertStatus(502)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', ApiErrorCode::EXTERNAL_GATEWAY_ERROR->value);

        $this->getJson('/api/v1/_test/paginated')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 10)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 5);

        $this->postJson('/api/v1/_test/validate', [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', ApiErrorCode::VALIDATION_ERROR->value)
            ->assertJsonStructure(['details' => ['qty']]);

        $this->getJson('/api/v1/_test/does-not-exist')
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', ApiErrorCode::NOT_FOUND->value);
    }

    public function test_resolve_guest_token_middleware_handles_header_cookie_and_required_mode(): void
    {
        Route::middleware(['api', 'guest.token:optional'])->prefix('api/v1/_test')->group(function () {
            Route::get('/guest-optional', fn (Request $request) => response()->json([
                'has_hash' => GuestToken::hashFromRequest($request) !== null,
                'hash' => GuestToken::hashFromRequest($request),
            ]));
        });

        Route::middleware(['api', 'guest.token:required'])->prefix('api/v1/_test')->group(function () {
            Route::get('/guest-required', fn (Request $request) => response()->json([
                'hash' => GuestToken::hashFromRequest($request),
            ]));
        });

        $validToken = GuestToken::generate();
        $expectedHash = GuestToken::hash($validToken);

        $this->withHeaders(['X-Guest-Token' => $validToken])
            ->getJson('/api/v1/_test/guest-optional')
            ->assertOk()
            ->assertJsonPath('has_hash', true)
            ->assertJsonPath('hash', $expectedHash);

        $this->withUnencryptedCookie('icl_guest_token', $validToken)
            ->getJson('/api/v1/_test/guest-optional')
            ->assertOk()
            ->assertJsonPath('has_hash', true)
            ->assertJsonPath('hash', $expectedHash);

        $this->withHeaders(['X-Guest-Token' => 'invalid-token'])
            ->getJson('/api/v1/_test/guest-required')
            ->assertStatus(401)
            ->assertJsonPath('error_code', ApiErrorCode::UNAUTHENTICATED->value);
    }

    public function test_store_context_and_member_middleware_isolate_store_access(): void
    {
        $activeStore = new StoreContext(
            id: 1,
            name: 'Toko Utama',
            slug: 'toko-utama',
            status: StoreStatus::ACTIVE,
            originDestinationCode: '151',
            supportsPickup: false,
            isDefault: true,
        );

        $suspendedStore = new StoreContext(
            id: 2,
            name: 'Toko Nonaktif',
            slug: 'toko-nonaktif',
            status: StoreStatus::SUSPENDED,
            originDestinationCode: '152',
            supportsPickup: false,
            isDefault: false,
        );

        $fakeRepo = new class($activeStore, $suspendedStore) implements StoreRepositoryContract
        {
            public function __construct(
                private readonly StoreContext $activeStore,
                private readonly StoreContext $suspendedStore,
            ) {}

            public function findActiveById(int $storeId): ?Store
            {
                return null;
            }

            public function findActiveBySlug(string $slug): ?Store
            {
                return null;
            }

            public function findContextBySlug(string $slug): ?StoreContext
            {
                return match ($slug) {
                    'toko-utama' => $this->activeStore,
                    'toko-nonaktif' => $this->suspendedStore,
                    default => null,
                };
            }

            public function findDefaultContext(): ?StoreContext
            {
                return $this->activeStore;
            }

            public function findMemberRole(int $storeId, int $userId): ?StoreRole
            {
                if ($storeId !== 1) {
                    return null;
                }

                return match ($userId) {
                    10 => StoreRole::OWNER,
                    20 => StoreRole::STAFF,
                    default => null,
                };
            }
        };

        $this->app->instance(StoreRepositoryContract::class, $fakeRepo);

        Route::middleware(['api', 'auth:sanctum', 'store.context', 'store.member:owner,admin'])
            ->prefix('api/v1/_test')
            ->group(function () {
                Route::get('/stores/{store}/manage', fn (Request $request) => response()->json([
                    'store_id' => StoreContext::fromRequest($request)?->id,
                    'role' => StoreContext::roleFromRequest($request)?->value,
                ]));
            });

        $owner = new User;
        $owner->id = 10;

        $staff = new User;
        $staff->id = 20;

        $outsider = new User;
        $outsider->id = 99;

        $this->actingAs($owner)
            ->getJson('/api/v1/_test/stores/toko-utama/manage')
            ->assertOk()
            ->assertJsonPath('store_id', 1)
            ->assertJsonPath('role', StoreRole::OWNER->value);

        $this->actingAs($staff)
            ->getJson('/api/v1/_test/stores/toko-utama/manage')
            ->assertStatus(403)
            ->assertJsonPath('error_code', ApiErrorCode::FORBIDDEN->value);

        $this->actingAs($outsider)
            ->getJson('/api/v1/_test/stores/toko-utama/manage')
            ->assertStatus(403)
            ->assertJsonPath('error_code', ApiErrorCode::FORBIDDEN->value);

        $this->actingAs($owner)
            ->getJson('/api/v1/_test/stores/toko-nonaktif/manage')
            ->assertStatus(404)
            ->assertJsonPath('error_code', ApiErrorCode::NOT_FOUND->value);
    }
}
