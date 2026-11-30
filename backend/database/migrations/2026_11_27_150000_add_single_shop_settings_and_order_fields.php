<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table): void {
            if (! Schema::hasColumn('restaurants', 'is_primary')) {
                $table->boolean('is_primary')->default(false)->index();
            }
            if (! Schema::hasColumn('restaurants', 'phone')) {
                $table->string('phone')->nullable();
            }
            if (! Schema::hasColumn('restaurants', 'email')) {
                $table->string('email')->nullable();
            }
            if (! Schema::hasColumn('restaurants', 'cover_image_url')) {
                $table->string('cover_image_url')->nullable();
            }
            if (! Schema::hasColumn('restaurants', 'favicon_url')) {
                $table->string('favicon_url')->nullable();
            }
            if (! Schema::hasColumn('restaurants', 'delivery_enabled')) {
                $table->boolean('delivery_enabled')->default(true);
            }
            if (! Schema::hasColumn('restaurants', 'pickup_enabled')) {
                $table->boolean('pickup_enabled')->default(true);
            }
            if (! Schema::hasColumn('restaurants', 'pos_enabled')) {
                $table->boolean('pos_enabled')->default(true);
            }
            if (! Schema::hasColumn('restaurants', 'free_delivery_threshold')) {
                $table->decimal('free_delivery_threshold', 10, 2)->nullable();
            }
            if (! Schema::hasColumn('restaurants', 'service_fee')) {
                $table->decimal('service_fee', 10, 2)->default(0.25);
            }
            if (! Schema::hasColumn('restaurants', 'payment_methods')) {
                $table->json('payment_methods')->nullable();
            }
            if (! Schema::hasColumn('restaurants', 'opening_time')) {
                $table->string('opening_time')->nullable();
            }
            if (! Schema::hasColumn('restaurants', 'closing_time')) {
                $table->string('closing_time')->nullable();
            }
            if (! Schema::hasColumn('restaurants', 'business_days')) {
                $table->json('business_days')->nullable();
            }
            if (! Schema::hasColumn('restaurants', 'temporarily_closed')) {
                $table->boolean('temporarily_closed')->default(false);
            }
            if (! Schema::hasColumn('restaurants', 'enforce_opening_hours')) {
                $table->boolean('enforce_opening_hours')->default(false);
            }
            if (! Schema::hasColumn('restaurants', 'social_links')) {
                $table->json('social_links')->nullable();
            }
        });

        Schema::table('menu_categories', function (Blueprint $table): void {
            if (! Schema::hasColumn('menu_categories', 'image_url')) {
                $table->string('image_url')->nullable();
            }
            if (! Schema::hasColumn('menu_categories', 'active')) {
                $table->boolean('active')->default(true);
            }
        });

        Schema::table('foods', function (Blueprint $table): void {
            if (! Schema::hasColumn('foods', 'sku')) {
                $table->string('sku')->nullable()->index();
            }
        });

        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'idempotency_key')) {
                $table->string('idempotency_key')->nullable()->unique();
            }
            if (! Schema::hasColumn('orders', 'customer_name')) {
                $table->string('customer_name')->nullable();
            }
            if (! Schema::hasColumn('orders', 'customer_phone')) {
                $table->string('customer_phone')->nullable();
            }
            if (! Schema::hasColumn('orders', 'paid_amount')) {
                $table->decimal('paid_amount', 10, 2)->nullable();
            }
            if (! Schema::hasColumn('orders', 'change_amount')) {
                $table->decimal('change_amount', 10, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            foreach (['idempotency_key', 'customer_name', 'customer_phone', 'paid_amount', 'change_amount'] as $col) {
                if (Schema::hasColumn('orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('foods', function (Blueprint $table): void {
            if (Schema::hasColumn('foods', 'sku')) {
                $table->dropColumn('sku');
            }
        });

        Schema::table('menu_categories', function (Blueprint $table): void {
            foreach (['image_url', 'active'] as $col) {
                if (Schema::hasColumn('menu_categories', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('restaurants', function (Blueprint $table): void {
            $cols = [
                'is_primary', 'phone', 'email', 'cover_image_url', 'favicon_url',
                'delivery_enabled', 'pickup_enabled', 'pos_enabled', 'free_delivery_threshold',
                'service_fee', 'payment_methods', 'opening_time', 'closing_time',
                'business_days', 'temporarily_closed', 'enforce_opening_hours', 'social_links',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('restaurants', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
