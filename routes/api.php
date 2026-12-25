<?php

use Illuminate\Support\Facades\Route;


// customer app route (QR scan)
Route::prefix('t/{token}')->middleware('tenant.table')->group(function () {
    Route::get('/menus', [\App\Http\Controllers\Api\MenuController::class, 'index']);

    Route::get('/categories', [\App\Http\Controllers\Api\CategoryController::class, 'index']);

    Route::get('/restaurant', [\App\Http\Controllers\Api\RestaurantController::class, 'show']);

    Route::post('/orders', [\App\Http\Controllers\Api\OrderController::class, 'store']);
    Route::get('/orders/{order_number}', [\App\Http\Controllers\Api\OrderController::class, 'show']);
    Route::patch('/orders/{order_number}/cancel', [\App\Http\Controllers\Api\OrderController::class, 'cancel']);

    Route::post(
        '/payments/{orderNumber}/payment',
        [\App\Http\Controllers\Api\PaymentController::class, 'createPayment']
    );

    Route::get('/orders-status', [\App\Http\Controllers\Api\OrderStatusController::class, 'index']);
});

Route::get('/tables/{token}', [\App\Http\Controllers\Api\TableController::class, 'showByToken'])
    ->middleware('tenant.table');

Route::post(
    '/payments/midtrans/notification',
    [\App\Http\Controllers\Api\PaymentController::class, 'notification']
);

// admin route
Route::prefix('admin')->middleware(['auth:sanctum', 'tenant.user'])->group(function () {
    Route::middleware('role:admin|kitchen|cashier')->group(function () {
        Route::get('/categories', [\App\Http\Controllers\Api\Admin\CategoryController::class, 'index']);
        Route::get('/categories/{category}', [\App\Http\Controllers\Api\Admin\CategoryController::class, 'show']);

        Route::get('/menus', [\App\Http\Controllers\Api\Admin\MenuController::class, 'index']);
        Route::get('/menus/{menu}', [\App\Http\Controllers\Api\Admin\MenuController::class, 'show']);

        Route::get('/tables', [\App\Http\Controllers\Api\Admin\TableController::class, 'index']);
        Route::get('/tables/{table}', [\App\Http\Controllers\Api\Admin\TableController::class, 'show']);

        Route::get('/orders', [\App\Http\Controllers\Api\Admin\OrderController::class, 'index']);
    });

    Route::middleware('role:admin|kitchen')->group(function () {
        Route::patch('/menus/{menu}/availability', [\App\Http\Controllers\Api\Admin\MenuController::class, 'updateAvailability']);
    });

    Route::middleware('role:admin')->group(function () {
        Route::post('/categories', [\App\Http\Controllers\Api\Admin\CategoryController::class, 'store']);
        Route::put('/categories/{category}', [\App\Http\Controllers\Api\Admin\CategoryController::class, 'update']);

        Route::post('/menus', [\App\Http\Controllers\Api\Admin\MenuController::class, 'store']);
        Route::put('/menus/{menu}', [\App\Http\Controllers\Api\Admin\MenuController::class, 'update']);

        Route::post('/tables', [\App\Http\Controllers\Api\Admin\TableController::class, 'store']);
        Route::put('/tables/{table}', [\App\Http\Controllers\Api\Admin\TableController::class, 'update']);
        Route::post('/tables/{table}/regenerate-token', [\App\Http\Controllers\Api\Admin\TableController::class, 'regenerateToken']);

        Route::get('/restaurant', [\App\Http\Controllers\Api\Admin\RestaurantController::class, 'show']);
        Route::patch('/restaurant', [\App\Http\Controllers\Api\Admin\RestaurantController::class, 'update']);

        Route::get('/reports/sales', [\App\Http\Controllers\Api\Admin\ReportController::class, 'sales']);
        Route::get('/subscription', [\App\Http\Controllers\Api\Admin\SubscriptionController::class, 'show']);

        Route::get('/users', [\App\Http\Controllers\Api\Admin\UserController::class, 'index']);
        Route::post('/users', [\App\Http\Controllers\Api\Admin\UserController::class, 'store']);
        Route::put('/users/{user}', [\App\Http\Controllers\Api\Admin\UserController::class, 'update']);
        Route::delete('/users/{user}', [\App\Http\Controllers\Api\Admin\UserController::class, 'destroy']);
    });
});

// superadmin route
Route::prefix('superadmin')->middleware(['auth:sanctum', 'role:super_admin'])->group(function () {
    Route::get('/plans', [\App\Http\Controllers\Api\SuperAdmin\PlanController::class, 'index']);
    Route::post('/plans', [\App\Http\Controllers\Api\SuperAdmin\PlanController::class, 'store']);
    Route::get('/plans/{plan}', [\App\Http\Controllers\Api\SuperAdmin\PlanController::class, 'show']);
    Route::match(['put', 'patch'], '/plans/{plan}', [\App\Http\Controllers\Api\SuperAdmin\PlanController::class, 'update']);

    Route::get('/restaurants', [\App\Http\Controllers\Api\SuperAdmin\RestaurantController::class, 'index']);
    Route::post('/restaurants', [\App\Http\Controllers\Api\SuperAdmin\RestaurantController::class, 'store']);
    Route::get('/restaurants/{restaurant}', [\App\Http\Controllers\Api\SuperAdmin\RestaurantController::class, 'show']);
    Route::match(['put', 'patch'], '/restaurants/{restaurant}', [\App\Http\Controllers\Api\SuperAdmin\RestaurantController::class, 'update']);
    Route::patch('/restaurants/{restaurant}/status', [\App\Http\Controllers\Api\SuperAdmin\RestaurantController::class, 'updateActive']);
    Route::get('/restaurants/{restaurant}/subscription', [\App\Http\Controllers\Api\SuperAdmin\SubscriptionController::class, 'show']);
    Route::put('/restaurants/{restaurant}/subscription', [\App\Http\Controllers\Api\SuperAdmin\SubscriptionController::class, 'update']);
    Route::post('/restaurants/{restaurant}/subscription/payments', [\App\Http\Controllers\Api\SuperAdmin\SubscriptionController::class, 'storePayment']);
});

// kitchen route
Route::prefix('kitchen')->middleware(['auth:sanctum', 'tenant.user', 'role:kitchen'])->group(
    function () {
        Route::get('/orders', [\App\Http\Controllers\Api\Kitchen\OrderController::class, 'index']);
        Route::patch('/orders/{order}/status', [\App\Http\Controllers\Api\Kitchen\OrderController::class, 'updateStatus']);
    }
);

// cashier route
Route::prefix('cashier')->middleware(['auth:sanctum', 'tenant.user', 'role:cashier'])->group(
    function () {
        Route::get('/orders/{order_number}', [\App\Http\Controllers\Api\Cashier\CheckoutController::class, 'show']);
        Route::patch('/orders/{order_number}/checkout', [\App\Http\Controllers\Api\Cashier\CheckoutController::class, 'checkout']);
    }

);

// auth route
Route::post('/auth/login', [\App\Http\Controllers\Api\Auth\AuthController::class, 'login']);
Route::post('/auth/logout', [\App\Http\Controllers\Api\Auth\AuthController::class, 'logout'])->middleware('auth:sanctum');
// customer register
Route::post("/auth/register", [\App\Http\Controllers\Api\Auth\AuthController::class, 'register']);

Route::post('/auth/register-restaurant', [\App\Http\Controllers\Api\Auth\AuthController::class, 'registerRestaurant'])
    ->middleware(\App\Http\Middleware\EnsureSelfSignupEnabled::class);

Route::get("/me", [\App\Http\Controllers\Api\Auth\UserController::class, 'me'])->middleware('auth:sanctum');
