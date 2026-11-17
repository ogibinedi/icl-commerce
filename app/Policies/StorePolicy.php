<?php

namespace App\Policies;

use App\Enums\StoreRole;
use App\Models\Store;
use App\Models\User;
use App\Repositories\Contracts\StoreRepositoryContract;

class StorePolicy
{
    public function __construct(
        private readonly StoreRepositoryContract $stores,
    ) {}

    public function viewAdmin(User $user, Store $store): bool
    {
        return $this->resolveRole($user, $store) !== null;
    }

    public function manageCatalog(User $user, Store $store): bool
    {
        $role = $this->resolveRole($user, $store);

        return $role !== null && $role->canManageCatalog();
    }

    public function manageOrders(User $user, Store $store): bool
    {
        $role = $this->resolveRole($user, $store);

        return $role !== null && $role->canManageOrders();
    }

    public function manageMembers(User $user, Store $store): bool
    {
        if ($user->is_super_admin) {
            return true;
        }

        $role = $this->resolveRole($user, $store);

        return $role !== null && $role->canManageMembers();
    }

    private function resolveRole(User $user, Store $store): ?StoreRole
    {
        return $this->stores->findMemberRole($store->id, $user->id);
    }
}
