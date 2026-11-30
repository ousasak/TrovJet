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

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'restaurant_id')) {
                $table->foreignId('restaurant_id')
                    ->nullable()
                    ->after('role')
                    ->constrained('restaurants')
                    ->nullOnDelete();
                $table->index('restaurant_id');
            }
        });

        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'created_by_user_id')) {
                $table->foreignId('created_by_user_id')
                    ->nullable()
                    ->after('user_id')
                    ->constrained('users')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'payment_reference')) {
                $table->string('payment_reference', 120)->nullable()->after('payment_status');
            }
            if (! Schema::hasColumn('orders', 'payment_verified_at')) {
                $table->timestamp('payment_verified_at')->nullable()->after('payment_reference');
            }
            if (! Schema::hasColumn('orders', 'payment_verified_by_user_id')) {
                $table->foreignId('payment_verified_by_user_id')
                    ->nullable()
                    ->after('payment_verified_at')
                    ->constrained('users')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'refunded_amount')) {
                $table->decimal('refunded_amount', 10, 2)->nullable()->after('change_amount');
            }
        });

        if ($isPgsql) {
            $constraintExists = DB::selectOne(
                "SELECT 1 FROM pg_constraint WHERE conname = 'orders_refunded_amount_check'"
            );
            if ($constraintExists === null) {
                DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_refunded_amount_check CHECK (refunded_amount IS NULL OR refunded_amount >= 0)');
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_refunded_amount_check');
        }

        Schema::table('orders', function (Blueprint $table): void {
            if (Schema::hasColumn('orders', 'payment_verified_by_user_id')) {
                $table->dropConstrainedForeignId('payment_verified_by_user_id');
            }
            if (Schema::hasColumn('orders', 'created_by_user_id')) {
                $table->dropConstrainedForeignId('created_by_user_id');
            }
            foreach (['refunded_amount', 'payment_verified_at', 'payment_reference'] as $col) {
                if (Schema::hasColumn('orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'restaurant_id')) {
                $table->dropConstrainedForeignId('restaurant_id');
            }
        });
    }
};
