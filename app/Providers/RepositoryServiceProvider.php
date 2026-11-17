<?php

namespace App\Providers;

use App\Repositories\Contracts\InventoryRepositoryContract;
use App\Repositories\Contracts\ProductRepositoryContract;
use App\Repositories\Contracts\StoreRepositoryContract;
use App\Repositories\Eloquent\EloquentInventoryRepository;
use App\Repositories\Eloquent\EloquentProductRepository;
use App\Repositories\Eloquent\EloquentStoreRepository;
use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * Register repository interface bindings.
     */
    public function register(): void
    {
        $this->app->bind(StoreRepositoryContract::class, EloquentStoreRepository::class);
        $this->app->bind(ProductRepositoryContract::class, EloquentProductRepository::class);
        $this->app->bind(InventoryRepositoryContract::class, EloquentInventoryRepository::class);
    }
}
