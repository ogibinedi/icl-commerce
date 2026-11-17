<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Repositories\Contracts\StoreRepositoryContract;

class ProductPolicy
{
    public function __construct(
        private readonly StoreRepositoryContract $stores,
    ) {}

    public function viewAny(User $user, Store $store): bool
    {
        return $this->canManageStoreCatalog($user, $store);
    }

    public function create(User $user, Store $store): bool
    {
        return $this->canManageStoreCatalog($user, $store);
    }

    public function update(User $user, Product $product, Store $store): bool
    {
        return $product->store_id === $store->id
            && $this->canManageStoreCatalog($user, $store);
    }

    public function delete(User $user, Product $product, Store $store): bool
    {
        return $product->store_id === $store->id
            && $this->canManageStoreCatalog($user, $store);
    }

    private function canManageStoreCatalog(User $user, Store $store): bool
    {
        $role = $this->stores->findMemberRole($store->id, $user->id);

        return $role !== null && $role->canManageCatalog();
    }
}
