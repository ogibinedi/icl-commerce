<?php

namespace App\Repositories\Contracts;

use App\Models\Cart;

interface CartRepositoryContract
{
    public function findByUserId(int $userId): ?Cart;

    public function findByGuestTokenHash(string $guestTokenHash): ?Cart;

    public function findOrCreateForUser(int $userId): Cart;

    public function findOrCreateForGuest(string $guestTokenHash): Cart;

    public function loadDetails(Cart $cart): Cart;

    public function clearItems(Cart $cart): void;

    public function deleteCart(Cart $cart): void;
}
