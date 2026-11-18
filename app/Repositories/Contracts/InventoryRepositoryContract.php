<?php

namespace App\Repositories\Contracts;

use App\Models\Inventory;
use Illuminate\Support\Collection;

interface InventoryRepositoryContract
{
    public function createInitial(int $variantId, int $qtyOnHand): Inventory;

    public function findByVariantId(int $variantId): ?Inventory;

    /**
     * @param  list<int>  $variantIds
     * @return Collection<int, Inventory>
     */
    public function findManyByVariantIds(array $variantIds): Collection;

    public function reserveStock(int $variantId, int $qty): bool;

    public function releaseReservedStock(int $variantId, int $qty): bool;

    public function deductShippedStock(int $variantId, int $qty): bool;

    public function adjustOnHandStock(int $variantId, int $delta): bool;
}
