<?php

use App\Http\Controllers\Api\CustomerPaymentController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\MidtransController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PosController;
use App\Http\Controllers\Api\PosQrisController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ShippingController;
use App\Http\Controllers\Api\V1\AuthController as V1AuthController;
use App\Http\Controllers\Api\V1\DashboardController as V1DashboardController;
use App\Http\Controllers\Api\V1\MeController as V1MeController;
use App\Http\Controllers\Api\V1\NotificationController as V1NotificationController;
use App\Http\Controllers\Api\V1\OrderController as V1OrderController;
use App\Http\Controllers\Api\V1\ProductController as V1ProductController;
use Illuminate\Support\Facades\Route;

// ---------- Public ----------
Route::get('products', [ProductController::class, 'index'])->middleware('throttle:api-products');
Route::get('products/{product}', [ProductController::class, 'show'])->middleware('throttle:api-products');

// ---------- API v1 (bearer token: no session, no CSRF) ----------
Route::prefix('v1')->group(function () {
    Route::post('login', [V1AuthController::class, 'login'])
        ->middleware('throttle:api-login')
        ->name('api.v1.login');

    Route::middleware(['auth:sanctum', 'api.active'])->group(function () {
        Route::post('logout', [V1AuthController::class, 'logout'])->name('api.v1.logout');

        Route::get('me', [V1MeController::class, 'show'])->name('api.v1.me');

        Route::middleware('ability:catalog:read')->group(function () {
            Route::get('products', [V1ProductController::class, 'index'])->name('api.v1.products.index');
            Route::get('products/{product}', [V1ProductController::class, 'show'])
                ->whereNumber('product')->name('api.v1.products.show');
        });

        Route::get('notifications', [V1NotificationController::class, 'index'])
            ->middleware('ability:notifications:read')->name('api.v1.notifications.index');
        Route::patch('notifications/{notification}/read', [V1NotificationController::class, 'markRead'])
            ->middleware('ability:notifications:write')->whereNumber('notification')->name('api.v1.notifications.read');

        // Member: own orders only.
        Route::middleware('ability:orders:read-own')->prefix('my')->group(function () {
            Route::get('orders', [V1OrderController::class, 'mine'])->name('api.v1.my-orders.index');
            Route::get('orders/{order}', [V1OrderController::class, 'showMine'])->name('api.v1.my-orders.show');
        });

        // Staff (admin_order, owner): all online orders.
        Route::middleware('ability:orders:read')->group(function () {
            Route::get('orders', [V1OrderController::class, 'index'])->name('api.v1.orders.index');
            Route::get('orders/{order}', [V1OrderController::class, 'show'])->name('api.v1.orders.show');
        });

        Route::get('dashboard/summary', [V1DashboardController::class, 'summary'])
            ->middleware('ability:reports:read')->name('api.v1.dashboard.summary');
    });
});

// Midtrans webhook (no CSRF, no login)
Route::post('midtrans/notification', [MidtransController::class, 'notification'])->middleware('throttle:300,1,midtrans');

// ---------- Internal (session login + CSRF) ----------
Route::middleware(['web', 'auth'])->group(function () {

    // Any logged-in user
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::patch('notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::patch('notifications/{notification}/read', [NotificationController::class, 'markRead']);

    // Members only: guests cannot order, so they cannot track orders or calculate shipping
    Route::middleware(['role:member', 'throttle:30,1'])->group(function () {
        Route::get('my/orders', [OrderController::class, 'mine']);
        Route::get('track/{orderNumber}', [OrderController::class, 'track']);
        Route::get('shipping/destinations', [ShippingController::class, 'destinations']);
        Route::post('shipping/cost', [ShippingController::class, 'cost']);
    });

    Route::middleware(['role:member', 'throttle:120,1'])->prefix('customer/orders')->group(function () {
        Route::post('{transaction}/charge', [CustomerPaymentController::class, 'charge'])->name('api.customer.orders.charge');
        Route::post('{transaction}/payment-status', [CustomerPaymentController::class, 'status'])->name('api.customer.orders.status');
        Route::post('{transaction}/cancel-charge', [CustomerPaymentController::class, 'cancel'])->name('api.customer.orders.cancel');
    });

    // Location search (OpenStreetMap): members and owner
    Route::middleware(['role:member,owner', 'throttle:60,1,location'])->prefix('location')->group(function () {
        Route::get('search', [LocationController::class, 'search']);
        Route::get('reverse', [LocationController::class, 'reverse']);
    });

    // POS cashier
    Route::middleware(['role:cashier', 'throttle:pos-api'])->prefix('pos')->group(function () {
        Route::get('products', [PosController::class, 'products']);
        Route::get('members', [PosController::class, 'members']);
        Route::get('members/search', [PosController::class, 'members']);
        Route::post('transactions', [PosController::class, 'store']);
        Route::post('transactions/{transaction}/qris', [PosQrisController::class, 'store']);
        Route::get('transactions/{transaction}/qris', [PosQrisController::class, 'show']);
        Route::delete('transactions/{transaction}/qris', [PosQrisController::class, 'destroy']);
        Route::post('shift/opening-cash', [PosController::class, 'updateOpeningCash']);
        Route::post('shift/close', [PosController::class, 'closeShift']);
    });

    // Orders
    Route::middleware('role:admin_order,owner')->group(function () {
        Route::get('orders', [OrderController::class, 'index']);
        Route::get('orders/{transaction}', [OrderController::class, 'show']);
    });
    Route::middleware('role:admin_order')->group(function () {
        Route::patch('orders/{transaction}/tracking-number', [OrderController::class, 'trackingNumber']);
        Route::patch('orders/{transaction}/status', [OrderController::class, 'status']);
    });

    // Dashboard chart data
    Route::middleware('role:owner')->prefix('dashboard')->group(function () {
        Route::get('revenue', [DashboardController::class, 'revenue']);
        Route::get('top-categories', [DashboardController::class, 'topCategories']);
        Route::get('low-stock', [DashboardController::class, 'lowStock']);
    });
});
