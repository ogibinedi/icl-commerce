<?php

namespace App\Services;

use App\Enums\StoreStatus;
use App\Models\Product;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WishlistService
{
    /**
     * @return Collection<int, Product>
     */
    public function listProducts(?User $user, ?string $guestTokenHash): Collection
    {
        if (! $this->hasValidActor($user, $guestTokenHash)) {
            return collect();
        }

        $items = $this->actorQuery($user, $guestTokenHash)
            ->orderByDesc('id')
            ->with([
                'product' => static function ($query): void {
                    $query->where('is_active', true)
                        ->whereHas('store', static function (Builder $storeQuery): void {
                            $storeQuery->where('status', StoreStatus::ACTIVE->value);
                        })
                        ->with([
                            'store:id,name,slug,is_default,status',
                            'category:id,name,slug',
                            'images' => static function ($imgQuery): void {
                                $imgQuery->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id');
                            },
                            'variants' => static function ($variantQuery): void {
                                $variantQuery->where('is_active', true)
                                    ->with('inventory')
                                    ->orderByDesc('is_default')
                                    ->orderBy('id');
                            },
                            'addonGroups' => static function ($groupQuery): void {
                                $groupQuery->where('is_required', true)->select(['id', 'product_id', 'is_required']);
                            },
                        ]);
                },
            ])
            ->get();

        return $items
            ->pluck('product')
            ->filter(static fn (mixed $product): bool => $product instanceof Product)
            ->values();
    }

    /**
     * @return list<int>
     */
    public function getProductIds(?User $user, ?string $guestTokenHash): array
    {
        if (! $this->hasValidActor($user, $guestTokenHash)) {
            return [];
        }

        /** @var list<int> $ids */
        $ids = $this->actorQuery($user, $guestTokenHash)
            ->whereHas('product', static function (Builder $query): void {
                $query->where('is_active', true)
                    ->whereHas('store', static function (Builder $storeQuery): void {
                        $storeQuery->where('status', StoreStatus::ACTIVE->value);
                    });
            })
            ->orderByDesc('id')
            ->pluck('product_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        return $ids;
    }

    /**
     * @return array{wishlisted: bool, product_ids: list<int>}
     */
    public function addProduct(?User $user, ?string $guestTokenHash, int $productId): array
    {
        $this->assertActor($user, $guestTokenHash);
        $this->findActiveProductOrFail($productId);

        $attributes = $this->actorAttributes($user, $guestTokenHash, $productId);

        try {
            WishlistItem::query()->firstOrCreate($attributes);
        } catch (QueryException $e) {
            if (! $this->isDuplicateException($e)) {
                throw $e;
            }
        }

        return [
            'wishlisted' => true,
            'product_ids' => $this->getProductIds($user, $guestTokenHash),
        ];
    }

    /**
     * @return array{wishlisted: bool, product_ids: list<int>}
     */
    public function removeProduct(?User $user, ?string $guestTokenHash, int $productId): array
    {
        $this->assertActor($user, $guestTokenHash);

        $this->actorQuery($user, $guestTokenHash)
            ->where('product_id', $productId)
            ->delete();

        return [
            'wishlisted' => false,
            'product_ids' => $this->getProductIds($user, $guestTokenHash),
        ];
    }

    /**
     * @return array{wishlisted: bool, product_ids: list<int>}
     */
    public function toggleProduct(?User $user, ?string $guestTokenHash, int $productId): array
    {
        $this->assertActor($user, $guestTokenHash);

        $deleted = $this->actorQuery($user, $guestTokenHash)
            ->where('product_id', $productId)
            ->delete();

        if ($deleted > 0) {
            return [
                'wishlisted' => false,
                'product_ids' => $this->getProductIds($user, $guestTokenHash),
            ];
        }

        return $this->addProduct($user, $guestTokenHash, $productId);
    }

    public function mergeGuestWishlistIntoUser(User $user, ?string $guestTokenHash): void
    {
        if ($guestTokenHash === null || trim($guestTokenHash) === '') {
            return;
        }

        DB::transaction(function () use ($user, $guestTokenHash): void {
            $guestProductIds = WishlistItem::query()
                ->where('guest_token_hash', $guestTokenHash)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('product_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            if ($guestProductIds === []) {
                return;
            }

            $existingUserProductIds = WishlistItem::query()
                ->where('user_id', $user->id)
                ->whereIn('product_id', $guestProductIds)
                ->pluck('product_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            foreach ($guestProductIds as $productId) {
                if (in_array($productId, $existingUserProductIds, true)) {
                    continue;
                }

                try {
                    WishlistItem::query()->create([
                        'user_id' => $user->id,
                        'guest_token_hash' => null,
                        'product_id' => $productId,
                    ]);
                } catch (QueryException $e) {
                    if (! $this->isDuplicateException($e)) {
                        throw $e;
                    }
                }
            }

            WishlistItem::query()
                ->where('guest_token_hash', $guestTokenHash)
                ->delete();
        }, 3);
    }

    private function findActiveProductOrFail(int $productId): Product
    {
        $product = Product::query()
            ->whereKey($productId)
            ->where('is_active', true)
            ->whereHas('store', static function (Builder $query): void {
                $query->where('status', StoreStatus::ACTIVE->value);
            })
            ->first();

        if ($product === null) {
            throw ValidationException::withMessages([
                'product_id' => ['Produk tidak ditemukan atau tidak aktif.'],
            ]);
        }

        return $product;
    }

    private function hasValidActor(?User $user, ?string $guestTokenHash): bool
    {
        return $user !== null || ($guestTokenHash !== null && trim($guestTokenHash) !== '');
    }

    private function assertActor(?User $user, ?string $guestTokenHash): void
    {
        if (! $this->hasValidActor($user, $guestTokenHash)) {
            abort(401, 'Autentikasi atau X-Guest-Token diperlukan.');
        }
    }

    /**
     * @return Builder<WishlistItem>
     */
    private function actorQuery(?User $user, ?string $guestTokenHash): Builder
    {
        if ($user !== null) {
            return WishlistItem::query()->where('user_id', $user->id);
        }

        return WishlistItem::query()->where('guest_token_hash', $guestTokenHash);
    }

    /**
     * @return array{user_id: ?int, guest_token_hash: ?string, product_id: int}
     */
    private function actorAttributes(?User $user, ?string $guestTokenHash, int $productId): array
    {
        if ($user !== null) {
            return [
                'user_id' => $user->id,
                'guest_token_hash' => null,
                'product_id' => $productId,
            ];
        }

        return [
            'user_id' => null,
            'guest_token_hash' => $guestTokenHash,
            'product_id' => $productId,
        ];
    }

    private function isDuplicateException(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return $sqlState === '23000' && $driverCode === 1062;
    }
}
