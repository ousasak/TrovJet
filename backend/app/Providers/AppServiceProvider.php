<?php

namespace App\Providers;

use App\Models\Catalog\Restaurant;
use App\Models\Order\Order;
use App\Models\Table\DiningTable;
use App\Policies\Catalog\RestaurantPolicy;
use App\Policies\Order\OrderPolicy;
use App\Policies\Table\DiningTablePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Restaurant::class, RestaurantPolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(DiningTable::class, DiningTablePolicy::class);

        RateLimiter::for('auth-login', function (Request $request): array {
            $identifier = strtolower(trim((string) ($request->input('identifier') ?? $request->input('email') ?? '')));

            return [
                Limit::perMinute(10)->by($identifier.'|'.$request->ip()),
                Limit::perMinute(30)->by($request->ip()),
            ];
        });

        RateLimiter::for('auth-register', function (Request $request): Limit {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('coupon-validate', function (Request $request): Limit {
            return Limit::perMinute(20)->by((string) ($request->user('sanctum')?->id ?? $request->ip()));
        });

        RateLimiter::for('order-write', function (Request $request): Limit {
            return Limit::perMinute(30)->by((string) ($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('admin-upload', function (Request $request): Limit {
            return Limit::perMinute(30)->by((string) ($request->user()?->id ?? $request->ip()));
        });
    }
}
