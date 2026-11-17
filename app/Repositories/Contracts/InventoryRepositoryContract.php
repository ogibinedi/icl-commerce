<?php

namespace App\Repositories\Contracts;

interface InventoryRepositoryContract
{
    public function reserveStock(int $variantId, int $qty): bool;

    public function releaseReservedStock(int $variantId, int $qty): bool;

    public function deductShippedStock(int $variantId, int $qty): bool;

    public function adjustOnHandStock(int $variantId, int $delta): bool;
}
