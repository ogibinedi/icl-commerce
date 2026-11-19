<?php

namespace App\Providers;

use App\Repositories\Contracts\CartRepositoryContract;
use App\Repositories\Contracts\CheckoutRepositoryContract;
use App\Repositories\Contracts\InventoryRepositoryContract;
use App\Repositories\Contracts\OrderRepositoryContract;
use App\Repositories\Contracts\PaymentRepositoryContract;
use App\Repositories\Contracts\ProductRepositoryContract;
use App\Repositories\Contracts\ShipmentRepositoryContract;
use App\Repositories\Contracts\StoreRepositoryContract;
use App\Repositories\Eloquent\EloquentCartRepository;
use App\Repositories\Eloquent\EloquentCheckoutRepository;
use App\Repositories\Eloquent\EloquentInventoryRepository;
use App\Repositories\Eloquent\EloquentOrderRepository;
use App\Repositories\Eloquent\EloquentPaymentRepository;
use App\Repositories\Eloquent\EloquentProductRepository;
use App\Repositories\Eloquent\EloquentShipmentRepository;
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
        $this->app->bind(CartRepositoryContract::class, EloquentCartRepository::class);
        $this->app->bind(CheckoutRepositoryContract::class, EloquentCheckoutRepository::class);
        $this->app->bind(OrderRepositoryContract::class, EloquentOrderRepository::class);
        $this->app->bind(PaymentRepositoryContract::class, EloquentPaymentRepository::class);
        $this->app->bind(ShipmentRepositoryContract::class, EloquentShipmentRepository::class);
    }
}
