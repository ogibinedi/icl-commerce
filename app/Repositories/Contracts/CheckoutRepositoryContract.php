<?php

namespace App\Repositories\Contracts;

use App\Models\Checkout;

interface CheckoutRepositoryContract
{
    public function findByIdempotencyKey(string $idempotencyKey): ?Checkout;

    public function findByActorAndIdempotencyKey(string $actorScope, string $idempotencyKey): ?Checkout;

    public function findByCode(string $code): ?Checkout;

    public function loadDetails(Checkout $checkout): Checkout;
}
