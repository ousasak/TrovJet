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

        // 1. Update PostgreSQL CHECK constraint for expanded PaymentStatus enum
        if ($isPgsql) {
            DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_status_check');
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_status_check CHECK (payment_status IN ('UNPAID', 'PROCESSING', 'PARTIALLY_PAID', 'PAID', 'PARTIALLY_REFUNDED', 'REFUNDED', 'FAILED'))");
        }

        // 2. Kitchen Stations
        if (! Schema::hasTable('kitchen_stations')) {
            Schema::create('kitchen_stations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('code', 32);
                $table->string('name', 100);
                $table->string('name_km', 100)->nullable();
                $table->string('color', 24)->default('#00008b');
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['restaurant_id', 'code']);
                $table->index(['restaurant_id', 'is_active', 'sort_order']);
            });
        }

        // 3. Extend menu_categories and foods with kitchen_station_id
        Schema::table('menu_categories', function (Blueprint $table): void {
            if (! Schema::hasColumn('menu_categories', 'kitchen_station_id')) {
                $table->foreignId('kitchen_station_id')
                    ->nullable()
                    ->after('restaurant_id')
                    ->constrained('kitchen_stations')
                    ->nullOnDelete();
            }
        });

        Schema::table('foods', function (Blueprint $table): void {
            if (! Schema::hasColumn('foods', 'kitchen_station_id')) {
                $table->foreignId('kitchen_station_id')
                    ->nullable()
                    ->after('menu_category_id')
                    ->constrained('kitchen_stations')
                    ->nullOnDelete();
            }
        });

        // 4. Cash Registers & Cashier Shifts
        if (! Schema::hasTable('cash_registers')) {
            Schema::create('cash_registers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('code', 32);
                $table->string('name', 100);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['restaurant_id', 'code']);
            });
        }

        if (! Schema::hasTable('cash_shifts')) {
            Schema::create('cash_shifts', function (Blueprint $table): void {
                $table->id();
                $table->string('shift_number', 32)->unique();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('cash_register_id')->nullable()->constrained('cash_registers')->nullOnDelete();
                $table->foreignId('cashier_user_id')->constrained('users')->restrictOnDelete();
                $table->string('status', 24)->default('OPEN');
                $table->decimal('opening_float_usd', 10, 2)->default(0);
                $table->decimal('opening_float_khr', 14, 0)->default(0);
                $table->text('opening_notes')->nullable();
                $table->timestamp('opened_at')->useCurrent();
                $table->foreignId('opened_by_user_id')->constrained('users')->restrictOnDelete();
                $table->decimal('expected_cash_usd', 10, 2)->nullable();
                $table->decimal('expected_cash_khr', 14, 0)->nullable();
                $table->decimal('counted_cash_usd', 10, 2)->nullable();
                $table->decimal('counted_cash_khr', 14, 0)->nullable();
                $table->decimal('variance_usd', 10, 2)->nullable();
                $table->decimal('variance_khr', 14, 0)->nullable();
                $table->text('closing_notes')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->foreignId('closed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('review_notes')->nullable();
                $table->timestamps();

                $table->index(['restaurant_id', 'status', 'opened_at']);
                $table->index(['cashier_user_id', 'status']);
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE cash_shifts ADD CONSTRAINT cash_shifts_status_check CHECK (status IN ('OPEN', 'CLOSED'))");
                DB::statement('ALTER TABLE cash_shifts ADD CONSTRAINT cash_shifts_float_check CHECK (opening_float_usd >= 0 AND opening_float_khr >= 0)');
                DB::statement("CREATE UNIQUE INDEX cash_shifts_open_register_unique ON cash_shifts (cash_register_id) WHERE status = 'OPEN' AND cash_register_id IS NOT NULL");
                DB::statement("CREATE UNIQUE INDEX cash_shifts_open_cashier_unique ON cash_shifts (cashier_user_id) WHERE status = 'OPEN'");
            }
        }

        // 5. Extend orders and order_items
        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'cashier_id')) {
                $table->foreignId('cashier_id')
                    ->nullable()
                    ->after('created_by_user_id')
                    ->constrained('users')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'cash_shift_id')) {
                $table->foreignId('cash_shift_id')
                    ->nullable()
                    ->after('cashier_id')
                    ->constrained('cash_shifts')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'cancellation_reason')) {
                $table->string('cancellation_reason', 255)->nullable()->after('special_instructions');
            }
            if (! Schema::hasColumn('orders', 'coupon_restored')) {
                $table->boolean('coupon_restored')->default(false)->after('coupon_code');
            }
        });

        Schema::table('order_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('order_items', 'is_cancelled')) {
                $table->boolean('is_cancelled')->default(false)->after('note');
            }
            if (! Schema::hasColumn('order_items', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('is_cancelled');
            }
            if (! Schema::hasColumn('order_items', 'cancellation_reason')) {
                $table->string('cancellation_reason', 255)->nullable()->after('cancelled_at');
            }
        });

        // 6. Kitchen Tickets, Items, Histories & Notifications
        if (! Schema::hasTable('kitchen_tickets')) {
            Schema::create('kitchen_tickets', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('ticket_number', 32);
                $table->string('status', 24)->default('NEW');
                $table->integer('priority')->default(0);
                $table->unsignedInteger('expected_prep_minutes')->default(15);
                $table->timestamp('accepted_at')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ready_at')->nullable();
                $table->timestamp('served_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['restaurant_id', 'status', 'priority', 'created_at'], 'kds_tickets_queue_idx');
                $table->index(['restaurant_id', 'updated_at'], 'kds_tickets_sync_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE kitchen_tickets ADD CONSTRAINT kitchen_tickets_status_check CHECK (status IN ('NEW', 'ACCEPTED', 'PREPARING', 'READY', 'SERVED', 'CANCELLED'))");
            }
        }

        if (! Schema::hasTable('kitchen_ticket_items')) {
            Schema::create('kitchen_ticket_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('kitchen_ticket_id')->constrained('kitchen_tickets')->cascadeOnDelete();
                $table->foreignId('order_item_id')->unique()->constrained('order_items')->cascadeOnDelete();
                $table->foreignId('kitchen_station_id')->nullable()->constrained('kitchen_stations')->nullOnDelete();
                $table->string('food_name');
                $table->unsignedInteger('quantity')->default(1);
                $table->json('selections')->nullable();
                $table->json('addons')->nullable();
                $table->text('note')->nullable();
                $table->string('status', 24)->default('NEW');
                $table->unsignedInteger('expected_prep_minutes')->default(15);
                $table->timestamp('accepted_at')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ready_at')->nullable();
                $table->timestamp('served_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->string('cancellation_reason', 255)->nullable();
                $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['kitchen_ticket_id', 'kitchen_station_id', 'status'], 'kds_items_station_status_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE kitchen_ticket_items ADD CONSTRAINT kitchen_ticket_items_status_check CHECK (status IN ('NEW', 'ACCEPTED', 'PREPARING', 'READY', 'SERVED', 'CANCELLED'))");
            }
        }

        if (! Schema::hasTable('kitchen_status_histories')) {
            Schema::create('kitchen_status_histories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('kitchen_ticket_id')->constrained('kitchen_tickets')->cascadeOnDelete();
                $table->foreignId('kitchen_ticket_item_id')->nullable()->constrained('kitchen_ticket_items')->nullOnDelete();
                $table->string('previous_status', 24)->nullable();
                $table->string('new_status', 24);
                $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('reason', 255)->nullable();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamps();

                $table->index(['kitchen_ticket_id', 'occurred_at'], 'kds_history_ticket_idx');
            });
        }

        if (! Schema::hasTable('kitchen_notifications')) {
            Schema::create('kitchen_notifications', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnDelete();
                $table->foreignId('kitchen_ticket_id')->nullable()->constrained('kitchen_tickets')->cascadeOnDelete();
                $table->foreignId('kitchen_station_id')->nullable()->constrained('kitchen_stations')->nullOnDelete();
                $table->string('type', 48);
                $table->string('dedupe_key', 120)->nullable()->unique();
                $table->string('title', 160);
                $table->string('message', 255);
                $table->json('payload')->nullable();
                $table->timestamp('acknowledged_at')->nullable();
                $table->foreignId('acknowledged_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['restaurant_id', 'acknowledged_at', 'created_at'], 'kds_notif_unread_idx');
            });
        }

        // 7. Order Payments Ledger & Verification Events
        if (! Schema::hasTable('order_payments')) {
            Schema::create('order_payments', function (Blueprint $table): void {
                $table->id();
                $table->string('payment_number', 32)->unique();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('restaurant_id')->constrained('restaurants')->restrictOnDelete();
                $table->foreignId('cash_shift_id')->nullable()->constrained('cash_shifts')->nullOnDelete();
                $table->foreignId('cashier_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('payment_method', 32);
                $table->string('provider', 32)->default('manual');
                $table->string('provider_transaction_id', 120)->nullable();
                $table->string('payment_reference', 120)->nullable();
                $table->string('idempotency_key', 100)->nullable()->unique();
                $table->decimal('amount', 10, 2);
                $table->decimal('tendered_amount', 14, 2)->nullable();
                $table->decimal('change_amount', 14, 2)->nullable();
                $table->string('currency', 8)->default('USD');
                $table->decimal('exchange_rate_snapshot', 14, 4)->default(4100);
                $table->decimal('amount_khr', 14, 0)->nullable();
                $table->string('status', 24)->default('PENDING');
                $table->decimal('refunded_amount', 10, 2)->default(0);
                $table->timestamp('paid_at')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('verification_note', 255)->nullable();
                $table->text('qr_payload')->nullable();
                $table->timestamp('provider_expires_at')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['order_id', 'status']);
                $table->index(['restaurant_id', 'status', 'created_at']);
                $table->index(['cash_shift_id', 'status']);
                $table->index('payment_reference');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE order_payments ADD CONSTRAINT order_payments_status_check CHECK (status IN ('PENDING', 'PROCESSING', 'PAID', 'FAILED', 'VOIDED', 'PARTIALLY_REFUNDED', 'REFUNDED'))");
                DB::statement('ALTER TABLE order_payments ADD CONSTRAINT order_payments_amount_check CHECK (amount > 0 AND refunded_amount >= 0 AND refunded_amount <= amount)');
                DB::statement('CREATE UNIQUE INDEX order_payments_provider_tx_unique ON order_payments (provider, provider_transaction_id) WHERE provider_transaction_id IS NOT NULL');
            }
        }

        if (! Schema::hasTable('payment_verification_events')) {
            Schema::create('payment_verification_events', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('order_payment_id')->constrained('order_payments')->cascadeOnDelete();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('event_type', 48);
                $table->string('previous_status', 24)->nullable();
                $table->string('new_status', 24);
                $table->string('provider', 32)->nullable();
                $table->string('provider_transaction_id', 120)->nullable();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('note', 255)->nullable();
                $table->json('payload_sanitized')->nullable();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamps();

                $table->index(['order_payment_id', 'occurred_at'], 'payment_events_payment_idx');
            });
        }

        // 8. Refund Requests & Refund Transactions
        if (! Schema::hasTable('refund_requests')) {
            Schema::create('refund_requests', function (Blueprint $table): void {
                $table->id();
                $table->string('refund_number', 32)->unique();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('restaurant_id')->constrained('restaurants')->restrictOnDelete();
                $table->foreignId('order_payment_id')->nullable()->constrained('order_payments')->nullOnDelete();
                $table->string('refund_type', 24)->default('FULL');
                $table->string('refund_method', 32)->default('cash');
                $table->decimal('amount', 10, 2);
                $table->string('currency', 8)->default('USD');
                $table->decimal('exchange_rate_snapshot', 14, 4)->default(4100);
                $table->string('reason', 255);
                $table->text('notes')->nullable();
                $table->string('supporting_reference', 120)->nullable();
                $table->json('refund_items')->nullable();
                $table->string('status', 24)->default('PENDING_APPROVAL');
                $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->foreignId('rejected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('rejected_at')->nullable();
                $table->string('rejection_reason', 255)->nullable();
                $table->foreignId('processed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('processed_at')->nullable();
                $table->boolean('coupon_restored')->default(false);
                $table->string('idempotency_key', 100)->nullable()->unique();
                $table->timestamps();

                $table->index(['restaurant_id', 'status', 'created_at']);
                $table->index(['order_id', 'status']);
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE refund_requests ADD CONSTRAINT refund_requests_status_check CHECK (status IN ('PENDING_APPROVAL', 'APPROVED', 'REJECTED', 'PROCESSING', 'COMPLETED', 'FAILED'))");
                DB::statement('ALTER TABLE refund_requests ADD CONSTRAINT refund_requests_amount_check CHECK (amount > 0)');
            }
        }

        if (! Schema::hasTable('refund_transactions')) {
            Schema::create('refund_transactions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('refund_request_id')->constrained('refund_requests')->cascadeOnDelete();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('order_payment_id')->constrained('order_payments')->restrictOnDelete();
                $table->foreignId('restaurant_id')->constrained('restaurants')->restrictOnDelete();
                $table->foreignId('cash_shift_id')->nullable()->constrained('cash_shifts')->nullOnDelete();
                $table->string('refund_method', 32);
                $table->string('provider', 32)->nullable();
                $table->string('provider_refund_id', 120)->nullable();
                $table->decimal('amount', 10, 2);
                $table->string('currency', 8)->default('USD');
                $table->decimal('exchange_rate_snapshot', 14, 4)->default(4100);
                $table->decimal('amount_khr', 14, 0)->nullable();
                $table->string('status', 24)->default('PENDING');
                $table->foreignId('processed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('processed_at')->nullable();
                $table->string('failure_reason', 255)->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['refund_request_id', 'status']);
                $table->index(['order_payment_id', 'status']);
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE refund_transactions ADD CONSTRAINT refund_transactions_status_check CHECK (status IN ('PENDING', 'PROCESSING', 'SUCCESS', 'FAILED'))");
                DB::statement('ALTER TABLE refund_transactions ADD CONSTRAINT refund_transactions_amount_check CHECK (amount > 0)');
            }
        }

        // 9. Cash Movements
        if (! Schema::hasTable('cash_movements')) {
            Schema::create('cash_movements', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('cash_shift_id')->constrained('cash_shifts')->restrictOnDelete();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('type', 24);
                $table->decimal('amount', 14, 2);
                $table->string('currency', 8)->default('USD');
                $table->string('reason', 255);
                $table->string('reference', 120)->nullable();
                $table->foreignId('order_payment_id')->nullable()->constrained('order_payments')->nullOnDelete();
                $table->foreignId('refund_transaction_id')->nullable()->constrained('refund_transactions')->nullOnDelete();
                $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamps();

                $table->index(['cash_shift_id', 'type', 'currency']);
                $table->index(['restaurant_id', 'occurred_at']);
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_type_check CHECK (type IN ('CASH_IN', 'CASH_OUT', 'CASH_DEPOSIT', 'CASH_WITHDRAWAL', 'CASH_SALE', 'CASH_REFUND', 'ADJUSTMENT'))");
                DB::statement('ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_amount_check CHECK (amount > 0)');
            }
        }

        // 10. Financial & Operational Audit Logs
        if (! Schema::hasTable('financial_audit_logs')) {
            Schema::create('financial_audit_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->nullable()->constrained('restaurants')->nullOnDelete();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('actor_role', 32)->nullable();
                $table->string('action', 64);
                $table->string('entity_type', 64);
                $table->string('entity_id', 64);
                $table->json('previous_state')->nullable();
                $table->json('new_state')->nullable();
                $table->string('reason', 255)->nullable();
                $table->string('request_reference', 100)->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamps();

                $table->index(['restaurant_id', 'occurred_at']);
                $table->index(['entity_type', 'entity_id']);
                $table->index('action');
            });
        }
    }

    public function down(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        Schema::dropIfExists('financial_audit_logs');
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('refund_transactions');
        Schema::dropIfExists('refund_requests');
        Schema::dropIfExists('payment_verification_events');
        Schema::dropIfExists('order_payments');
        Schema::dropIfExists('kitchen_notifications');
        Schema::dropIfExists('kitchen_status_histories');
        Schema::dropIfExists('kitchen_ticket_items');
        Schema::dropIfExists('kitchen_tickets');

        Schema::table('order_items', function (Blueprint $table): void {
            foreach (['cancellation_reason', 'cancelled_at', 'is_cancelled'] as $col) {
                if (Schema::hasColumn('order_items', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('orders', function (Blueprint $table): void {
            if (Schema::hasColumn('orders', 'cash_shift_id')) {
                $table->dropConstrainedForeignId('cash_shift_id');
            }
            if (Schema::hasColumn('orders', 'cashier_id')) {
                $table->dropConstrainedForeignId('cashier_id');
            }
            foreach (['coupon_restored', 'cancellation_reason'] as $col) {
                if (Schema::hasColumn('orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('cash_shifts');
        Schema::dropIfExists('cash_registers');

        Schema::table('foods', function (Blueprint $table): void {
            if (Schema::hasColumn('foods', 'kitchen_station_id')) {
                $table->dropConstrainedForeignId('kitchen_station_id');
            }
        });

        Schema::table('menu_categories', function (Blueprint $table): void {
            if (Schema::hasColumn('menu_categories', 'kitchen_station_id')) {
                $table->dropConstrainedForeignId('kitchen_station_id');
            }
        });

        Schema::dropIfExists('kitchen_stations');

        if ($isPgsql) {
            DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_status_check');
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_status_check CHECK (payment_status IN ('UNPAID', 'PAID', 'REFUNDED', 'FAILED'))");
        }
    }
};
