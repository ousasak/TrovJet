<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        if (! Schema::hasColumn('restaurants', 'owner_id')) {
            Schema::table('restaurants', function (Blueprint $table): void {
                $table->foreignId('owner_id')
                    ->nullable()
                    ->after('city_id')
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasTable('customer_addresses')) {
            Schema::create('customer_addresses', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('label', 32)->default('Home');
                $table->string('recipient_name', 120);
                $table->string('phone', 32);
                $table->string('province', 100)->default('Phnom Penh');
                $table->string('city', 100);
                $table->string('district', 100);
                $table->string('commune', 100);
                $table->string('street', 180);
                $table->string('house_number', 60);
                $table->text('additional_info')->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->index(['user_id', 'is_default']);
            });
        }

        if (! Schema::hasTable('orders')) {
            Schema::create('orders', function (Blueprint $table): void {
                $table->id();
                $table->string('order_number', 32)->unique();
                $table->foreignId('restaurant_id')->constrained('restaurants')->restrictOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('coupon_id')->nullable()->constrained('coupons')->nullOnDelete();
                $table->string('coupon_code', 64)->nullable();
                $table->string('channel', 24)->default('storefront');
                $table->string('fulfilment', 24)->default('delivery');
                $table->string('payment_method', 32)->default('cash');
                $table->string('payment_status', 24)->default('UNPAID');
                $table->string('status', 32)->default('PENDING');
                $table->string('currency', 8)->default('USD');
                $table->decimal('exchange_rate', 14, 4)->default(4100);
                $table->decimal('subtotal', 10, 2);
                $table->decimal('discount', 10, 2)->default(0);
                $table->decimal('delivery_fee', 10, 2)->default(0);
                $table->decimal('service_fee', 10, 2)->default(0);
                $table->decimal('total', 10, 2);
                $table->json('delivery_address')->nullable();
                $table->text('special_instructions')->nullable();
                $table->timestamp('placed_at')->useCurrent();
                $table->timestamps();

                $table->index(['restaurant_id', 'status']);
                $table->index(['user_id', 'created_at']);
                $table->index('placed_at');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_channel_check CHECK (channel IN ('storefront', 'pos', 'mobile'))");
                DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_fulfilment_check CHECK (fulfilment IN ('delivery', 'pickup'))");
                DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_status_check CHECK (payment_status IN ('UNPAID', 'PAID', 'REFUNDED', 'FAILED'))");
                DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (status IN ('PENDING', 'CONFIRMED', 'PREPARING', 'READY', 'OUT_FOR_DELIVERY', 'DELIVERED', 'CANCELLED'))");
                DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_money_check CHECK (subtotal >= 0 AND discount >= 0 AND delivery_fee >= 0 AND service_fee >= 0 AND total >= 0)');
            }
        }

        if (! Schema::hasTable('order_items')) {
            Schema::create('order_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('food_id')->nullable()->constrained('foods')->nullOnDelete();
                $table->string('food_slug');
                $table->string('food_name');
                $table->string('emoji', 32)->nullable();
                $table->string('image_url', 500)->nullable();
                $table->decimal('unit_price', 10, 2);
                $table->unsignedInteger('quantity')->default(1);
                $table->decimal('line_total', 10, 2);
                $table->json('selections')->nullable();
                $table->json('addons')->nullable();
                $table->text('note')->nullable();
                $table->timestamps();
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_qty_check CHECK (quantity > 0)');
                DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_money_check CHECK (unit_price >= 0 AND line_total >= 0)');
            }
        }

        if (! Schema::hasTable('order_status_histories')) {
            Schema::create('order_status_histories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->string('status', 32);
                $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('note', 255)->nullable();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamps();

                $table->index(['order_id', 'occurred_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('customer_addresses');

        if (Schema::hasColumn('restaurants', 'owner_id')) {
            Schema::table('restaurants', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('owner_id');
            });
        }
    }
};
