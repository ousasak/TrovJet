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

        // 1. Restaurant stock & tax policy extensions
        Schema::table('restaurants', function (Blueprint $table): void {
            if (! Schema::hasColumn('restaurants', 'allow_negative_stock')) {
                $table->boolean('allow_negative_stock')->default(false)->after('dine_in_enabled');
            }
            if (! Schema::hasColumn('restaurants', 'block_order_on_insufficient_stock')) {
                $table->boolean('block_order_on_insufficient_stock')->default(true)->after('allow_negative_stock');
            }
            if (! Schema::hasColumn('restaurants', 'auto_deduct_on_order')) {
                $table->boolean('auto_deduct_on_order')->default(true)->after('block_order_on_insufficient_stock');
            }
            if (! Schema::hasColumn('restaurants', 'stock_deduction_event')) {
                $table->string('stock_deduction_event', 24)->default('PREPARING')->after('auto_deduct_on_order');
            }
            if (! Schema::hasColumn('restaurants', 'tax_rate_percent')) {
                $table->decimal('tax_rate_percent', 5, 2)->default(0)->after('stock_deduction_event');
            }
        });

        Schema::table('foods', function (Blueprint $table): void {
            if (! Schema::hasColumn('foods', 'is_combo')) {
                $table->boolean('is_combo')->default(false)->after('available');
            }
        });

        // 2. Measurement Units & Generic Conversions
        if (! Schema::hasTable('measurement_units')) {
            Schema::create('measurement_units', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->nullable()->constrained('restaurants')->cascadeOnDelete();
                $table->string('code', 32);
                $table->string('name', 80);
                $table->string('name_km', 80)->nullable();
                $table->string('dimension', 24);
                $table->string('symbol', 16);
                $table->boolean('is_base')->default(false);
                $table->unsignedTinyInteger('decimal_places')->default(3);
                $table->boolean('is_system')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['restaurant_id', 'dimension', 'is_active'], 'mu_rest_dim_active_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE measurement_units ADD CONSTRAINT measurement_units_dimension_check CHECK (dimension IN ('WEIGHT', 'VOLUME', 'COUNT', 'LENGTH', 'PACKAGING', 'OTHER'))");
                DB::statement('CREATE UNIQUE INDEX measurement_units_system_code_unique ON measurement_units (LOWER(code)) WHERE restaurant_id IS NULL');
                DB::statement('CREATE UNIQUE INDEX measurement_units_rest_code_unique ON measurement_units (restaurant_id, LOWER(code)) WHERE restaurant_id IS NOT NULL');
            }
        }

        if (! Schema::hasTable('unit_conversions')) {
            Schema::create('unit_conversions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->nullable()->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('from_unit_id')->constrained('measurement_units')->cascadeOnDelete();
                $table->foreignId('to_unit_id')->constrained('measurement_units')->cascadeOnDelete();
                $table->decimal('factor', 18, 6);
                $table->boolean('is_active')->default(true);
                $table->string('notes', 255)->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['from_unit_id', 'to_unit_id', 'is_active'], 'uc_pair_active_idx');
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE unit_conversions ADD CONSTRAINT unit_conversions_factor_check CHECK (factor > 0)');
                DB::statement('ALTER TABLE unit_conversions ADD CONSTRAINT unit_conversions_distinct_units_check CHECK (from_unit_id <> to_unit_id)');
            }
        }

        // 3. Ingredient Categories, Locations, Suppliers, Ingredients
        if (! Schema::hasTable('ingredient_categories')) {
            Schema::create('ingredient_categories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('code', 32);
                $table->string('name', 100);
                $table->string('name_km', 100)->nullable();
                $table->string('description', 255)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['restaurant_id', 'code'], 'ing_cat_rest_code_unique');
                $table->unique(['restaurant_id', 'name'], 'ing_cat_rest_name_unique');
            });
        }

        if (! Schema::hasTable('inventory_locations')) {
            Schema::create('inventory_locations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('code', 32);
                $table->string('name', 100);
                $table->string('name_km', 100)->nullable();
                $table->string('type', 32)->default('STORAGE');
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['restaurant_id', 'code'], 'inv_loc_rest_code_unique');
                $table->index(['restaurant_id', 'is_active'], 'inv_loc_rest_active_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE inventory_locations ADD CONSTRAINT inventory_locations_type_check CHECK (type IN ('STORAGE', 'COLD_ROOM', 'DRY_GOODS', 'KITCHEN', 'BAR'))");
            }
        }

        if (! Schema::hasTable('suppliers')) {
            Schema::create('suppliers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('code', 32);
                $table->string('name', 150);
                $table->string('contact_person', 120)->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('email', 160)->nullable();
                $table->string('address', 255)->nullable();
                $table->string('tax_id', 64)->nullable();
                $table->string('payment_terms', 120)->nullable();
                $table->text('notes')->nullable();
                $table->string('status', 24)->default('ACTIVE');
                $table->timestamp('archived_at')->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['restaurant_id', 'code'], 'suppliers_rest_code_unique');
                $table->index(['restaurant_id', 'status'], 'suppliers_rest_status_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE suppliers ADD CONSTRAINT suppliers_status_check CHECK (status IN ('ACTIVE', 'ARCHIVED'))");
            }
        }

        if (! Schema::hasTable('ingredients')) {
            Schema::create('ingredients', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('ingredient_category_id')->constrained('ingredient_categories')->restrictOnDelete();
                $table->string('sku', 48);
                $table->string('name', 150);
                $table->string('name_en', 150)->nullable();
                $table->string('name_km', 150)->nullable();
                $table->string('image_url', 500)->nullable();
                $table->text('description')->nullable();
                $table->foreignId('base_unit_id')->constrained('measurement_units')->restrictOnDelete();
                $table->foreignId('purchase_unit_id')->nullable()->constrained('measurement_units')->restrictOnDelete();
                $table->foreignId('preferred_supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
                $table->foreignId('default_location_id')->nullable()->constrained('inventory_locations')->nullOnDelete();
                $table->string('storage_location', 120)->nullable();
                $table->decimal('minimum_stock', 16, 6)->default(0);
                $table->decimal('reorder_level', 16, 6)->default(0);
                $table->decimal('current_stock', 16, 6)->default(0);
                $table->decimal('reserved_stock', 16, 6)->default(0);
                $table->decimal('average_unit_cost', 14, 4)->nullable();
                $table->decimal('last_purchase_cost', 14, 4)->nullable();
                $table->boolean('track_expiry')->default(false);
                $table->boolean('track_batch')->default(false);
                $table->string('status', 24)->default('ACTIVE');
                $table->timestamp('archived_at')->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['restaurant_id', 'sku'], 'ingredients_rest_sku_unique');
                $table->index(['restaurant_id', 'status'], 'ingredients_rest_status_idx');
                $table->index(['restaurant_id', 'ingredient_category_id'], 'ingredients_rest_cat_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE ingredients ADD CONSTRAINT ingredients_status_check CHECK (status IN ('ACTIVE', 'ARCHIVED'))");
                DB::statement('ALTER TABLE ingredients ADD CONSTRAINT ingredients_thresholds_check CHECK (minimum_stock >= 0 AND reorder_level >= 0 AND reserved_stock >= 0)');
                DB::statement('ALTER TABLE ingredients ADD CONSTRAINT ingredients_cost_check CHECK (average_unit_cost IS NULL OR average_unit_cost >= 0)');
            }
        }

        if (! Schema::hasTable('ingredient_conversions')) {
            Schema::create('ingredient_conversions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->cascadeOnDelete();
                $table->foreignId('from_unit_id')->constrained('measurement_units')->restrictOnDelete();
                $table->foreignId('to_unit_id')->constrained('measurement_units')->restrictOnDelete();
                $table->decimal('factor', 18, 6);
                $table->boolean('is_active')->default(true);
                $table->string('notes', 255)->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['ingredient_id', 'from_unit_id', 'to_unit_id'], 'ing_conv_unique');
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE ingredient_conversions ADD CONSTRAINT ingredient_conversions_factor_check CHECK (factor > 0)');
                DB::statement('ALTER TABLE ingredient_conversions ADD CONSTRAINT ingredient_conversions_distinct_check CHECK (from_unit_id <> to_unit_id)');
            }
        }

        if (! Schema::hasTable('ingredient_cost_histories')) {
            Schema::create('ingredient_cost_histories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->cascadeOnDelete();
                $table->decimal('previous_average_cost', 14, 4)->nullable();
                $table->decimal('new_average_cost', 14, 4);
                $table->decimal('unit_cost_source', 14, 4);
                $table->decimal('quantity_delta', 16, 6)->default(0);
                $table->decimal('stock_after', 16, 6)->default(0);
                $table->string('source_type', 48);
                $table->unsignedBigInteger('source_id')->nullable();
                $table->string('notes', 255)->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('recorded_at')->useCurrent();
                $table->timestamps();

                $table->index(['ingredient_id', 'recorded_at'], 'ing_cost_hist_idx');
            });
        }

        if (! Schema::hasTable('supplier_ingredients')) {
            Schema::create('supplier_ingredients', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->cascadeOnDelete();
                $table->string('supplier_sku', 64)->nullable();
                $table->foreignId('purchase_unit_id')->constrained('measurement_units')->restrictOnDelete();
                $table->decimal('last_unit_price', 14, 4)->nullable();
                $table->unsignedInteger('lead_time_days')->nullable();
                $table->boolean('is_preferred')->default(false);
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->unique(['supplier_id', 'ingredient_id'], 'sup_ing_unique');
                $table->index(['ingredient_id', 'is_preferred'], 'sup_ing_preferred_idx');
            });
        }

        // 4. Inventory Balances, Batches, Ledger Transactions & Reservations
        if (! Schema::hasTable('inventory_balances')) {
            Schema::create('inventory_balances', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('inventory_location_id')->constrained('inventory_locations')->cascadeOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->cascadeOnDelete();
                $table->decimal('on_hand_qty', 16, 6)->default(0);
                $table->decimal('reserved_qty', 16, 6)->default(0);
                $table->timestamp('last_transaction_at')->nullable();
                $table->timestamps();

                $table->unique(['restaurant_id', 'inventory_location_id', 'ingredient_id'], 'inv_bal_unique');
                $table->index(['restaurant_id', 'ingredient_id'], 'inv_bal_rest_ing_idx');
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE inventory_balances ADD CONSTRAINT inventory_balances_reserved_check CHECK (reserved_qty >= 0)');
            }
        }

        if (! Schema::hasTable('inventory_batches')) {
            Schema::create('inventory_batches', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('inventory_location_id')->constrained('inventory_locations')->cascadeOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->cascadeOnDelete();
                $table->string('batch_number', 64);
                $table->date('expiry_date')->nullable();
                $table->decimal('initial_qty', 16, 6);
                $table->decimal('remaining_qty', 16, 6);
                $table->decimal('unit_cost', 14, 4)->nullable();
                $table->timestamp('received_at')->useCurrent();
                $table->string('source_type', 48)->nullable();
                $table->unsignedBigInteger('source_id')->nullable();
                $table->string('status', 24)->default('ACTIVE');
                $table->timestamps();

                $table->unique(['restaurant_id', 'inventory_location_id', 'ingredient_id', 'batch_number'], 'inv_batches_unique');
                $table->index(['restaurant_id', 'expiry_date', 'status'], 'inv_batches_expiry_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE inventory_batches ADD CONSTRAINT inventory_batches_status_check CHECK (status IN ('ACTIVE', 'DEPLETED', 'EXPIRED'))");
                DB::statement('ALTER TABLE inventory_batches ADD CONSTRAINT inventory_batches_qty_check CHECK (initial_qty >= 0 AND remaining_qty >= 0)');
            }
        }

        if (! Schema::hasTable('inventory_transactions')) {
            Schema::create('inventory_transactions', function (Blueprint $table): void {
                $table->id();
                $table->string('transaction_number', 36)->unique();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('inventory_location_id')->constrained('inventory_locations')->restrictOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
                $table->foreignId('inventory_batch_id')->nullable()->constrained('inventory_batches')->nullOnDelete();
                $table->string('transaction_type', 36);
                $table->decimal('quantity', 16, 6);
                $table->foreignId('unit_id')->constrained('measurement_units')->restrictOnDelete();
                $table->decimal('input_quantity', 16, 6);
                $table->foreignId('input_unit_id')->constrained('measurement_units')->restrictOnDelete();
                $table->decimal('on_hand_delta', 16, 6)->default(0);
                $table->decimal('reserved_delta', 16, 6)->default(0);
                $table->decimal('on_hand_after', 16, 6)->default(0);
                $table->decimal('reserved_after', 16, 6)->default(0);
                $table->decimal('unit_cost', 14, 4)->nullable();
                $table->decimal('total_cost', 14, 4)->nullable();
                $table->string('reference_type', 64)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('reference_number', 64)->nullable();
                $table->string('idempotency_key', 128)->nullable()->unique();
                $table->string('batch_number', 64)->nullable();
                $table->date('expiry_date')->nullable();
                $table->text('notes')->nullable();
                $table->boolean('is_override')->default(false);
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('transaction_date')->useCurrent();
                $table->timestamps();

                $table->index(['restaurant_id', 'ingredient_id', 'transaction_date'], 'inv_tx_rest_ing_date_idx');
                $table->index(['restaurant_id', 'transaction_type', 'transaction_date'], 'inv_tx_rest_type_date_idx');
                $table->index(['reference_type', 'reference_id'], 'inv_tx_ref_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE inventory_transactions ADD CONSTRAINT inventory_transactions_type_check CHECK (transaction_type IN ('OPENING_STOCK', 'PURCHASE_RECEIVED', 'RECIPE_CONSUMPTION', 'STOCK_ADJUSTMENT_IN', 'STOCK_ADJUSTMENT_OUT', 'WASTE', 'EXPIRED_STOCK', 'RETURN_TO_SUPPLIER', 'STOCK_TRANSFER_IN', 'STOCK_TRANSFER_OUT', 'RESERVATION', 'RESERVATION_RELEASE', 'CONSUMPTION_REVERSAL'))");
            }
        }

        if (! Schema::hasTable('inventory_reservations')) {
            Schema::create('inventory_reservations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('inventory_location_id')->constrained('inventory_locations')->restrictOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
                $table->decimal('quantity', 16, 6);
                $table->decimal('consumed_quantity', 16, 6)->default(0);
                $table->string('status', 24)->default('ACTIVE');
                $table->string('idempotency_key', 128)->unique();
                $table->timestamp('reserved_at')->useCurrent();
                $table->timestamp('consumed_at')->nullable();
                $table->timestamp('released_at')->nullable();
                $table->timestamps();

                $table->unique(['order_item_id', 'ingredient_id'], 'inv_res_item_ing_unique');
                $table->index(['order_id', 'status'], 'inv_res_order_status_idx');
                $table->index(['ingredient_id', 'status'], 'inv_res_ing_status_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE inventory_reservations ADD CONSTRAINT inventory_reservations_status_check CHECK (status IN ('ACTIVE', 'CONSUMED', 'RELEASED'))");
                DB::statement('ALTER TABLE inventory_reservations ADD CONSTRAINT inventory_reservations_qty_check CHECK (quantity > 0 AND consumed_quantity >= 0)');
            }
        }

        // 5. Purchase Orders & Goods Receiving
        if (! Schema::hasTable('purchase_orders')) {
            Schema::create('purchase_orders', function (Blueprint $table): void {
                $table->id();
                $table->string('po_number', 36)->unique();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
                $table->foreignId('inventory_location_id')->constrained('inventory_locations')->restrictOnDelete();
                $table->string('status', 28)->default('DRAFT');
                $table->date('order_date');
                $table->date('expected_date')->nullable();
                $table->decimal('subtotal', 12, 2)->default(0);
                $table->decimal('discount_amount', 12, 2)->default(0);
                $table->decimal('additional_charges', 12, 2)->default(0);
                $table->decimal('total_amount', 12, 2)->default(0);
                $table->text('notes')->nullable();
                $table->string('rejection_reason', 255)->nullable();
                $table->string('cancellation_reason', 255)->nullable();
                $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('submitted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->foreignId('rejected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('rejected_at')->nullable();
                $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();

                $table->index(['restaurant_id', 'status', 'order_date'], 'po_rest_status_date_idx');
                $table->index(['supplier_id', 'status'], 'po_sup_status_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE purchase_orders ADD CONSTRAINT purchase_orders_status_check CHECK (status IN ('DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED', 'PARTIALLY_RECEIVED', 'RECEIVED', 'CLOSED', 'CANCELLED'))");
                DB::statement('ALTER TABLE purchase_orders ADD CONSTRAINT purchase_orders_money_check CHECK (subtotal >= 0 AND discount_amount >= 0 AND additional_charges >= 0 AND total_amount >= 0)');
            }
        }

        if (! Schema::hasTable('purchase_order_items')) {
            Schema::create('purchase_order_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
                $table->foreignId('purchase_unit_id')->constrained('measurement_units')->restrictOnDelete();
                $table->decimal('ordered_qty', 16, 6);
                $table->decimal('received_qty', 16, 6)->default(0);
                $table->decimal('rejected_qty', 16, 6)->default(0);
                $table->decimal('unit_cost', 14, 4);
                $table->decimal('line_total', 12, 2);
                $table->decimal('conversion_factor_snapshot', 18, 6)->nullable();
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index('purchase_order_id', 'po_items_po_idx');
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE purchase_order_items ADD CONSTRAINT po_items_qty_check CHECK (ordered_qty > 0 AND received_qty >= 0 AND rejected_qty >= 0 AND unit_cost >= 0)');
            }
        }

        if (! Schema::hasTable('goods_receipts')) {
            Schema::create('goods_receipts', function (Blueprint $table): void {
                $table->id();
                $table->string('receipt_number', 36)->unique();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
                $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
                $table->foreignId('inventory_location_id')->constrained('inventory_locations')->restrictOnDelete();
                $table->string('idempotency_key', 128)->nullable()->unique();
                $table->timestamp('received_at')->useCurrent();
                $table->string('supplier_invoice_number', 80)->nullable();
                $table->decimal('total_received_cost', 12, 2)->default(0);
                $table->boolean('has_discrepancy')->default(false);
                $table->text('discrepancy_notes')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('received_by_user_id')->constrained('users')->restrictOnDelete();
                $table->timestamps();

                $table->index(['purchase_order_id', 'received_at'], 'gr_po_date_idx');
                $table->index(['restaurant_id', 'received_at'], 'gr_rest_date_idx');
            });
        }

        if (! Schema::hasTable('goods_receipt_items')) {
            Schema::create('goods_receipt_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->cascadeOnDelete();
                $table->foreignId('purchase_order_item_id')->constrained('purchase_order_items')->restrictOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
                $table->foreignId('purchase_unit_id')->constrained('measurement_units')->restrictOnDelete();
                $table->decimal('received_qty', 16, 6);
                $table->decimal('rejected_qty', 16, 6)->default(0);
                $table->decimal('damaged_qty', 16, 6)->default(0);
                $table->decimal('conversion_factor', 18, 6);
                $table->decimal('base_received_qty', 16, 6);
                $table->decimal('actual_unit_cost', 14, 4);
                $table->decimal('base_unit_cost', 14, 4);
                $table->decimal('total_cost', 12, 2);
                $table->string('batch_number', 64)->nullable();
                $table->date('expiry_date')->nullable();
                $table->string('discrepancy_type', 32)->default('NONE');
                $table->string('discrepancy_note', 255)->nullable();
                $table->timestamps();
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE goods_receipt_items ADD CONSTRAINT gr_items_discrepancy_check CHECK (discrepancy_type IN ('NONE', 'SHORT', 'OVER', 'DAMAGED', 'REJECTED', 'PRICE_DIFF'))");
                DB::statement('ALTER TABLE goods_receipt_items ADD CONSTRAINT gr_items_qty_check CHECK (received_qty >= 0 AND rejected_qty >= 0 AND damaged_qty >= 0 AND conversion_factor > 0 AND actual_unit_cost >= 0)');
            }
        }

        // 6. Recipes / BOM, Versions, Modifiers & Combos
        if (! Schema::hasTable('recipes')) {
            Schema::create('recipes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('food_id')->constrained('foods')->cascadeOnDelete();
                $table->foreignId('food_option_choice_id')->nullable()->constrained('food_option_choices')->cascadeOnDelete();
                $table->string('name', 150);
                $table->unsignedInteger('version')->default(1);
                $table->decimal('serving_size', 10, 3)->default(1);
                $table->decimal('yield_quantity', 10, 3)->default(1);
                $table->string('yield_unit', 32)->default('serving');
                $table->text('instructions')->nullable();
                $table->text('notes')->nullable();
                $table->string('status', 24)->default('ACTIVE');
                $table->decimal('cached_total_cost', 14, 4)->nullable();
                $table->decimal('cached_unit_cost', 14, 4)->nullable();
                $table->boolean('cost_complete')->default(false);
                $table->timestamp('cost_calculated_at')->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['restaurant_id', 'status'], 'recipes_rest_status_idx');
                $table->index(['food_id', 'food_option_choice_id', 'status'], 'recipes_food_choice_status_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE recipes ADD CONSTRAINT recipes_status_check CHECK (status IN ('ACTIVE', 'ARCHIVED'))");
                DB::statement('ALTER TABLE recipes ADD CONSTRAINT recipes_yield_check CHECK (serving_size > 0 AND yield_quantity > 0)');
                DB::statement("CREATE UNIQUE INDEX recipes_active_food_choice_unique ON recipes (food_id, COALESCE(food_option_choice_id, 0)) WHERE status = 'ACTIVE'");
            }
        }

        if (! Schema::hasTable('recipe_items')) {
            Schema::create('recipe_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('recipe_id')->constrained('recipes')->cascadeOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
                $table->foreignId('unit_id')->constrained('measurement_units')->restrictOnDelete();
                $table->decimal('quantity', 16, 6);
                $table->decimal('wastage_percent', 5, 2)->default(0);
                $table->unsignedInteger('sort_order')->default(0);
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->unique(['recipe_id', 'ingredient_id'], 'recipe_items_unique');
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE recipe_items ADD CONSTRAINT recipe_items_qty_check CHECK (quantity > 0 AND wastage_percent >= 0 AND wastage_percent < 100)');
            }
        }

        if (! Schema::hasTable('recipe_versions')) {
            Schema::create('recipe_versions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('recipe_id')->constrained('recipes')->cascadeOnDelete();
                $table->unsignedInteger('version');
                $table->decimal('serving_size', 10, 3);
                $table->decimal('yield_quantity', 10, 3);
                $table->json('items_snapshot');
                $table->decimal('total_cost_snapshot', 14, 4)->nullable();
                $table->decimal('cost_per_serving_snapshot', 14, 4)->nullable();
                $table->string('change_note', 255)->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('effective_from')->useCurrent();
                $table->timestamps();

                $table->unique(['recipe_id', 'version'], 'recipe_versions_unique');
            });
        }

        if (! Schema::hasTable('recipe_modifiers')) {
            Schema::create('recipe_modifiers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('food_id')->constrained('foods')->cascadeOnDelete();
                $table->foreignId('food_option_choice_id')->nullable()->constrained('food_option_choices')->cascadeOnDelete();
                $table->foreignId('food_addon_id')->nullable()->constrained('food_addons')->cascadeOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
                $table->foreignId('unit_id')->nullable()->constrained('measurement_units')->restrictOnDelete();
                $table->string('adjustment_type', 24)->default('ADD');
                $table->decimal('quantity', 16, 6)->default(0);
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['food_id', 'food_option_choice_id'], 'rec_mod_food_choice_idx');
                $table->index(['food_id', 'food_addon_id'], 'rec_mod_food_addon_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE recipe_modifiers ADD CONSTRAINT recipe_modifiers_type_check CHECK (adjustment_type IN ('ADD', 'REMOVE', 'MULTIPLY', 'REPLACE'))");
                DB::statement('ALTER TABLE recipe_modifiers ADD CONSTRAINT recipe_modifiers_qty_check CHECK (quantity >= 0)');
                DB::statement('ALTER TABLE recipe_modifiers ADD CONSTRAINT recipe_modifiers_target_check CHECK ((food_option_choice_id IS NOT NULL AND food_addon_id IS NULL) OR (food_option_choice_id IS NULL AND food_addon_id IS NOT NULL))');
            }
        }

        if (! Schema::hasTable('food_combo_items')) {
            Schema::create('food_combo_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('combo_food_id')->constrained('foods')->cascadeOnDelete();
                $table->foreignId('component_food_id')->constrained('foods')->restrictOnDelete();
                $table->foreignId('component_option_choice_id')->nullable()->constrained('food_option_choices')->nullOnDelete();
                $table->decimal('quantity', 10, 3)->default(1);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index('combo_food_id', 'combo_items_combo_idx');
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE food_combo_items ADD CONSTRAINT food_combo_items_qty_check CHECK (quantity > 0)');
                DB::statement('ALTER TABLE food_combo_items ADD CONSTRAINT food_combo_items_diff_check CHECK (combo_food_id <> component_food_id)');
            }
        }

        if (! Schema::hasTable('order_item_cost_snapshots')) {
            Schema::create('order_item_cost_snapshots', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('order_item_id')->unique()->constrained('order_items')->cascadeOnDelete();
                $table->foreignId('food_id')->nullable()->constrained('foods')->nullOnDelete();
                $table->foreignId('recipe_id')->nullable()->constrained('recipes')->nullOnDelete();
                $table->unsignedInteger('recipe_version')->nullable();
                $table->unsignedInteger('quantity');
                $table->decimal('unit_selling_price', 10, 2);
                $table->decimal('line_net_sales', 10, 2);
                $table->decimal('theoretical_unit_cost', 14, 4)->nullable();
                $table->decimal('theoretical_total_cost', 14, 4)->nullable();
                $table->decimal('actual_total_cost', 14, 4)->nullable();
                $table->boolean('cost_complete')->default(true);
                $table->json('missing_cost_ingredients')->nullable();
                $table->json('ingredient_breakdown')->nullable();
                $table->string('consumption_status', 24)->default('PENDING');
                $table->timestamp('consumed_at')->nullable();
                $table->timestamps();

                $table->index(['restaurant_id', 'order_id'], 'oics_rest_order_idx');
                $table->index(['restaurant_id', 'consumption_status', 'consumed_at'], 'oics_rest_status_date_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE order_item_cost_snapshots ADD CONSTRAINT oics_status_check CHECK (consumption_status IN ('PENDING', 'RESERVED', 'CONSUMED', 'RELEASED', 'NO_RECIPE'))");
            }
        }

        // 7. Waste, Adjustments, Stock Counts & Stock Transfers
        if (! Schema::hasTable('inventory_wastes')) {
            Schema::create('inventory_wastes', function (Blueprint $table): void {
                $table->id();
                $table->string('waste_number', 36)->unique();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('inventory_location_id')->constrained('inventory_locations')->restrictOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
                $table->foreignId('unit_id')->constrained('measurement_units')->restrictOnDelete();
                $table->decimal('quantity', 16, 6);
                $table->decimal('base_quantity', 16, 6);
                $table->decimal('unit_cost_snapshot', 14, 4)->nullable();
                $table->decimal('total_cost', 12, 2)->default(0);
                $table->string('waste_category', 40);
                $table->string('reason', 255);
                $table->text('notes')->nullable();
                $table->string('attachment_url', 500)->nullable();
                $table->string('batch_number', 64)->nullable();
                $table->date('waste_date');
                $table->string('status', 24)->default('DRAFT');
                $table->string('rejection_reason', 255)->nullable();
                $table->foreignId('reported_by_user_id')->constrained('users')->restrictOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->foreignId('rejected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('rejected_at')->nullable();
                $table->timestamps();

                $table->index(['restaurant_id', 'status', 'waste_date'], 'inv_wastes_rest_status_date_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE inventory_wastes ADD CONSTRAINT inventory_wastes_status_check CHECK (status IN ('DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED'))");
                DB::statement("ALTER TABLE inventory_wastes ADD CONSTRAINT inventory_wastes_cat_check CHECK (waste_category IN ('SPOILAGE', 'EXPIRED', 'BURNED', 'PREP_MISTAKE', 'SPILLAGE', 'DAMAGED_PACKAGING', 'OTHER'))");
                DB::statement('ALTER TABLE inventory_wastes ADD CONSTRAINT inventory_wastes_qty_check CHECK (quantity > 0 AND base_quantity > 0)');
            }
        }

        if (! Schema::hasTable('inventory_adjustments')) {
            Schema::create('inventory_adjustments', function (Blueprint $table): void {
                $table->id();
                $table->string('adjustment_number', 36)->unique();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('inventory_location_id')->constrained('inventory_locations')->restrictOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
                $table->foreignId('unit_id')->constrained('measurement_units')->restrictOnDelete();
                $table->string('adjustment_type', 16);
                $table->string('reason', 255);
                $table->text('notes')->nullable();
                $table->string('attachment_url', 500)->nullable();
                $table->decimal('before_qty', 16, 6);
                $table->decimal('adjusted_qty', 16, 6);
                $table->decimal('base_adjusted_qty', 16, 6);
                $table->decimal('after_qty', 16, 6);
                $table->decimal('unit_cost', 14, 4)->nullable();
                $table->decimal('total_cost', 12, 2)->default(0);
                $table->string('status', 24)->default('APPROVED');
                $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->foreignId('rejected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('rejected_at')->nullable();
                $table->string('rejection_reason', 255)->nullable();
                $table->timestamps();

                $table->index(['restaurant_id', 'status', 'created_at'], 'inv_adj_rest_status_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE inventory_adjustments ADD CONSTRAINT inventory_adjustments_type_check CHECK (adjustment_type IN ('IN', 'OUT'))");
                DB::statement("ALTER TABLE inventory_adjustments ADD CONSTRAINT inventory_adjustments_status_check CHECK (status IN ('DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED'))");
                DB::statement('ALTER TABLE inventory_adjustments ADD CONSTRAINT inventory_adjustments_qty_check CHECK (adjusted_qty > 0 AND base_adjusted_qty > 0)');
            }
        }

        if (! Schema::hasTable('stock_counts')) {
            Schema::create('stock_counts', function (Blueprint $table): void {
                $table->id();
                $table->string('count_number', 36)->unique();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('inventory_location_id')->constrained('inventory_locations')->restrictOnDelete();
                $table->string('title', 150);
                $table->date('count_date');
                $table->string('status', 24)->default('DRAFT');
                $table->text('notes')->nullable();
                $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('submitted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->foreignId('applied_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('applied_at')->nullable();
                $table->foreignId('rejected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('rejected_at')->nullable();
                $table->string('rejection_reason', 255)->nullable();
                $table->timestamps();

                $table->index(['restaurant_id', 'status', 'count_date'], 'sc_rest_status_date_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE stock_counts ADD CONSTRAINT stock_counts_status_check CHECK (status IN ('DRAFT', 'SUBMITTED', 'APPROVED', 'APPLIED', 'REJECTED'))");
            }
        }

        if (! Schema::hasTable('stock_count_items')) {
            Schema::create('stock_count_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('stock_count_id')->constrained('stock_counts')->cascadeOnDelete();
                $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
                $table->foreignId('unit_id')->constrained('measurement_units')->restrictOnDelete();
                $table->decimal('system_qty', 16, 6);
                $table->decimal('counted_qty', 16, 6)->nullable();
                $table->decimal('variance_qty', 16, 6)->nullable();
                $table->decimal('unit_cost_snapshot', 14, 4)->nullable();
                $table->decimal('variance_cost', 12, 2)->nullable();
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->unique(['stock_count_id', 'ingredient_id'], 'sc_items_unique');
            });
        }

        if (! Schema::hasTable('stock_transfers')) {
            Schema::create('stock_transfers', function (Blueprint $table): void {
                $table->id();
                $table->string('transfer_number', 36)->unique();
                $table->foreignId('from_restaurant_id')->constrained('restaurants')->restrictOnDelete();
                $table->foreignId('to_restaurant_id')->constrained('restaurants')->restrictOnDelete();
                $table->foreignId('from_location_id')->constrained('inventory_locations')->restrictOnDelete();
                $table->foreignId('to_location_id')->constrained('inventory_locations')->restrictOnDelete();
                $table->string('status', 24)->default('DRAFT');
                $table->text('notes')->nullable();
                $table->text('discrepancy_notes')->nullable();
                $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('submitted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->foreignId('dispatched_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('dispatched_at')->nullable();
                $table->foreignId('received_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('received_at')->nullable();
                $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();

                $table->index(['from_restaurant_id', 'status'], 'st_from_rest_status_idx');
                $table->index(['to_restaurant_id', 'status'], 'st_to_rest_status_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE stock_transfers ADD CONSTRAINT stock_transfers_status_check CHECK (status IN ('DRAFT', 'SUBMITTED', 'APPROVED', 'DISPATCHED', 'RECEIVED', 'CANCELLED'))");
                DB::statement('ALTER TABLE stock_transfers ADD CONSTRAINT stock_transfers_diff_loc_check CHECK (from_location_id <> to_location_id)');
            }
        }

        if (! Schema::hasTable('stock_transfer_items')) {
            Schema::create('stock_transfer_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('stock_transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
                $table->foreignId('from_ingredient_id')->constrained('ingredients')->restrictOnDelete();
                $table->foreignId('to_ingredient_id')->nullable()->constrained('ingredients')->nullOnDelete();
                $table->foreignId('unit_id')->constrained('measurement_units')->restrictOnDelete();
                $table->decimal('requested_qty', 16, 6);
                $table->decimal('dispatched_qty', 16, 6)->default(0);
                $table->decimal('received_qty', 16, 6)->default(0);
                $table->decimal('unit_cost_snapshot', 14, 4)->nullable();
                $table->string('discrepancy_note', 255)->nullable();
                $table->timestamps();
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE stock_transfer_items ADD CONSTRAINT st_items_qty_check CHECK (requested_qty > 0 AND dispatched_qty >= 0 AND received_qty >= 0)');
            }
        }

        // 8. Operating Expenses & Categories
        if (! Schema::hasTable('expense_categories')) {
            Schema::create('expense_categories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('code', 32);
                $table->string('name', 100);
                $table->string('name_km', 100)->nullable();
                $table->string('description', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->unique(['restaurant_id', 'code'], 'exp_cat_rest_code_unique');
            });
        }

        if (! Schema::hasTable('expenses')) {
            Schema::create('expenses', function (Blueprint $table): void {
                $table->id();
                $table->string('expense_number', 36)->unique();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
                $table->string('description', 255);
                $table->decimal('amount', 12, 2);
                $table->string('currency', 8)->default('USD');
                $table->decimal('exchange_rate_snapshot', 14, 4)->default(4100);
                $table->decimal('amount_usd', 12, 2);
                $table->date('expense_date');
                $table->string('payment_method', 32)->default('cash');
                $table->string('reference_number', 100)->nullable();
                $table->string('attachment_url', 500)->nullable();
                $table->text('notes')->nullable();
                $table->string('status', 24)->default('APPROVED');
                $table->string('rejection_reason', 255)->nullable();
                $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->foreignId('rejected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('rejected_at')->nullable();
                $table->timestamps();

                $table->index(['restaurant_id', 'expense_date', 'status'], 'expenses_rest_date_status_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE expenses ADD CONSTRAINT expenses_status_check CHECK (status IN ('DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED'))");
                DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_amount_check CHECK (amount > 0 AND amount_usd > 0)');
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('stock_count_items');
        Schema::dropIfExists('stock_counts');
        Schema::dropIfExists('inventory_adjustments');
        Schema::dropIfExists('inventory_wastes');
        Schema::dropIfExists('order_item_cost_snapshots');
        Schema::dropIfExists('food_combo_items');
        Schema::dropIfExists('recipe_modifiers');
        Schema::dropIfExists('recipe_versions');
        Schema::dropIfExists('recipe_items');
        Schema::dropIfExists('recipes');
        Schema::dropIfExists('goods_receipt_items');
        Schema::dropIfExists('goods_receipts');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('inventory_reservations');
        Schema::dropIfExists('inventory_transactions');
        Schema::dropIfExists('inventory_batches');
        Schema::dropIfExists('inventory_balances');
        Schema::dropIfExists('supplier_ingredients');
        Schema::dropIfExists('ingredient_cost_histories');
        Schema::dropIfExists('ingredient_conversions');
        Schema::dropIfExists('ingredients');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('inventory_locations');
        Schema::dropIfExists('ingredient_categories');
        Schema::dropIfExists('unit_conversions');
        Schema::dropIfExists('measurement_units');

        Schema::table('foods', function (Blueprint $table): void {
            if (Schema::hasColumn('foods', 'is_combo')) {
                $table->dropColumn('is_combo');
            }
        });

        Schema::table('restaurants', function (Blueprint $table): void {
            foreach ([
                'tax_rate_percent',
                'stock_deduction_event',
                'auto_deduct_on_order',
                'block_order_on_insufficient_stock',
                'allow_negative_stock',
            ] as $col) {
                if (Schema::hasColumn('restaurants', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
