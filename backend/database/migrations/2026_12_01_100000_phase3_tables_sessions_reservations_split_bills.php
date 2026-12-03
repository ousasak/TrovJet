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

        // 1. Extend users with granular staff_role and optional custom permissions JSON
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'staff_role')) {
                $table->string('staff_role', 32)->nullable()->after('role');
            }
            if (! Schema::hasColumn('users', 'permissions')) {
                $table->json('permissions')->nullable()->after('staff_role');
            }
        });

        // 2. Extend restaurants with dine_in_enabled
        Schema::table('restaurants', function (Blueprint $table): void {
            if (! Schema::hasColumn('restaurants', 'dine_in_enabled')) {
                $table->boolean('dine_in_enabled')->default(true)->after('pos_enabled');
            }
        });

        // 3. Update PostgreSQL CHECK constraints for OrderChannel & FulfilmentType
        if ($isPgsql) {
            DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_channel_check');
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_channel_check CHECK (channel IN ('storefront', 'pos', 'mobile', 'phone', 'qr_table'))");

            DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_fulfilment_check');
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_fulfilment_check CHECK (fulfilment IN ('delivery', 'pickup', 'dine_in'))");
        }

        // 4. Restaurant Floors
        if (! Schema::hasTable('restaurant_floors')) {
            Schema::create('restaurant_floors', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('name', 100);
                $table->string('name_km', 100)->nullable();
                $table->string('description', 255)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['restaurant_id', 'name']);
                $table->index(['restaurant_id', 'is_active', 'sort_order'], 'floors_restaurant_active_idx');
            });
        }

        // 5. Dining Tables
        if (! Schema::hasTable('dining_tables')) {
            Schema::create('dining_tables', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('floor_id')->constrained('restaurant_floors')->restrictOnDelete();
                $table->string('table_number', 32);
                $table->string('display_label', 64)->nullable();
                $table->unsignedInteger('capacity')->default(4);
                $table->string('shape', 24)->default('square');
                $table->string('status', 32)->default('AVAILABLE');
                $table->integer('position_x')->default(40);
                $table->integer('position_y')->default(40);
                $table->unsignedInteger('width')->default(110);
                $table->unsignedInteger('height')->default(110);
                $table->integer('rotation')->default(0);
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('current_session_id')->nullable()->index();
                $table->string('qr_token', 64)->nullable()->unique();
                $table->timestamps();

                $table->unique(['restaurant_id', 'table_number'], 'dining_tables_restaurant_number_unique');
                $table->index(['restaurant_id', 'floor_id', 'status'], 'dining_tables_floor_status_idx');
                $table->index(['restaurant_id', 'is_active'], 'dining_tables_active_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE dining_tables ADD CONSTRAINT dining_tables_shape_check CHECK (shape IN ('square', 'round', 'rectangle', 'group'))");
                DB::statement("ALTER TABLE dining_tables ADD CONSTRAINT dining_tables_status_check CHECK (status IN ('AVAILABLE', 'RESERVED', 'OCCUPIED', 'BILL_REQUESTED', 'WAITING_FOR_CLEANING', 'INACTIVE'))");
                DB::statement('ALTER TABLE dining_tables ADD CONSTRAINT dining_tables_capacity_check CHECK (capacity >= 1)');
                DB::statement('ALTER TABLE dining_tables ADD CONSTRAINT dining_tables_dimensions_check CHECK (width >= 40 AND height >= 40 AND position_x >= 0 AND position_y >= 0)');
            }
        }

        // 6. Dining Sessions / Open Tabs
        if (! Schema::hasTable('dining_sessions')) {
            Schema::create('dining_sessions', function (Blueprint $table): void {
                $table->id();
                $table->string('session_number', 32)->unique();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('primary_table_id')->constrained('dining_tables')->restrictOnDelete();
                $table->unsignedBigInteger('reservation_id')->nullable()->index();
                $table->unsignedInteger('guest_count')->default(1);
                $table->foreignId('waiter_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('customer_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('customer_name', 120)->nullable();
                $table->string('customer_phone', 32)->nullable();
                $table->string('status', 24)->default('OPEN');
                $table->foreignId('started_by_user_id')->constrained('users')->restrictOnDelete();
                $table->timestamp('started_at')->useCurrent();
                $table->timestamp('bill_requested_at')->nullable();
                $table->foreignId('closed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('closed_at')->nullable();
                $table->string('close_override_reason', 255)->nullable();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('merged_into_session_id')->nullable()->index();
                $table->timestamps();

                $table->index(['restaurant_id', 'status', 'started_at'], 'dining_sessions_rest_status_idx');
                $table->index(['primary_table_id', 'status'], 'dining_sessions_table_status_idx');
                $table->index(['waiter_user_id', 'status'], 'dining_sessions_waiter_status_idx');
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE dining_tables ADD CONSTRAINT dining_tables_current_session_fk FOREIGN KEY (current_session_id) REFERENCES dining_sessions(id) ON DELETE SET NULL');
                DB::statement("ALTER TABLE dining_sessions ADD CONSTRAINT dining_sessions_status_check CHECK (status IN ('OPEN', 'BILL_REQUESTED', 'PAYMENT_PENDING', 'CLOSED', 'CANCELLED', 'MERGED'))");
                DB::statement('ALTER TABLE dining_sessions ADD CONSTRAINT dining_sessions_guest_count_check CHECK (guest_count >= 1)');
                DB::statement("CREATE UNIQUE INDEX dining_sessions_active_primary_table_unique ON dining_sessions (primary_table_id) WHERE status IN ('OPEN', 'BILL_REQUESTED', 'PAYMENT_PENDING')");
            }
        }

        // 7. Dining Session Tables (multi-table & merge/transfer tracking)
        if (! Schema::hasTable('dining_session_tables')) {
            Schema::create('dining_session_tables', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('dining_session_id')->constrained('dining_sessions')->cascadeOnDelete();
                $table->foreignId('dining_table_id')->constrained('dining_tables')->restrictOnDelete();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->boolean('is_primary')->default(false);
                $table->string('status', 24)->default('ACTIVE');
                $table->timestamp('attached_at')->useCurrent();
                $table->timestamp('detached_at')->nullable();
                $table->foreignId('attached_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('detached_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['dining_session_id', 'status'], 'session_tables_session_status_idx');
                $table->index(['dining_table_id', 'status'], 'session_tables_table_status_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE dining_session_tables ADD CONSTRAINT dining_session_tables_status_check CHECK (status IN ('ACTIVE', 'TRANSFERRED_OUT', 'MERGED', 'RELEASED'))");
                DB::statement("CREATE UNIQUE INDEX dining_session_tables_active_table_unique ON dining_session_tables (dining_table_id) WHERE status = 'ACTIVE'");
            }
        }

        // 8. Table Reservations
        if (! Schema::hasTable('table_reservations')) {
            Schema::create('table_reservations', function (Blueprint $table): void {
                $table->id();
                $table->string('reservation_number', 32)->unique();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('dining_table_id')->nullable()->constrained('dining_tables')->restrictOnDelete();
                $table->foreignId('dining_session_id')->nullable()->constrained('dining_sessions')->nullOnDelete();
                $table->foreignId('customer_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('customer_name', 120);
                $table->string('customer_phone', 32);
                $table->unsignedInteger('guest_count')->default(2);
                $table->date('reservation_date');
                $table->string('start_time', 8);
                $table->unsignedInteger('duration_minutes')->default(90);
                $table->timestamp('starts_at');
                $table->timestamp('ends_at');
                $table->string('status', 24)->default('PENDING');
                $table->string('source', 24)->default('staff');
                $table->text('special_requests')->nullable();
                $table->text('notes')->nullable();
                $table->json('table_ids')->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamp('checked_in_at')->nullable();
                $table->timestamp('seated_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->string('cancellation_reason', 255)->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->index(['restaurant_id', 'reservation_date', 'status'], 'reservations_rest_date_status_idx');
                $table->index(['dining_table_id', 'starts_at', 'ends_at'], 'reservations_table_window_idx');
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE dining_sessions ADD CONSTRAINT dining_sessions_reservation_fk FOREIGN KEY (reservation_id) REFERENCES table_reservations(id) ON DELETE SET NULL');
                DB::statement("ALTER TABLE table_reservations ADD CONSTRAINT table_reservations_status_check CHECK (status IN ('PENDING', 'CONFIRMED', 'CHECKED_IN', 'SEATED', 'CANCELLED', 'NO_SHOW', 'COMPLETED'))");
                DB::statement('ALTER TABLE table_reservations ADD CONSTRAINT table_reservations_guest_count_check CHECK (guest_count >= 1)');
                DB::statement('ALTER TABLE table_reservations ADD CONSTRAINT table_reservations_duration_check CHECK (duration_minutes >= 15 AND duration_minutes <= 720)');
            }
        }

        // 9. Table Status Histories, Transfers, Merges
        if (! Schema::hasTable('table_status_histories')) {
            Schema::create('table_status_histories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('dining_table_id')->constrained('dining_tables')->cascadeOnDelete();
                $table->foreignId('dining_session_id')->nullable()->constrained('dining_sessions')->nullOnDelete();
                $table->string('previous_status', 32)->nullable();
                $table->string('new_status', 32);
                $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('reason', 255)->nullable();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamps();

                $table->index(['dining_table_id', 'occurred_at'], 'table_status_hist_idx');
            });
        }

        if (! Schema::hasTable('table_transfers')) {
            Schema::create('table_transfers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('dining_session_id')->constrained('dining_sessions')->cascadeOnDelete();
                $table->foreignId('from_table_id')->constrained('dining_tables')->restrictOnDelete();
                $table->foreignId('to_table_id')->constrained('dining_tables')->restrictOnDelete();
                $table->foreignId('transferred_by_user_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('from_waiter_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('to_waiter_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('reason', 255);
                $table->timestamp('transferred_at')->useCurrent();
                $table->timestamps();

                $table->index(['restaurant_id', 'transferred_at'], 'table_transfers_rest_idx');
                $table->index('dining_session_id');
            });
        }

        if (! Schema::hasTable('table_merges')) {
            Schema::create('table_merges', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('primary_session_id')->constrained('dining_sessions')->cascadeOnDelete();
                $table->foreignId('primary_table_id')->constrained('dining_tables')->restrictOnDelete();
                $table->json('secondary_table_ids');
                $table->json('absorbed_session_ids')->nullable();
                $table->foreignId('merged_by_user_id')->constrained('users')->restrictOnDelete();
                $table->string('reason', 255);
                $table->json('details')->nullable();
                $table->timestamp('merged_at')->useCurrent();
                $table->timestamps();

                $table->index(['restaurant_id', 'merged_at'], 'table_merges_rest_idx');
                $table->index('primary_session_id');
            });
        }

        // 10. Split Bills, Split Bill Items & Bill Payment Allocations
        if (! Schema::hasTable('split_bills')) {
            Schema::create('split_bills', function (Blueprint $table): void {
                $table->id();
                $table->string('bill_number', 32)->unique();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('dining_session_id')->constrained('dining_sessions')->cascadeOnDelete();
                $table->string('split_type', 24)->default('EQUAL');
                $table->unsignedInteger('split_index')->default(1);
                $table->string('label', 100);
                $table->string('guest_name', 120)->nullable();
                $table->decimal('subtotal', 10, 2)->default(0);
                $table->decimal('discount', 10, 2)->default(0);
                $table->decimal('tax_amount', 10, 2)->default(0);
                $table->decimal('service_charge', 10, 2)->default(0);
                $table->decimal('total_amount', 10, 2);
                $table->decimal('paid_amount', 10, 2)->default(0);
                $table->string('status', 24)->default('UNPAID');
                $table->string('notes', 255)->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();

                $table->index(['dining_session_id', 'status'], 'split_bills_session_status_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE split_bills ADD CONSTRAINT split_bills_type_check CHECK (split_type IN ('EQUAL', 'BY_ITEMS', 'CUSTOM_AMOUNT', 'BY_GUEST'))");
                DB::statement("ALTER TABLE split_bills ADD CONSTRAINT split_bills_status_check CHECK (status IN ('UNPAID', 'PROCESSING', 'PARTIALLY_PAID', 'PAID', 'VOIDED'))");
                DB::statement('ALTER TABLE split_bills ADD CONSTRAINT split_bills_money_check CHECK (total_amount >= 0 AND paid_amount >= 0 AND paid_amount <= total_amount)');
            }
        }

        if (! Schema::hasTable('split_bill_items')) {
            Schema::create('split_bill_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('split_bill_id')->constrained('split_bills')->cascadeOnDelete();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
                $table->unsignedInteger('quantity')->default(1);
                $table->decimal('unit_price', 10, 2);
                $table->decimal('gross_amount', 10, 2);
                $table->decimal('discount_amount', 10, 2)->default(0);
                $table->decimal('tax_amount', 10, 2)->default(0);
                $table->decimal('net_amount', 10, 2);
                $table->timestamps();

                $table->index(['order_item_id', 'split_bill_id'], 'split_bill_items_item_idx');
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE split_bill_items ADD CONSTRAINT split_bill_items_qty_check CHECK (quantity >= 1)');
                DB::statement('ALTER TABLE split_bill_items ADD CONSTRAINT split_bill_items_money_check CHECK (net_amount >= 0 AND gross_amount >= 0)');
            }
        }

        // 11. Extend orders and order_payments with dining session, table & split bill references
        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'dining_session_id')) {
                $table->foreignId('dining_session_id')
                    ->nullable()
                    ->after('cash_shift_id')
                    ->constrained('dining_sessions')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'origin_dining_session_id')) {
                $table->foreignId('origin_dining_session_id')
                    ->nullable()
                    ->after('dining_session_id')
                    ->constrained('dining_sessions')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'dining_table_id')) {
                $table->foreignId('dining_table_id')
                    ->nullable()
                    ->after('origin_dining_session_id')
                    ->constrained('dining_tables')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'origin_table_id')) {
                $table->foreignId('origin_table_id')
                    ->nullable()
                    ->after('dining_table_id')
                    ->constrained('dining_tables')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'order_round')) {
                $table->unsignedInteger('order_round')->default(1)->after('origin_table_id');
            }
        });

        Schema::table('order_payments', function (Blueprint $table): void {
            if (! Schema::hasColumn('order_payments', 'dining_session_id')) {
                $table->foreignId('dining_session_id')
                    ->nullable()
                    ->after('cash_shift_id')
                    ->constrained('dining_sessions')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('order_payments', 'split_bill_id')) {
                $table->foreignId('split_bill_id')
                    ->nullable()
                    ->after('dining_session_id')
                    ->constrained('split_bills')
                    ->nullOnDelete();
            }
        });

        // 12. Bill Payment Allocations (links payments to split bills & orders cleanly)
        if (! Schema::hasTable('bill_payment_allocations')) {
            Schema::create('bill_payment_allocations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('dining_session_id')->constrained('dining_sessions')->cascadeOnDelete();
                $table->foreignId('split_bill_id')->nullable()->constrained('split_bills')->cascadeOnDelete();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('order_payment_id')->constrained('order_payments')->cascadeOnDelete();
                $table->decimal('allocated_amount', 10, 2);
                $table->string('currency', 8)->default('USD');
                $table->string('idempotency_key', 100)->nullable()->index();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['split_bill_id', 'order_payment_id'], 'bill_alloc_split_payment_idx');
                $table->index(['dining_session_id', 'order_id'], 'bill_alloc_session_order_idx');
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE bill_payment_allocations ADD CONSTRAINT bill_payment_allocations_amount_check CHECK (allocated_amount > 0)');
            }
        }
    }

    public function down(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        Schema::dropIfExists('bill_payment_allocations');

        Schema::table('order_payments', function (Blueprint $table): void {
            if (Schema::hasColumn('order_payments', 'split_bill_id')) {
                $table->dropConstrainedForeignId('split_bill_id');
            }
            if (Schema::hasColumn('order_payments', 'dining_session_id')) {
                $table->dropConstrainedForeignId('dining_session_id');
            }
        });

        Schema::table('orders', function (Blueprint $table): void {
            foreach (['origin_table_id', 'dining_table_id', 'origin_dining_session_id', 'dining_session_id'] as $fk) {
                if (Schema::hasColumn('orders', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }
            if (Schema::hasColumn('orders', 'order_round')) {
                $table->dropColumn('order_round');
            }
        });

        Schema::dropIfExists('split_bill_items');
        Schema::dropIfExists('split_bills');
        Schema::dropIfExists('table_merges');
        Schema::dropIfExists('table_transfers');
        Schema::dropIfExists('table_status_histories');

        if ($isPgsql) {
            DB::statement('ALTER TABLE dining_sessions DROP CONSTRAINT IF EXISTS dining_sessions_reservation_fk');
            DB::statement('ALTER TABLE dining_tables DROP CONSTRAINT IF EXISTS dining_tables_current_session_fk');
        }

        Schema::dropIfExists('table_reservations');
        Schema::dropIfExists('dining_session_tables');
        Schema::dropIfExists('dining_sessions');
        Schema::dropIfExists('dining_tables');
        Schema::dropIfExists('restaurant_floors');

        if ($isPgsql) {
            DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_channel_check');
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_channel_check CHECK (channel IN ('storefront', 'pos', 'mobile'))");
            DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_fulfilment_check');
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_fulfilment_check CHECK (fulfilment IN ('delivery', 'pickup'))");
        }

        Schema::table('restaurants', function (Blueprint $table): void {
            if (Schema::hasColumn('restaurants', 'dine_in_enabled')) {
                $table->dropColumn('dine_in_enabled');
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            foreach (['permissions', 'staff_role'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
