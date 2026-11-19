<?php

use App\Http\Controllers\Api\V1\Admin\AttributeController;
use App\Http\Controllers\Api\V1\Admin\CategoryController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\CartController;
use App\Http\Controllers\Api\V1\CheckoutController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\Public\CategoryController as PublicCategoryController;
use App\Http\Controllers\Api\V1\Public\ProductController as PublicProductController;
use App\Http\Controllers\Api\V1\Public\StoreController as PublicStoreController;
use App\Http\Controllers\Api\V1\StoreAdmin\AttributeOptionController as StoreAdminAttributeOptionController;
use App\Http\Controllers\Api\V1\StoreAdmin\ManualPaymentController as StoreAdminManualPaymentController;
use App\Http\Controllers\Api\V1\StoreAdmin\ProductController as StoreAdminProductController;
use App\Http\Controllers\Api\V1\StoreAdmin\ProductImageController as StoreAdminProductImageController;
use App\Http\Controllers\Api\V1\StoreAdmin\VariantStockController as StoreAdminVariantStockController;
use App\Http\Controllers\Api\V1\Webhook\MidtransWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)
    ->middleware('throttle:api')
    ->name('health');

Route::middleware('throttle:api')->group(function (): void {
    Route::get('/categories', [PublicCategoryController::class, 'index'])->name('categories.index');
    Route::get('/categories/{slug}/attributes', [PublicCategoryController::class, 'attributes'])->name('categories.attributes');
    Route::get('/stores/{slug}', [PublicStoreController::class, 'show'])->name('stores.show');
    Route::get('/stores/{storeSlug}/products/{productSlug}', [PublicProductController::class, 'showInStore'])->name('stores.products.show');
    Route::get('/products', [PublicProductController::class, 'index'])->name('products.index');
    Route::get('/products/{slug}', [PublicProductController::class, 'show'])->name('products.show');
});

Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::post('/register', RegisterController::class)
        ->middleware(['guest.token:optional', 'throttle:auth'])
        ->name('register');

    Route::post('/login', LoginController::class)
        ->middleware(['guest.token:optional', 'throttle:auth'])
        ->name('login');

    Route::post('/logout', LogoutController::class)
        ->middleware(['auth:sanctum', 'throttle:api'])
        ->name('logout');
});

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::get('/me', [MeController::class, 'show'])->name('me.show');
    Route::put('/me', [MeController::class, 'update'])->name('me.update');
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
});

Route::prefix('cart')
    ->name('cart.')
    ->middleware(['guest.token:required', 'throttle:api'])
    ->group(function (): void {
        Route::get('/', [CartController::class, 'show'])->name('show');
        Route::post('/items', [CartController::class, 'storeItem'])->name('items.store');
        Route::patch('/items/{cartItemId}', [CartController::class, 'updateItem'])
            ->whereNumber('cartItemId')
            ->name('items.update');
        Route::delete('/items/{cartItemId}', [CartController::class, 'destroyItem'])
            ->whereNumber('cartItemId')
            ->name('items.destroy');
        Route::delete('/', [CartController::class, 'clear'])->name('clear');
    });

Route::post('/checkout', [CheckoutController::class, 'store'])
    ->middleware(['guest.token:required', 'throttle:checkout'])
    ->name('checkout.store');

Route::get('/checkouts/{code}', [CheckoutController::class, 'show'])
    ->middleware(['guest.token:optional', 'throttle:guest-lookup'])
    ->name('checkouts.show');

Route::prefix('checkouts/{code}/payments')
    ->name('checkouts.payments.')
    ->middleware(['guest.token:optional', 'throttle:checkout'])
    ->group(function (): void {
        Route::post('/midtrans', [PaymentController::class, 'initiateMidtrans'])->name('midtrans');
        Route::post('/manual', [PaymentController::class, 'initiateManual'])->name('manual');
        Route::post('/manual/proof', [PaymentController::class, 'uploadManualProof'])->name('manual.proof');
    });

Route::post('/webhooks/midtrans', MidtransWebhookController::class)
    ->middleware('throttle:webhooks')
    ->name('webhooks.midtrans');

Route::get('/orders/{code}', [OrderController::class, 'show'])
    ->middleware(['guest.token:optional', 'throttle:guest-lookup'])
    ->name('orders.show');

Route::post('/orders/{code}/cancel', [OrderController::class, 'cancel'])
    ->middleware(['guest.token:optional', 'throttle:api'])
    ->name('orders.cancel');

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth:sanctum', 'super.admin', 'throttle:api'])
    ->group(function (): void {
        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::patch('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::put('/categories/{category}/attributes', [CategoryController::class, 'syncAttributes'])->name('categories.attributes.sync');

        Route::get('/attributes', [AttributeController::class, 'index'])->name('attributes.index');
        Route::post('/attributes', [AttributeController::class, 'store'])->name('attributes.store');
    });

Route::prefix('stores/{store}/admin')
    ->name('stores.admin.')
    ->middleware(['auth:sanctum', 'store.context', 'store.member:owner,admin,staff', 'throttle:api'])
    ->group(function (): void {
        Route::get('/products', [StoreAdminProductController::class, 'index'])->name('products.index');
        Route::post('/products', [StoreAdminProductController::class, 'store'])->name('products.store');
        Route::get('/products/{productId}', [StoreAdminProductController::class, 'show'])->name('products.show');
        Route::patch('/products/{productId}', [StoreAdminProductController::class, 'update'])->name('products.update');
        Route::delete('/products/{productId}', [StoreAdminProductController::class, 'destroy'])->name('products.destroy');

        Route::post('/products/{productId}/images', [StoreAdminProductImageController::class, 'store'])->name('products.images.store');
        Route::delete('/products/{productId}/images/{imageId}', [StoreAdminProductImageController::class, 'destroy'])->name('products.images.destroy');

        Route::patch('/variants/{variantId}/stock', StoreAdminVariantStockController::class)->name('variants.stock.adjust');
        Route::post('/attributes/{attributeCode}/options', StoreAdminAttributeOptionController::class)->name('attributes.options.store');
    });

Route::prefix('stores/{store}/admin')
    ->name('stores.admin.')
    ->middleware(['auth:sanctum', 'store.context', 'store.member:owner,admin', 'throttle:api'])
    ->group(function (): void {
        Route::get('/payments/manual', [StoreAdminManualPaymentController::class, 'index'])
            ->name('payments.manual.index');
        Route::get('/payments/{paymentId}/proof', [StoreAdminManualPaymentController::class, 'downloadProof'])
            ->whereNumber('paymentId')
            ->name('payments.manual.proof');
        Route::post('/payments/{paymentId}/verify', [StoreAdminManualPaymentController::class, 'verify'])
            ->whereNumber('paymentId')
            ->name('payments.manual.verify');
    });
