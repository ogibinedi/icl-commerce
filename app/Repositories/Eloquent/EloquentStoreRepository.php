<?php

namespace App\Repositories\Eloquent;

use App\Enums\StoreRole;
use App\Enums\StoreStatus;
use App\Models\Store;
use App\Models\StoreMember;
use App\Repositories\Contracts\StoreRepositoryContract;
use App\Support\StoreContext;

class EloquentStoreRepository implements StoreRepositoryContract
{
    public function findActiveById(int $storeId): ?Store
    {
        return Store::query()
            ->where('id', $storeId)
            ->where('status', StoreStatus::ACTIVE)
            ->first();
    }

    public function findActiveBySlug(string $slug): ?Store
    {
        return Store::query()
            ->where('slug', $slug)
            ->where('status', StoreStatus::ACTIVE)
            ->first();
    }

    public function findContextBySlug(string $slug): ?StoreContext
    {
        $store = Store::query()->where('slug', $slug)->first();

        return $store !== null ? $this->toContext($store) : null;
    }

    public function findDefaultContext(): ?StoreContext
    {
        $store = Store::query()->where('is_default', true)->first();

        return $store !== null ? $this->toContext($store) : null;
    }

    public function findMemberRole(int $storeId, int $userId): ?StoreRole
    {
        $member = StoreMember::query()
            ->where('store_id', $storeId)
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->first();

        return $member?->role;
    }

    private function toContext(Store $store): StoreContext
    {
        return new StoreContext(
            id: $store->id,
            name: $store->name,
            slug: $store->slug,
            status: $store->status,
            originDestinationCode: $store->origin_destination_code,
            supportsPickup: $store->supports_pickup,
            isDefault: $store->is_default,
        );
    }
}
