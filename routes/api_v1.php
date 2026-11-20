<?php

use App\Http\Controllers\Api\V1\Account\AddressController as AccountAddressController;
use App\Http\Controllers\Api\V1\Account\ProductReviewController as AccountProductReviewController;
use App\Http\Controllers\Api\V1\Admin\AttributeController;
use App\Http\Controllers\Api\V1\Admin\CategoryController;
use App\Http\Controllers\Api\V1\Admin\CmsController as AdminCmsController;
use App\Http\Controllers\Api\V1\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\V1\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Api\V1\Admin\StoreController as AdminStoreController;
use App\Http\Controllers\Api\V1\Admin\UserController as AdminUserController;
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
use App\Http\Controllers\Api\V1\Public\ProductReviewController as PublicProductReviewController;
use App\Http\Controllers\Api\V1\Public\StoreController as PublicStoreController;
use App\Http\Controllers\Api\V1\ShippingController;
use App\Http\Controllers\Api\V1\StoreAdmin\AttributeOptionController as StoreAdminAttributeOptionController;
use App\Http\Controllers\Api\V1\StoreAdmin\DashboardController as StoreAdminDashboardController;
use App\Http\Controllers\Api\V1\StoreAdmin\ManualPaymentController as StoreAdminManualPaymentController;
use App\Http\Controllers\Api\V1\StoreAdmin\OrderShippingController as StoreAdminOrderShippingController;
use App\Http\Controllers\Api\V1\StoreAdmin\ProductController as StoreAdminProductController;
use App\Http\Controllers\Api\V1\StoreAdmin\ProductImageController as StoreAdminProductImageController;
use App\Http\Controllers\Api\V1\StoreAdmin\StoreMemberController as StoreAdminStoreMemberController;
use App\Http\Controllers\Api\V1\StoreAdmin\StoreSettingsController as StoreAdminStoreSettingsController;
use App\Http\Controllers\Api\V1\StoreAdmin\VariantStockController as StoreAdminVariantStockController;
use App\Http\Controllers\Api\V1\Webhook\MidtransWebhookController;
use App\Http\Controllers\Api\V1\WishlistController;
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
    Route::get('/products/{productId}/reviews', [PublicProductReviewController::class, 'index'])
        ->whereNumber('productId')
        ->name('products.reviews.index');
    Route::get('/products/{productId}/recommendations', [PublicProductController::class, 'recommendations'])
        ->whereNumber('productId')
        ->name('products.recommendations');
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

Route::middleware(['auth:sanctum', 'active.user', 'throttle:api'])->group(function (): void {
    Route::get('/me', [MeController::class, 'show'])->name('me.show');
    Route::put('/me', [MeController::class, 'update'])->name('me.update');
    Route::put('/me/password', [MeController::class, 'updatePassword'])
        ->middleware('throttle:auth')
        ->name('me.password.update');
    Route::get('/me/addresses', [AccountAddressController::class, 'index'])->name('me.addresses.index');
    Route::post('/me/addresses', [AccountAddressController::class, 'store'])->name('me.addresses.store');
    Route::patch('/me/addresses/{addressId}', [AccountAddressController::class, 'update'])
        ->whereNumber('addressId')
        ->name('me.addresses.update');
    Route::post('/me/addresses/{addressId}/default', [AccountAddressController::class, 'setDefault'])
        ->whereNumber('addressId')
        ->name('me.addresses.default');
    Route::delete('/me/addresses/{addressId}', [AccountAddressController::class, 'destroy'])
        ->whereNumber('addressId')
        ->name('me.addresses.destroy');
    Route::get('/me/products/{productId}/review', [AccountProductReviewController::class, 'show'])
        ->whereNumber('productId')
        ->name('me.products.review.show');
    Route::put('/me/products/{productId}/review', [AccountProductReviewController::class, 'upsert'])
        ->whereNumber('productId')
        ->name('me.products.review.upsert');
    Route::delete('/me/products/{productId}/review', [AccountProductReviewController::class, 'destroy'])
        ->whereNumber('productId')
        ->name('me.products.review.destroy');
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

Route::prefix('wishlist')
    ->name('wishlist.')
    ->group(function (): void {
        Route::get('/', [WishlistController::class, 'index'])
            ->middleware(['guest.token:optional', 'throttle:api'])
            ->name('index');
        Route::post('/toggle', [WishlistController::class, 'toggle'])
            ->middleware(['guest.token:required', 'throttle:api'])
            ->name('toggle');
        Route::post('/items', [WishlistController::class, 'store'])
            ->middleware(['guest.token:required', 'throttle:api'])
            ->name('items.store');
        Route::delete('/items/{productId}', [WishlistController::class, 'destroy'])
            ->whereNumber('productId')
            ->middleware(['guest.token:required', 'throttle:api'])
            ->name('items.destroy');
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

Route::post('/orders/{code}/complete', [OrderController::class, 'complete'])
    ->middleware(['guest.token:optional', 'throttle:api'])
    ->name('orders.complete');

Route::middleware(['guest.token:optional', 'throttle:shipping'])->group(function (): void {
    Route::get('/shipping/destinations', [ShippingController::class, 'destinations'])->name('shipping.destinations');
    Route::get('/shipping/locations/provinces', [ShippingController::class, 'provinces'])->name('shipping.locations.provinces');
    Route::get('/shipping/locations/cities', [ShippingController::class, 'cities'])->name('shipping.locations.cities');
    Route::get('/shipping/locations/districts', [ShippingController::class, 'districts'])->name('shipping.locations.districts');
    Route::post('/shipping/rates', [ShippingController::class, 'rates'])->name('shipping.rates');
    Route::get('/orders/{code}/tracking', [ShippingController::class, 'trackOrder'])->name('orders.tracking');
});

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth:sanctum', 'active.user', 'super.admin', 'throttle:api'])
    ->group(function (): void {
        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::patch('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::put('/categories/{category}/attributes', [CategoryController::class, 'syncAttributes'])->name('categories.attributes.sync');

        Route::get('/attributes', [AttributeController::class, 'index'])->name('attributes.index');
        Route::post('/attributes', [AttributeController::class, 'store'])->name('attributes.store');

        Route::get('/stores', [AdminStoreController::class, 'index'])->name('stores.index');
        Route::post('/stores', [AdminStoreController::class, 'store'])->name('stores.store');
        Route::patch('/stores/{storeId}', [AdminStoreController::class, 'update'])
            ->whereNumber('storeId')
            ->name('stores.update');

        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::patch('/users/{userId}', [AdminUserController::class, 'update'])
            ->whereNumber('userId')
            ->name('users.update');

        Route::get('/payments', [AdminPaymentController::class, 'index'])->name('payments.index');
        Route::get('/dashboard', AdminDashboardController::class)->name('dashboard');

        Route::prefix('cms')->name('cms.')->group(function (): void {
            Route::get('/overview', [AdminCmsController::class, 'overview'])->name('overview');
            Route::put('/settings', [AdminCmsController::class, 'updateSettings'])->name('settings.update');
            Route::post('/pages', [AdminCmsController::class, 'storePage'])->name('pages.store');
            Route::patch('/pages/{pageId}', [AdminCmsController::class, 'updatePage'])
                ->whereNumber('pageId')
                ->name('pages.update');
            Route::delete('/pages/{pageId}', [AdminCmsController::class, 'destroyPage'])
                ->whereNumber('pageId')
                ->name('pages.destroy');
            Route::post('/menus', [AdminCmsController::class, 'storeMenu'])->name('menus.store');
            Route::patch('/menus/{menuId}', [AdminCmsController::class, 'updateMenu'])
                ->whereNumber('menuId')
                ->name('menus.update');
            Route::delete('/menus/{menuId}', [AdminCmsController::class, 'destroyMenu'])
                ->whereNumber('menuId')
                ->name('menus.destroy');
        });
    });

Route::prefix('stores/{store}/admin')
    ->name('stores.admin.')
    ->middleware(['auth:sanctum', 'active.user', 'store.context', 'store.member:owner,admin,staff', 'throttle:api'])
    ->group(function (): void {
        Route::get('/dashboard', StoreAdminDashboardController::class)->name('dashboard');
        Route::get('/products', [StoreAdminProductController::class, 'index'])->name('products.index');
        Route::post('/products', [StoreAdminProductController::class, 'store'])->name('products.store');
        Route::get('/products/{productId}', [StoreAdminProductController::class, 'show'])->name('products.show');
        Route::patch('/products/{productId}', [StoreAdminProductController::class, 'update'])->name('products.update');
        Route::delete('/products/{productId}', [StoreAdminProductController::class, 'destroy'])->name('products.destroy');

        Route::post('/products/{productId}/images', [StoreAdminProductImageController::class, 'store'])
            ->whereNumber('productId')
            ->name('products.images.store');
        Route::match(['post', 'patch'], '/products/{productId}/images/{imageId}', [StoreAdminProductImageController::class, 'update'])
            ->whereNumber(['productId', 'imageId'])
            ->name('products.images.update');
        Route::delete('/products/{productId}/images/{imageId}', [StoreAdminProductImageController::class, 'destroy'])
            ->whereNumber(['productId', 'imageId'])
            ->name('products.images.destroy');

        Route::patch('/variants/{variantId}/stock', StoreAdminVariantStockController::class)->name('variants.stock.adjust');
        Route::post('/attributes/{attributeCode}/options', StoreAdminAttributeOptionController::class)->name('attributes.options.store');

        Route::get('/orders', [StoreAdminOrderShippingController::class, 'index'])->name('orders.index');
        Route::get('/orders/{orderId}', [StoreAdminOrderShippingController::class, 'show'])
            ->whereNumber('orderId')
            ->name('orders.show');
        Route::post('/orders/{orderId}/pack', [StoreAdminOrderShippingController::class, 'pack'])
            ->whereNumber('orderId')
            ->name('orders.pack');
        Route::post('/orders/{orderId}/ship', [StoreAdminOrderShippingController::class, 'ship'])
            ->whereNumber('orderId')
            ->name('orders.ship');
        Route::post('/orders/{orderId}/sync-tracking', [StoreAdminOrderShippingController::class, 'syncTracking'])
            ->whereNumber('orderId')
            ->name('orders.sync_tracking');
    });

Route::prefix('stores/{store}/admin')
    ->name('stores.admin.')
    ->middleware(['auth:sanctum', 'active.user', 'store.context', 'store.member:owner,admin', 'throttle:api'])
    ->group(function (): void {
        Route::get('/payments', [StoreAdminManualPaymentController::class, 'indexAll'])
            ->name('payments.index');
        Route::get('/payments/manual', [StoreAdminManualPaymentController::class, 'index'])
            ->name('payments.manual.index');
        Route::get('/payments/{paymentId}/proof', [StoreAdminManualPaymentController::class, 'downloadProof'])
            ->whereNumber('paymentId')
            ->name('payments.manual.proof');
        Route::post('/payments/{paymentId}/verify', [StoreAdminManualPaymentController::class, 'verify'])
            ->whereNumber('paymentId')
            ->name('payments.manual.verify');
        Route::post('/orders/{orderId}/refund', [StoreAdminOrderShippingController::class, 'refund'])
            ->whereNumber('orderId')
            ->name('orders.refund');
    });

Route::prefix('stores/{store}/admin')
    ->name('stores.admin.')
    ->middleware(['auth:sanctum', 'active.user', 'store.context', 'store.member:owner', 'throttle:api'])
    ->group(function (): void {
        Route::get('/members', [StoreAdminStoreMemberController::class, 'index'])->name('members.index');
        Route::post('/members', [StoreAdminStoreMemberController::class, 'store'])->name('members.store');
        Route::patch('/members/{memberId}', [StoreAdminStoreMemberController::class, 'update'])
            ->whereNumber('memberId')
            ->name('members.update');
        Route::get('/settings', [StoreAdminStoreSettingsController::class, 'show'])->name('settings.show');
        Route::put('/settings', [StoreAdminStoreSettingsController::class, 'update'])->name('settings.update');
    });
