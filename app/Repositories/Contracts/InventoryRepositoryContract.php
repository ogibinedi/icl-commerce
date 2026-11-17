<?php

namespace App\Repositories\Contracts;

use App\Models\Inventory;

interface InventoryRepositoryContract
{
    public function createInitial(int $variantId, int $qtyOnHand): Inventory;

    public function findByVariantId(int $variantId): ?Inventory;

    public function reserveStock(int $variantId, int $qty): bool;

    public function releaseReservedStock(int $variantId, int $qty): bool;

    public function deductShippedStock(int $variantId, int $qty): bool;

    public function adjustOnHandStock(int $variantId, int $delta): bool;
}
