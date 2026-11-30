<?php

use App\Http\Controllers\Api\V1\Admin\ActivityLogController;
use App\Http\Controllers\Api\V1\Admin\CategoryController;
use App\Http\Controllers\Api\V1\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\FoodController as AdminFoodController;
use App\Http\Controllers\Api\V1\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\V1\Admin\ReportController;
use App\Http\Controllers\Api\V1\Admin\RestaurantController as AdminRestaurantController;
use App\Http\Controllers\Api\V1\Admin\ShopSettingsController;
use App\Http\Controllers\Api\V1\Admin\UploadController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\ProfileController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Catalog\CouponController as CatalogCouponController;
use App\Http\Controllers\Api\V1\Catalog\FoodController as CatalogFoodController;
use App\Http\Controllers\Api\V1\Catalog\RestaurantController as CatalogRestaurantController;
use App\Http\Controllers\Api\V1\Catalog\ShopController;
use App\Http\Controllers\Api\V1\Customer\AddressController;
use App\Http\Controllers\Api\V1\Customer\OrderController as CustomerOrderController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\POS\OrderController as PosOrderController;
use App\Http\Controllers\Api\V1\Storefront\CatalogOverviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // HEALTH
    Route::get('health', [HealthController::class, 'show']);

    // AUTH
    Route::prefix('auth')->group(function (): void {
        Route::post('register', RegisterController::class)->middleware('throttle:auth-register');
        Route::post('login', [LoginController::class, 'store'])->middleware('throttle:auth-login');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::post('logout', [LoginController::class, 'destroy']);
            Route::get('me', [ProfileController::class, 'show']);
            Route::patch('me', [ProfileController::class, 'update']);
            Route::match(['put', 'patch'], 'password', [ProfileController::class, 'updatePassword'])
                ->middleware('throttle:auth-login');
        });
    });

    // CATALOG
    Route::get('shop', [ShopController::class, 'show']);
    Route::get('categories', [ShopController::class, 'categories']);
    Route::get('coupons/validate', [CatalogCouponController::class, 'validateCode'])
        ->middleware('throttle:coupon-validate');

    // Products & Foods (with backward-compatible aliases)
    Route::get('foods', [CatalogFoodController::class, 'index']);
    Route::get('foods/{id}', [CatalogFoodController::class, 'show']);
    Route::get('products', [CatalogFoodController::class, 'index']);
    Route::get('products/{id}', [CatalogFoodController::class, 'show']);

    // Preserved restaurant endpoints
    Route::get('restaurants', [CatalogRestaurantController::class, 'index']);
    Route::get('restaurants/{slug}', [CatalogRestaurantController::class, 'show']);

    // STOREFRONT
    Route::prefix('storefront')->group(function (): void {
        Route::get('bootstrap', CatalogOverviewController::class);
    });

    // CUSTOMER
    Route::prefix('customer')
        ->middleware(['auth:sanctum', 'role:customer'])
        ->group(function (): void {
            Route::get('orders', [CustomerOrderController::class, 'index']);
            Route::post('orders/preview', [CustomerOrderController::class, 'preview'])->middleware('throttle:order-write');
            Route::post('orders', [CustomerOrderController::class, 'store'])->middleware('throttle:order-write');
            Route::get('orders/{order}', [CustomerOrderController::class, 'show']);
            Route::match(['post', 'patch'], 'orders/{order}/cancel', [CustomerOrderController::class, 'cancel'])
                ->middleware('throttle:order-write');

            Route::get('addresses', [AddressController::class, 'index']);
            Route::post('addresses', [AddressController::class, 'store']);
            Route::patch('addresses/{customerAddress}', [AddressController::class, 'update']);
            Route::delete('addresses/{customerAddress}', [AddressController::class, 'destroy']);
        });

    // POS
    Route::prefix('pos')
        ->middleware(['auth:sanctum', 'role:admin,restaurant_owner,restaurant_staff'])
        ->group(function (): void {
            Route::get('orders', [PosOrderController::class, 'index']);
            Route::post('orders/preview', [PosOrderController::class, 'preview']);
            Route::post('orders', [PosOrderController::class, 'store'])->middleware('throttle:order-write');
            Route::get('orders/{order}', [PosOrderController::class, 'show']);
            Route::patch('orders/{order}/status', [PosOrderController::class, 'updateStatus']);
            Route::patch('orders/{order}/payment', [PosOrderController::class, 'updatePayment']);
        });

    // ADMIN
    Route::prefix('admin')
        ->middleware(['auth:sanctum', 'role:admin'])
        ->group(function (): void {
            Route::get('overview', DashboardController::class);

            // Single-Shop Settings & Uploads
            Route::get('shop', [ShopSettingsController::class, 'show']);
            Route::put('shop', [ShopSettingsController::class, 'update']);
            Route::patch('shop', [ShopSettingsController::class, 'update']);
            Route::get('cities', [ShopSettingsController::class, 'cities']);
            Route::post('uploads/image', [UploadController::class, 'store'])->middleware('throttle:admin-upload');

            // Products (foods + /products aliases)
            Route::get('foods', [AdminFoodController::class, 'index']);
            Route::post('foods', [AdminFoodController::class, 'store']);
            Route::get('foods/{id}', [AdminFoodController::class, 'show']);
            Route::put('foods/{id}', [AdminFoodController::class, 'update']);
            Route::patch('foods/{id}', [AdminFoodController::class, 'update']);
            Route::delete('foods/{id}', [AdminFoodController::class, 'destroy']);
            Route::patch('foods/{id}/toggle-available', [AdminFoodController::class, 'toggleAvailable']);
            Route::patch('foods/{id}/toggle-popular', [AdminFoodController::class, 'togglePopular']);

            Route::get('products', [AdminFoodController::class, 'index']);
            Route::post('products', [AdminFoodController::class, 'store']);
            Route::get('products/{id}', [AdminFoodController::class, 'show']);
            Route::put('products/{id}', [AdminFoodController::class, 'update']);
            Route::patch('products/{id}', [AdminFoodController::class, 'update']);
            Route::delete('products/{id}', [AdminFoodController::class, 'destroy']);
            Route::patch('products/{id}/toggle-available', [AdminFoodController::class, 'toggleAvailable']);
            Route::patch('products/{id}/toggle-popular', [AdminFoodController::class, 'togglePopular']);

            // Categories CRUD
            Route::get('categories', [CategoryController::class, 'index']);
            Route::post('categories', [CategoryController::class, 'store']);
            Route::put('categories/{category}', [CategoryController::class, 'update']);
            Route::patch('categories/{category}', [CategoryController::class, 'update']);
            Route::patch('categories/{category}/toggle', [CategoryController::class, 'toggle']);
            Route::delete('categories/{category}', [CategoryController::class, 'destroy']);

            // Coupons CRUD
            Route::get('coupons', [AdminCouponController::class, 'index']);
            Route::post('coupons', [AdminCouponController::class, 'store']);
            Route::put('coupons/{coupon}', [AdminCouponController::class, 'update']);
            Route::patch('coupons/{coupon}', [AdminCouponController::class, 'update']);
            Route::patch('coupons/{coupon}/toggle', [AdminCouponController::class, 'toggle']);
            Route::delete('coupons/{coupon}', [AdminCouponController::class, 'destroy']);

            // Orders
            Route::get('orders', [AdminOrderController::class, 'index']);
            Route::get('orders/{order}', [AdminOrderController::class, 'show']);
            Route::patch('orders/{order}/status', [AdminOrderController::class, 'updateStatus']);
            Route::patch('orders/{order}/payment', [AdminOrderController::class, 'updatePayment']);

            // Users & Customers
            Route::get('users', [UserController::class, 'index']);
            Route::post('users', [UserController::class, 'store']);
            Route::patch('users/{user}', [UserController::class, 'update']);

            // Reports & Audit Logs
            Route::get('reports', ReportController::class);
            Route::get('activity-logs', ActivityLogController::class);

            // Legacy restaurant admin endpoints preserved for backward compatibility
            Route::get('restaurants', [AdminRestaurantController::class, 'index']);
            Route::patch('restaurants/{restaurant}/status', [AdminRestaurantController::class, 'updateStatus']);
        });

    // MOBILE
    // Mobile client-specific API routes will be registered here when mobile client endpoints land.
});
