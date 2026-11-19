<?php

namespace App\Repositories\Contracts;

use App\Models\Order;
use App\Models\Shipment;

interface ShipmentRepositoryContract
{
    public function findByOrderId(int $orderId): ?Shipment;

    public function findByOrderIdForUpdate(int $orderId): ?Shipment;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function upsertForOrder(Order $order, array $attributes): Shipment;
}
