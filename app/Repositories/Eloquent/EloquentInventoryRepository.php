<?php

namespace App\Repositories\Eloquent;

use App\Models\Inventory;
use App\Repositories\Contracts\InventoryRepositoryContract;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EloquentInventoryRepository implements InventoryRepositoryContract
{
    public function createInitial(int $variantId, int $qtyOnHand): Inventory
    {
        return Inventory::query()->create([
            'variant_id' => $variantId,
            'qty_on_hand' => $qtyOnHand,
            'qty_reserved' => 0,
        ]);
    }

    public function findByVariantId(int $variantId): ?Inventory
    {
        return Inventory::query()->where('variant_id', $variantId)->first();
    }

    /**
     * @param  list<int>  $variantIds
     * @return Collection<int, Inventory>
     */
    public function findManyByVariantIds(array $variantIds): Collection
    {
        if ($variantIds === []) {
            return collect();
        }

        return Inventory::query()
            ->whereIn('variant_id', array_values(array_unique($variantIds)))
            ->get()
            ->keyBy('variant_id');
    }

    public function reserveStock(int $variantId, int $qty): bool
    {
        if ($qty <= 0) {
            return false;
        }

        $affected = DB::update(
            'UPDATE inventories
             SET qty_reserved = qty_reserved + ?, updated_at = ?
             WHERE variant_id = ?
               AND (qty_on_hand - qty_reserved) >= ?',
            [$qty, now()->utc(), $variantId, $qty],
        );

        return $affected === 1;
    }

    public function releaseReservedStock(int $variantId, int $qty): bool
    {
        if ($qty <= 0) {
            return false;
        }

        $affected = DB::update(
            'UPDATE inventories
             SET qty_reserved = qty_reserved - ?, updated_at = ?
             WHERE variant_id = ?
               AND qty_reserved >= ?',
            [$qty, now()->utc(), $variantId, $qty],
        );

        return $affected === 1;
    }

    public function deductShippedStock(int $variantId, int $qty): bool
    {
        if ($qty <= 0) {
            return false;
        }

        $affected = DB::update(
            'UPDATE inventories
             SET qty_on_hand = qty_on_hand - ?, qty_reserved = qty_reserved - ?, updated_at = ?
             WHERE variant_id = ?
               AND qty_reserved >= ?
               AND qty_on_hand >= ?',
            [$qty, $qty, now()->utc(), $variantId, $qty, $qty],
        );

        return $affected === 1;
    }

    public function adjustOnHandStock(int $variantId, int $delta): bool
    {
        if ($delta === 0) {
            return true;
        }

        if ($delta > 0) {
            $affected = DB::update(
                'UPDATE inventories
                 SET qty_on_hand = qty_on_hand + ?, updated_at = ?
                 WHERE variant_id = ?',
                [$delta, now()->utc(), $variantId],
            );

            return $affected === 1;
        }

        $decrease = abs($delta);

        $affected = DB::update(
            'UPDATE inventories
             SET qty_on_hand = qty_on_hand - ?, updated_at = ?
             WHERE variant_id = ?
               AND (qty_on_hand - qty_reserved) >= ?',
            [$decrease, now()->utc(), $variantId, $decrease],
        );

        return $affected === 1;
    }
}
