<?php

namespace App\Repositories\Contracts;

use App\Enums\StoreRole;
use App\Models\Store;
use App\Support\StoreContext;

interface StoreRepositoryContract
{
    public function findActiveById(int $storeId): ?Store;

    public function findActiveBySlug(string $slug): ?Store;

    public function findContextBySlug(string $slug): ?StoreContext;

    public function findDefaultContext(): ?StoreContext;

    public function findMemberRole(int $storeId, int $userId): ?StoreRole;
}
