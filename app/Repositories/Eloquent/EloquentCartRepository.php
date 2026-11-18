<?php

namespace App\Repositories\Eloquent;

use App\Models\Cart;
use App\Repositories\Contracts\CartRepositoryContract;
use Illuminate\Database\QueryException;

class EloquentCartRepository implements CartRepositoryContract
{
    public function findByUserId(int $userId): ?Cart
    {
        return Cart::query()->where('user_id', $userId)->first();
    }

    public function findByGuestTokenHash(string $guestTokenHash): ?Cart
    {
        return Cart::query()->where('guest_token_hash', $guestTokenHash)->first();
    }

    public function findOrCreateForUser(int $userId): Cart
    {
        $existing = $this->findByUserId($userId);
        if ($existing !== null) {
            return $existing;
        }

        try {
            return Cart::query()->create([
                'user_id' => $userId,
                'guest_token_hash' => null,
            ]);
        } catch (QueryException) {
            return Cart::query()->where('user_id', $userId)->firstOrFail();
        }
    }

    public function findOrCreateForGuest(string $guestTokenHash): Cart
    {
        $existing = $this->findByGuestTokenHash($guestTokenHash);
        if ($existing !== null) {
            return $existing;
        }

        try {
            return Cart::query()->create([
                'user_id' => null,
                'guest_token_hash' => $guestTokenHash,
            ]);
        } catch (QueryException) {
            return Cart::query()->where('guest_token_hash', $guestTokenHash)->firstOrFail();
        }
    }

    public function loadDetails(Cart $cart): Cart
    {
        return $cart->load([
            'items' => static function ($query): void {
                $query->orderBy('id');
            },
            'items.variant.inventory',
            'items.variant.images',
            'items.variant.optionValues.attribute',
            'items.variant.optionValues.option',
            'items.variant.product.store',
            'items.variant.product.images',
            'items.variant.product.addonGroups.options',
            'items.addons' => static function ($query): void {
                $query->orderBy('id');
            },
            'items.addons.addonOption.group',
            'items.addons.addonOption.linkedVariant.inventory',
            'items.addons.addonOption.linkedVariant.product',
        ]);
    }

    public function clearItems(Cart $cart): void
    {
        $cart->items()->delete();
    }

    public function deleteCart(Cart $cart): void
    {
        $cart->delete();
    }
}
