<?php

namespace App\Repositories\Eloquent;

use App\Models\Order;
use App\Models\Shipment;
use App\Repositories\Contracts\ShipmentRepositoryContract;

class EloquentShipmentRepository implements ShipmentRepositoryContract
{
    public function findByOrderId(int $orderId): ?Shipment
    {
        return Shipment::query()
            ->where('order_id', $orderId)
            ->first();
    }

    public function findByOrderIdForUpdate(int $orderId): ?Shipment
    {
        return Shipment::query()
            ->where('order_id', $orderId)
            ->lockForUpdate()
            ->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function upsertForOrder(Order $order, array $attributes): Shipment
    {
        return Shipment::query()->updateOrCreate(
            ['order_id' => $order->id],
            $attributes,
        );
    }
}
