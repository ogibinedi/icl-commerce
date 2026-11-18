<?php

namespace App\Services;

use App\Enums\StoreStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CartItemAddon;
use App\Models\Product;
use App\Models\ProductAddonOption;
use App\Models\ProductVariant;
use App\Models\User;
use App\Repositories\Contracts\CartRepositoryContract;
use App\Repositories\Contracts\InventoryRepositoryContract;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function __construct(
        private readonly CartRepositoryContract $carts,
        private readonly InventoryRepositoryContract $inventories,
    ) {}

    /**
     * Build a deterministic configuration hash for a set of addon option IDs.
     *
     * @param  list<int>  $addonOptionIds
     */
    public static function configurationHash(array $addonOptionIds): string
    {
        $normalized = self::normalizeAddonIds($addonOptionIds);

        if ($normalized === []) {
            return '';
        }

        return hash('sha256', implode(',', $normalized));
    }

    /**
     * @param  list<int|string>  $addonOptionIds
     * @return list<int>
     */
    public static function normalizeAddonIds(array $addonOptionIds): array
    {
        $ids = array_values(array_unique(array_map(
            static fn (int|string $id): int => (int) $id,
            $addonOptionIds,
        )));
        sort($ids, SORT_NUMERIC);

        return $ids;
    }

    public function getCart(?User $user, ?string $guestTokenHash): ?Cart
    {
        $cart = $this->findExistingCart($user, $guestTokenHash);

        return $cart !== null ? $this->carts->loadDetails($cart) : null;
    }

    /**
     * @param  list<int>  $addonOptionIds
     */
    public function addItem(
        ?User $user,
        ?string $guestTokenHash,
        int $variantId,
        int $qty,
        array $addonOptionIds = [],
        ?string $note = null,
    ): Cart {
        $normalizedAddonIds = self::normalizeAddonIds($addonOptionIds);
        $variant = $this->loadPurchasableVariantOrFail($variantId);
        $selectedAddons = $this->validateAddonOptions($variant, $normalizedAddonIds);
        $configHash = self::configurationHash($normalizedAddonIds);

        $cart = DB::transaction(function () use (
            $user,
            $guestTokenHash,
            $variant,
            $qty,
            $selectedAddons,
            $configHash,
            $note
        ): Cart {
            $cart = $this->resolveOrCreateCart($user, $guestTokenHash);
            Cart::query()->whereKey($cart->id)->lockForUpdate()->first();

            $existingItems = CartItem::query()
                ->where('cart_id', $cart->id)
                ->with(['variant', 'addons.addonOption.linkedVariant'])
                ->get();

            /** @var ?CartItem $matchingItem */
            $matchingItem = $existingItems->first(
                static fn (CartItem $item): bool => $item->variant_id === $variant->id
                    && $item->configuration_hash === $configHash,
            );

            $targetQty = ($matchingItem?->qty ?? 0) + $qty;

            $this->assertProjectedStockAvailable(
                $existingItems,
                $matchingItem?->id,
                $variant,
                $selectedAddons,
                $targetQty,
            );

            if ($matchingItem !== null) {
                $matchingItem->qty = $targetQty;
                if ($note !== null) {
                    $matchingItem->note = $note;
                }
                $matchingItem->save();
            } else {
                $createdItem = CartItem::query()->create([
                    'cart_id' => $cart->id,
                    'variant_id' => $variant->id,
                    'configuration_hash' => $configHash,
                    'qty' => $targetQty,
                    'note' => $note,
                ]);

                foreach ($selectedAddons as $addonOption) {
                    CartItemAddon::query()->create([
                        'cart_item_id' => $createdItem->id,
                        'addon_option_id' => $addonOption->id,
                    ]);
                }
            }

            return $cart;
        }, 3);

        return $this->carts->loadDetails($cart);
    }

    public function updateItem(
        ?User $user,
        ?string $guestTokenHash,
        int $cartItemId,
        int $qty,
        bool $hasNote = false,
        ?string $note = null,
    ): Cart {
        $cart = $this->findExistingCart($user, $guestTokenHash);
        if ($cart === null) {
            abort(404, 'Item keranjang tidak ditemukan.');
        }

        $updatedCart = DB::transaction(function () use ($cart, $cartItemId, $qty, $hasNote, $note): Cart {
            Cart::query()->whereKey($cart->id)->lockForUpdate()->first();

            $existingItems = CartItem::query()
                ->where('cart_id', $cart->id)
                ->with(['variant.product.store', 'variant.inventory', 'addons.addonOption.linkedVariant'])
                ->get();

            /** @var ?CartItem $targetItem */
            $targetItem = $existingItems->firstWhere('id', $cartItemId);
            if ($targetItem === null) {
                abort(404, 'Item keranjang tidak ditemukan.');
            }

            $variant = $this->loadPurchasableVariantOrFail($targetItem->variant_id);
            $addonIds = $targetItem->addons->pluck('addon_option_id')->map(static fn (mixed $id): int => (int) $id)->all();
            $selectedAddons = $this->validateAddonOptions($variant, $addonIds);

            $this->assertProjectedStockAvailable(
                $existingItems,
                $targetItem->id,
                $variant,
                $selectedAddons,
                $qty,
            );

            $targetItem->qty = $qty;
            if ($hasNote) {
                $targetItem->note = $note;
            }
            $targetItem->save();

            return $cart;
        }, 3);

        return $this->carts->loadDetails($updatedCart);
    }

    public function removeItem(?User $user, ?string $guestTokenHash, int $cartItemId): ?Cart
    {
        $cart = $this->findExistingCart($user, $guestTokenHash);
        if ($cart === null) {
            abort(404, 'Item keranjang tidak ditemukan.');
        }

        DB::transaction(function () use ($cart, $cartItemId): void {
            Cart::query()->whereKey($cart->id)->lockForUpdate()->first();

            $deleted = CartItem::query()
                ->where('cart_id', $cart->id)
                ->where('id', $cartItemId)
                ->delete();

            if ($deleted === 0) {
                abort(404, 'Item keranjang tidak ditemukan.');
            }
        }, 3);

        return $this->carts->loadDetails($cart);
    }

    public function clearCart(?User $user, ?string $guestTokenHash): ?Cart
    {
        $cart = $this->findExistingCart($user, $guestTokenHash);
        if ($cart === null) {
            return null;
        }

        DB::transaction(function () use ($cart): void {
            Cart::query()->whereKey($cart->id)->lockForUpdate()->first();
            $this->carts->clearItems($cart);
        }, 3);

        return $this->carts->loadDetails($cart);
    }

    /**
     * Merge any guest cart items into the authenticated user's cart upon login or registration.
     * Designed to be resilient and never block authentication.
     */
    public function mergeGuestCartIntoUser(User $user, ?string $guestTokenHash): void
    {
        if ($guestTokenHash === null || $guestTokenHash === '') {
            return;
        }

        DB::transaction(function () use ($user, $guestTokenHash): void {
            $guestCart = Cart::query()
                ->where('guest_token_hash', $guestTokenHash)
                ->lockForUpdate()
                ->first();

            if ($guestCart === null) {
                return;
            }

            $guestItems = CartItem::query()
                ->where('cart_id', $guestCart->id)
                ->with([
                    'variant.product.store',
                    'variant.inventory',
                    'addons.addonOption.linkedVariant.inventory',
                ])
                ->orderBy('id')
                ->get();

            if ($guestItems->isEmpty()) {
                $this->carts->deleteCart($guestCart);

                return;
            }

            $userCart = $this->carts->findOrCreateForUser($user->id);
            Cart::query()->whereKey($userCart->id)->lockForUpdate()->first();

            $userItems = CartItem::query()
                ->where('cart_id', $userCart->id)
                ->with(['addons'])
                ->get();

            foreach ($guestItems as $guestItem) {
                $variant = $guestItem->variant;
                if ($variant === null || ! $variant->is_active || $variant->product === null || ! $variant->product->is_active) {
                    continue;
                }

                $maxAvailable = $this->computeMaxLineAvailableQty($guestItem);

                /** @var ?CartItem $existing */
                $existing = $userItems->first(
                    static fn (CartItem $item): bool => $item->variant_id === $guestItem->variant_id
                        && $item->configuration_hash === $guestItem->configuration_hash,
                );

                if ($existing !== null) {
                    $combinedQty = $existing->qty + $guestItem->qty;
                    $existing->qty = $maxAvailable > 0 ? min($combinedQty, $maxAvailable) : $existing->qty;
                    if (($existing->note === null || $existing->note === '') && $guestItem->note !== null) {
                        $existing->note = $guestItem->note;
                    }
                    $existing->save();
                } else {
                    $targetQty = $maxAvailable > 0 ? min($guestItem->qty, $maxAvailable) : $guestItem->qty;
                    $created = CartItem::query()->create([
                        'cart_id' => $userCart->id,
                        'variant_id' => $guestItem->variant_id,
                        'configuration_hash' => $guestItem->configuration_hash,
                        'qty' => max(1, $targetQty),
                        'note' => $guestItem->note,
                    ]);

                    foreach ($guestItem->addons as $guestAddon) {
                        CartItemAddon::query()->create([
                            'cart_item_id' => $created->id,
                            'addon_option_id' => $guestAddon->addon_option_id,
                        ]);
                    }

                    $userItems->push($created);
                }
            }

            $this->carts->deleteCart($guestCart);
        }, 3);
    }

    /**
     * Validate a product's addon option selection against group constraints.
     *
     * @param  list<int>  $normalizedAddonIds
     * @return Collection<int, ProductAddonOption>
     */
    public function validateAddonOptions(ProductVariant $variant, array $normalizedAddonIds): Collection
    {
        /** @var Product $product */
        $product = $variant->product;
        $groups = $product->addonGroups;

        /** @var array<int, ProductAddonOption> $allowedOptions */
        $allowedOptions = [];
        foreach ($groups as $group) {
            foreach ($group->options as $option) {
                if ($option->is_active) {
                    $allowedOptions[$option->id] = $option;
                }
            }
        }

        $selected = collect();
        /** @var array<int, list<ProductAddonOption>> $pickedByGroup */
        $pickedByGroup = [];

        foreach ($normalizedAddonIds as $addonId) {
            if (! array_key_exists($addonId, $allowedOptions)) {
                throw ValidationException::withMessages([
                    'addon_option_ids' => ['Opsi tambahan tidak ditemukan, tidak aktif, atau tidak sesuai dengan produk ini.'],
                ]);
            }

            $option = $allowedOptions[$addonId];

            if ($option->linked_variant_id !== null) {
                $linkedVariant = $option->linkedVariant;
                if (
                    $linkedVariant === null
                    || ! $linkedVariant->is_active
                    || $linkedVariant->store_id !== $variant->store_id
                ) {
                    throw ValidationException::withMessages([
                        'addon_option_ids' => ["Komponen tambahan {$option->label} saat ini tidak tersedia."],
                    ]);
                }
            }

            $selected->push($option);
            $pickedByGroup[$option->addon_group_id][] = $option;
        }

        foreach ($groups as $group) {
            $picked = $pickedByGroup[$group->id] ?? [];

            if ($group->is_required && $picked === []) {
                throw ValidationException::withMessages([
                    'addon_option_ids' => ["Grup tambahan {$group->name} wajib dipilih."],
                ]);
            }

            if ($group->selection_mode === 'single' && count($picked) > 1) {
                throw ValidationException::withMessages([
                    'addon_option_ids' => ["Grup tambahan {$group->name} hanya memperbolehkan 1 pilihan."],
                ]);
            }
        }

        return $selected;
    }

    public function loadPurchasableVariantOrFail(int $variantId): ProductVariant
    {
        $variant = ProductVariant::query()
            ->with([
                'inventory',
                'product.store',
                'product.addonGroups.options.linkedVariant.inventory',
            ])
            ->whereKey($variantId)
            ->first();

        if (
            $variant === null
            || ! $variant->is_active
            || $variant->product === null
            || ! $variant->product->is_active
            || $variant->product->store === null
            || $variant->product->store->status !== StoreStatus::ACTIVE
        ) {
            throw ValidationException::withMessages([
                'variant_id' => ['Varian produk tidak ditemukan atau sedang tidak tersedia.'],
            ]);
        }

        return $variant;
    }

    private function findExistingCart(?User $user, ?string $guestTokenHash): ?Cart
    {
        if ($user !== null) {
            return $this->carts->findByUserId($user->id);
        }

        if ($guestTokenHash !== null && $guestTokenHash !== '') {
            return $this->carts->findByGuestTokenHash($guestTokenHash);
        }

        return null;
    }

    private function resolveOrCreateCart(?User $user, ?string $guestTokenHash): Cart
    {
        if ($user !== null) {
            return $this->carts->findOrCreateForUser($user->id);
        }

        if ($guestTokenHash !== null && $guestTokenHash !== '') {
            return $this->carts->findOrCreateForGuest($guestTokenHash);
        }

        abort(401, 'Autentikasi atau X-Guest-Token diperlukan.');
    }

    /**
     * Check aggregate demand across the entire cart for every touched variant (main + linked addons).
     *
     * @param  Collection<int, CartItem>  $existingItems
     * @param  Collection<int, ProductAddonOption>  $selectedAddons
     */
    private function assertProjectedStockAvailable(
        Collection $existingItems,
        ?int $replacingCartItemId,
        ProductVariant $targetVariant,
        Collection $selectedAddons,
        int $targetQty,
    ): void {
        /** @var array<int, int> $demandByVariant */
        $demandByVariant = [];
        /** @var array<int, string> $skuByVariant */
        $skuByVariant = [];

        foreach ($existingItems as $item) {
            if ($replacingCartItemId !== null && $item->id === $replacingCartItemId) {
                continue;
            }

            $demandByVariant[$item->variant_id] = ($demandByVariant[$item->variant_id] ?? 0) + $item->qty;
            if ($item->variant !== null) {
                $skuByVariant[$item->variant_id] = $item->variant->sku;
            }

            foreach ($item->addons as $cartAddon) {
                $linkedId = $cartAddon->addonOption?->linked_variant_id;
                if ($linkedId !== null) {
                    $demandByVariant[$linkedId] = ($demandByVariant[$linkedId] ?? 0) + $item->qty;
                    if ($cartAddon->addonOption?->linkedVariant !== null) {
                        $skuByVariant[$linkedId] = $cartAddon->addonOption->linkedVariant->sku;
                    }
                }
            }
        }

        /** @var list<int> $touchedVariantIds */
        $touchedVariantIds = [$targetVariant->id];
        $demandByVariant[$targetVariant->id] = ($demandByVariant[$targetVariant->id] ?? 0) + $targetQty;
        $skuByVariant[$targetVariant->id] = $targetVariant->sku;

        foreach ($selectedAddons as $addon) {
            if ($addon->linked_variant_id !== null) {
                $linkedId = $addon->linked_variant_id;
                $touchedVariantIds[] = $linkedId;
                $demandByVariant[$linkedId] = ($demandByVariant[$linkedId] ?? 0) + $targetQty;
                if ($addon->linkedVariant !== null) {
                    $skuByVariant[$linkedId] = $addon->linkedVariant->sku;
                }
            }
        }

        $touchedVariantIds = array_values(array_unique($touchedVariantIds));
        $inventories = $this->inventories->findManyByVariantIds($touchedVariantIds);

        $shortages = [];
        foreach ($touchedVariantIds as $variantId) {
            $inventory = $inventories->get($variantId);
            $available = $inventory !== null ? $inventory->availableQty() : 0;
            $requested = $demandByVariant[$variantId] ?? 0;

            if ($requested > $available) {
                $shortages[] = [
                    'variant_id' => $variantId,
                    'sku' => $skuByVariant[$variantId] ?? null,
                    'requested' => $requested,
                    'available' => $available,
                ];
            }
        }

        if ($shortages !== []) {
            throw new InsufficientStockException(
                'Jumlah yang diminta melebihi stok tersedia.',
                $shortages,
            );
        }
    }

    private function computeMaxLineAvailableQty(CartItem $item): int
    {
        $limits = [
            $item->variant?->inventory?->availableQty() ?? 0,
        ];

        foreach ($item->addons as $cartAddon) {
            $linked = $cartAddon->addonOption?->linkedVariant;
            if ($linked !== null) {
                $limits[] = $linked->inventory?->availableQty() ?? 0;
            }
        }

        return max(0, min($limits));
    }
}
