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

        if (! Schema::hasTable('cities')) {
            Schema::create('cities', function (Blueprint $table): void {
                $table->id();
                $table->string('name')->unique();
                $table->integer('position')->default(0);
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('categories')) {
            Schema::create('categories', function (Blueprint $table): void {
                $table->id();
                $table->string('slug')->unique();
                $table->string('name');
                $table->string('name_km');
                $table->string('emoji')->nullable();
                $table->string('kind');
                $table->integer('position')->default(0);
                $table->timestamps();

                $table->index(['kind', 'position']);
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE categories ADD CONSTRAINT categories_kind_check CHECK (kind IN ('cuisine', 'shop_type'))");
            }
        }

        if (! Schema::hasTable('restaurants')) {
            Schema::create('restaurants', function (Blueprint $table): void {
                $table->id();
                $table->string('slug')->unique();
                $table->string('name');
                $table->string('kind')->default('restaurant');
                $table->string('status')->default('pending');
                $table->text('description')->nullable();
                $table->string('emoji')->nullable();
                $table->string('tint_from')->nullable();
                $table->string('tint_to')->nullable();
                $table->string('logo_url')->nullable();
                $table->decimal('rating', 2, 1)->default(0);
                $table->integer('review_count')->default(0);
                $table->integer('delivery_minutes')->default(30);
                $table->decimal('delivery_fee', 10, 2)->default(0);
                $table->decimal('minimum_order', 10, 2)->default(0);
                $table->integer('price_level')->default(1);
                $table->decimal('distance_km', 6, 2)->nullable();
                $table->boolean('is_open')->default(true);
                $table->boolean('accepts_vouchers')->default(true);
                $table->boolean('free_delivery_first_order')->default(false);
                $table->string('promotion')->nullable();
                $table->integer('pickup_discount_percent')->nullable();
                $table->string('address')->nullable();
                $table->foreignId('city_id')->nullable()->constrained('cities')->nullOnDelete();
                $table->string('opening_hours')->nullable();
                $table->timestamps();

                $table->index(['kind', 'status']);
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE restaurants ADD CONSTRAINT restaurants_kind_check CHECK (kind IN ('restaurant', 'shop'))");
                DB::statement("ALTER TABLE restaurants ADD CONSTRAINT restaurants_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'suspended'))");
                DB::statement('ALTER TABLE restaurants ADD CONSTRAINT restaurants_rating_check CHECK (rating BETWEEN 0 AND 5)');
                DB::statement('ALTER TABLE restaurants ADD CONSTRAINT restaurants_money_check CHECK (delivery_fee >= 0 AND minimum_order >= 0)');
                DB::statement('ALTER TABLE restaurants ADD CONSTRAINT restaurants_price_level_check CHECK (price_level BETWEEN 1 AND 3)');
                DB::statement('ALTER TABLE restaurants ADD CONSTRAINT restaurants_pickup_discount_check CHECK (pickup_discount_percent IS NULL OR pickup_discount_percent BETWEEN 0 AND 100)');
            }
        }

        if (! Schema::hasTable('restaurant_categories')) {
            Schema::create('restaurant_categories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['restaurant_id', 'category_id']);
            });
        }

        if (! Schema::hasTable('menu_categories')) {
            Schema::create('menu_categories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('name');
                $table->integer('position')->default(0);
                $table->timestamps();

                $table->unique(['restaurant_id', 'name']);
            });
        }

        if (! Schema::hasTable('foods')) {
            Schema::create('foods', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('menu_category_id')->constrained('menu_categories')->restrictOnDelete();
                $table->string('slug')->unique();
                $table->string('name');
                $table->text('description')->nullable();
                $table->decimal('price', 10, 2);
                $table->decimal('discount_price', 10, 2)->nullable();
                $table->string('emoji')->nullable();
                $table->string('image_url', 500)->nullable()->index();
                $table->boolean('popular')->default(false);
                $table->boolean('available')->default(true);
                $table->integer('prep_minutes')->default(15);
                $table->integer('position')->default(0);
                $table->timestamps();
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE foods ADD CONSTRAINT foods_price_check CHECK (price >= 0)');
                DB::statement('ALTER TABLE foods ADD CONSTRAINT foods_discount_price_check CHECK (discount_price IS NULL OR (discount_price >= 0 AND discount_price < price))');
            }
        }

        if (! Schema::hasTable('food_option_groups')) {
            Schema::create('food_option_groups', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('food_id')->constrained('foods')->cascadeOnDelete();
                $table->string('key');
                $table->string('name');
                $table->boolean('required')->default(true);
                $table->integer('position')->default(0);
                $table->timestamps();

                $table->unique(['food_id', 'key']);
            });
        }

        if (! Schema::hasTable('food_option_choices')) {
            Schema::create('food_option_choices', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('food_option_group_id')->constrained('food_option_groups')->cascadeOnDelete();
                $table->string('key');
                $table->string('name');
                $table->decimal('price_delta', 10, 2)->default(0);
                $table->integer('position')->default(0);
                $table->timestamps();

                $table->unique(['food_option_group_id', 'key']);
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE food_option_choices ADD CONSTRAINT food_option_choices_price_check CHECK (price_delta >= 0)');
            }
        }

        if (! Schema::hasTable('food_addons')) {
            Schema::create('food_addons', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('food_id')->constrained('foods')->cascadeOnDelete();
                $table->string('key');
                $table->string('name');
                $table->decimal('price', 10, 2);
                $table->integer('position')->default(0);
                $table->timestamps();

                $table->unique(['food_id', 'key']);
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE food_addons ADD CONSTRAINT food_addons_price_check CHECK (price >= 0)');
            }
        }

        if (! Schema::hasTable('deals')) {
            Schema::create('deals', function (Blueprint $table): void {
                $table->id();
                $table->string('key')->unique();
                $table->string('title');
                $table->string('subtitle')->nullable();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('section')->default('food');
                $table->string('tint_from')->nullable();
                $table->string('tint_to')->nullable();
                $table->string('emoji')->nullable();
                $table->boolean('active')->default(true);
                $table->integer('position')->default(0);
                $table->timestamps();
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE deals ADD CONSTRAINT deals_section_check CHECK (section IN ('food', 'shop'))");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('deals');
        Schema::dropIfExists('food_addons');
        Schema::dropIfExists('food_option_choices');
        Schema::dropIfExists('food_option_groups');
        Schema::dropIfExists('foods');
        Schema::dropIfExists('menu_categories');
        Schema::dropIfExists('restaurant_categories');
        Schema::dropIfExists('restaurants');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('cities');
    }
};
