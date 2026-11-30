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

        if (! Schema::hasTable('coupons')) {
            Schema::create('coupons', function (Blueprint $table): void {
                $table->id();
                $table->string('code')->unique();
                $table->string('description')->nullable();
                $table->string('discount_type');
                $table->decimal('value', 10, 2)->default(0);
                $table->decimal('minimum_order', 10, 2)->default(0);
                $table->decimal('maximum_discount', 10, 2)->nullable();
                $table->integer('usage_limit')->nullable();
                $table->integer('used_count')->default(0);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->boolean('active')->default(true);
                $table->timestamps();
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_type_check CHECK (discount_type IN ('percent', 'fixed', 'free_delivery'))");
                DB::statement('ALTER TABLE coupons ADD CONSTRAINT coupons_money_check CHECK (value >= 0 AND minimum_order >= 0)');
                DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_percent_check CHECK (discount_type <> 'percent' OR value <= 100)");
            }
        }

        if (! Schema::hasTable('exchange_rates')) {
            Schema::create('exchange_rates', function (Blueprint $table): void {
                $table->id();
                $table->string('base_currency')->default('USD');
                $table->string('quote_currency')->default('KHR');
                $table->decimal('rate', 14, 4);
                $table->timestamp('effective_from');
                $table->boolean('active')->default(true);
                $table->timestamps();

                $table->unique(
                    ['base_currency', 'quote_currency', 'effective_from'],
                    'index_exchange_rates_on_pair_and_effective_from'
                );
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE exchange_rates ADD CONSTRAINT exchange_rates_rate_check CHECK (rate > 0)');
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('coupons');
    }
};
