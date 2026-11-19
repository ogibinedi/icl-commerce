<?php

namespace App\Repositories\Eloquent;

use App\Models\Checkout;
use App\Repositories\Contracts\CheckoutRepositoryContract;

class EloquentCheckoutRepository implements CheckoutRepositoryContract
{
    public function findByIdempotencyKey(string $idempotencyKey): ?Checkout
    {
        return Checkout::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }

    public function findByActorAndIdempotencyKey(string $actorScope, string $idempotencyKey): ?Checkout
    {
        return Checkout::query()
            ->where('actor_scope', $actorScope)
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }

    public function findByCode(string $code): ?Checkout
    {
        return Checkout::query()
            ->where('code', $code)
            ->first();
    }

    public function loadDetails(Checkout $checkout): Checkout
    {
        return $checkout->load([
            'orders' => static function ($query): void {
                $query->orderBy('id');
            },
            'orders.store',
            'orders.shipment',
            'orders.items' => static function ($query): void {
                $query->orderBy('id');
            },
            'orders.items.addons' => static function ($query): void {
                $query->orderBy('id');
            },
            'orders.statusHistories',
            'payments' => static function ($query): void {
                $query->latest('id');
            },
        ]);
    }
}
