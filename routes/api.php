<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\StockController;
use App\Http\Controllers\Api\StorefrontController;
use App\Http\Controllers\Api\StoreSettingsController;
use App\Http\Controllers\Api\TraderController;
use App\Http\Controllers\Api\TraderPortalController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class);
Route::post('/auth/login', [AuthController::class, 'login']);

// Public storefront — no login.
Route::get('/store/categories', [StorefrontController::class, 'categories']);
Route::get('/store/products', [StorefrontController::class, 'products']);
Route::get('/store/products/{product}', [StorefrontController::class, 'show']);
Route::get('/store/settings', [StorefrontController::class, 'settings']);
Route::get('/store/delivery-zones', [StorefrontController::class, 'deliveryZones']);
Route::get('/store/payment-methods', [StorefrontController::class, 'paymentMethods']);
Route::post('/store/orders', [StorefrontController::class, 'order']);
Route::get('/store/orders/{number}', [StorefrontController::class, 'track']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/dashboard', [DashboardController::class, 'summary']);

    Route::get('/categories', [ProductController::class, 'categories']);
    Route::get('/products', [ProductController::class, 'index']);
    Route::post('/products', [ProductController::class, 'store']);
    Route::patch('/products/{product}', [ProductController::class, 'update']);
    Route::post('/products/{product}/deactivate', [ProductController::class, 'deactivate']);
    Route::post('/products/{product}/image', [ProductController::class, 'uploadImage']);
    Route::post('/products/{product}/images', [ProductController::class, 'uploadImages']);
    Route::delete('/products/{product}/images', [ProductController::class, 'deleteImage']);

    Route::get('/stock', [StockController::class, 'index']);
    Route::get('/stock/moves', [StockController::class, 'moves']);
    Route::put('/stock/{product}', [StockController::class, 'set']);

    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::patch('/orders/{order}/status', [OrderController::class, 'status']);
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel']);

    // هوية المتجر: أرقام التواصل والتحصيل ومواعيد التوصيل
    Route::get('/store-settings', [StoreSettingsController::class, 'show']);
    Route::put('/store-settings', [StoreSettingsController::class, 'update']);

    Route::post('/imports/preview', [ImportController::class, 'preview']);
    Route::post('/imports/commit', [ImportController::class, 'commit']);

    // حساب التاجر
    Route::prefix('trader')->group(function () {
        Route::get('/me', [TraderPortalController::class, 'me']);
        Route::get('/products', [TraderPortalController::class, 'products']);
        Route::get('/orders', [TraderPortalController::class, 'orders']);
        Route::get('/statement', [TraderPortalController::class, 'statement']);
        Route::post('/orders', [TraderPortalController::class, 'order']);
    });

    Route::get('/traders', [TraderController::class, 'index']);
    Route::post('/traders', [TraderController::class, 'store']);
    Route::get('/traders/{trader}/statement', [TraderController::class, 'statement']);
    Route::get('/traders/{trader}/prices', [TraderController::class, 'prices']);
    Route::put('/traders/{trader}/prices/{product}', [TraderController::class, 'setPrice']);
});
