<?php

namespace Database\Seeders\Core;

use App\Enums\Auth\UserRole;
use App\Enums\Catalog\CouponDiscountType;
use App\Models\Auth\User;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\ExchangeRate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CoreSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $coupons = [
                [
                    'code' => 'TROV10',
                    'description' => '10% off, min $10, max $5',
                    'discount_type' => CouponDiscountType::Percent->value,
                    'value' => 10,
                    'minimum_order' => 10,
                    'maximum_discount' => 5,
                ],
                [
                    'code' => 'WELCOME',
                    'description' => '$2 off orders over $8',
                    'discount_type' => CouponDiscountType::Fixed->value,
                    'value' => 2,
                    'minimum_order' => 8,
                    'maximum_discount' => null,
                ],
                [
                    'code' => 'FREEDEL',
                    'description' => 'Free delivery on orders over $5',
                    'discount_type' => CouponDiscountType::FreeDelivery->value,
                    'value' => 0,
                    'minimum_order' => 5,
                    'maximum_discount' => null,
                ],
            ];

            foreach ($coupons as $attributes) {
                Coupon::query()->updateOrCreate(
                    ['code' => $attributes['code']],
                    array_merge($attributes, ['active' => true])
                );
            }

            ExchangeRate::query()->updateOrCreate(
                [
                    'base_currency' => 'USD',
                    'quote_currency' => 'KHR',
                    'effective_from' => Carbon::parse('2026-01-01 00:00:00'),
                ],
                [
                    'rate' => (float) config('trovjet.khr_per_usd', 4100),
                    'active' => true,
                ]
            );

            if (! app()->isProduction()) {
                $admin = User::query()->firstOrCreate(
                    ['email' => 'admin@gmail.com'],
                    [
                        'name' => 'TrovJet Admin',
                        'phone' => '+85512000001',
                        'role' => UserRole::Admin->value,
                        'email_verified_at' => now(),
                        'password' => '12345678',
                    ]
                );

                if ($admin->name === 'Food24KH Admin') {
                    $admin->update(['name' => 'TrovJet Admin']);
                }

                User::query()->firstOrCreate(
                    ['email' => 'customer@gmail.com'],
                    [
                        'name' => 'Demo Customer',
                        'phone' => '+85512000002',
                        'role' => UserRole::Customer->value,
                        'email_verified_at' => now(),
                        'password' => '12345678',
                    ]
                );
            }
        });
    }
}
