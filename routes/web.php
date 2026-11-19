<?php

use App\Http\Controllers\Web\Admin\CmsSettingsPageController;
use App\Http\Controllers\Web\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Web\Auth\AccountController;
use App\Http\Controllers\Web\Auth\LoginController;
use App\Http\Controllers\Web\Auth\RegisterController;
use App\Http\Controllers\Web\CheckoutPageController;
use App\Http\Controllers\Web\CmsPageController;
use App\Http\Controllers\Web\SitemapController;
use App\Http\Controllers\Web\StoreAdmin\DashboardPageController as StoreAdminDashboardPageController;
use App\Http\Controllers\Web\StoreAdmin\MemberPageController as StoreAdminMemberPageController;
use App\Http\Controllers\Web\StoreAdmin\OrderPageController as StoreAdminOrderPageController;
use App\Http\Controllers\Web\StoreAdmin\ProductPageController as StoreAdminProductPageController;
use App\Http\Controllers\Web\StoreAdmin\SettingsPageController as StoreAdminSettingsPageController;
use App\Http\Controllers\Web\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:web-search')->group(function (): void {
    Route::get('/catalog', [StorefrontController::class, 'index'])->name('catalog');
});

Route::middleware('throttle:web-public')->group(function (): void {
    Route::get('/', [StorefrontController::class, 'index'])->name('home');
    Route::get('/products/{slug}', [StorefrontController::class, 'show'])->name('products.show');
    Route::get('/stores/{slug}', [StorefrontController::class, 'store'])->name('stores.show');
    Route::get('/stores/{storeSlug}/products/{productSlug}', [StorefrontController::class, 'showInStore'])->name('stores.products.show');
    Route::get('/cart', [CheckoutPageController::class, 'cart'])->name('cart.index');
    Route::get('/checkout', [CheckoutPageController::class, 'checkout'])->name('checkout.index');
    Route::get('/cek-pesanan', [CheckoutPageController::class, 'guestLookup'])->name('orders.guest_lookup');
    Route::get('/wishlist', [CheckoutPageController::class, 'wishlist'])->name('wishlist.index');
    Route::get('/pages/{slug}', [CmsPageController::class, 'show'])->name('pages.show');
    Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware(['guest.token:optional', 'throttle:auth'])
        ->name('login.store');

    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])
        ->middleware(['guest.token:optional', 'throttle:auth'])
        ->name('register.store');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/account', AccountController::class)->middleware('active.user')->name('account');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'active.user', 'super.admin'])
    ->group(function (): void {
        Route::get('/', AdminDashboardController::class)->name('dashboard');
        Route::get('/cms', CmsSettingsPageController::class)->name('cms');
    });

Route::prefix('stores/{store}/admin')
    ->name('store.admin.')
    ->middleware(['auth', 'active.user', 'store.context', 'store.member:owner,admin,staff'])
    ->group(function (): void {
        Route::get('/', StoreAdminDashboardPageController::class)->name('dashboard');
        Route::get('/products', StoreAdminProductPageController::class)->name('products.index');
        Route::get('/orders', StoreAdminOrderPageController::class)->name('orders.index');
        Route::get('/members', StoreAdminMemberPageController::class)
            ->middleware('store.member:owner')
            ->name('members.index');
        Route::get('/settings', StoreAdminSettingsPageController::class)
            ->middleware('store.member:owner')
            ->name('settings');
    });
