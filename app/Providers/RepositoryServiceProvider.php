<?php

namespace App\Providers;

use App\Repositories\Contracts\StoreRepositoryContract;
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
    }
}
