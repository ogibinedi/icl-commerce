<?php

use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)
    ->middleware('throttle:api')
    ->name('health');

Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::post('/register', RegisterController::class)
        ->middleware('throttle:auth')
        ->name('register');

    Route::post('/login', LoginController::class)
        ->middleware('throttle:auth')
        ->name('login');

    Route::post('/logout', LogoutController::class)
        ->middleware(['auth:sanctum', 'throttle:api'])
        ->name('logout');
});

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::get('/me', [MeController::class, 'show'])->name('me.show');
    Route::put('/me', [MeController::class, 'update'])->name('me.update');
});
