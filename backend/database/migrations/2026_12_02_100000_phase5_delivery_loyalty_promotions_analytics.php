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

        // 1. Restaurant Phase 5 settings
        Schema::table('restaurants', function (Blueprint $table): void {
            if (! Schema::hasColumn('restaurants', 'auto_assign_driver')) {
                $table->boolean('auto_assign_driver')->default(false);
            }
            if (! Schema::hasColumn('restaurants', 'delivery_max_active_per_driver')) {
                $table->unsignedInteger('delivery_max_active_per_driver')->default(3);
            }
            if (! Schema::hasColumn('restaurants', 'default_delivery_eta_minutes')) {
                $table->unsignedInteger('default_delivery_eta_minutes')->default(35);
            }
            if (! Schema::hasColumn('restaurants', 'loyalty_enabled')) {
                $table->boolean('loyalty_enabled')->default(true);
            }
            if (! Schema::hasColumn('restaurants', 'promotions_allow_stacking')) {
                $table->boolean('promotions_allow_stacking')->default(true);
            }
            if (! Schema::hasColumn('restaurants', 'driver_share_location_live')) {
                $table->boolean('driver_share_location_live')->default(true);
            }
        });

        // 2. Extend foods for Phase 5 Combo Meal scheduling without duplicating combos
        Schema::table('foods', function (Blueprint $table): void {
            if (! Schema::hasColumn('foods', 'combo_description')) {
                $table->text('combo_description')->nullable();
            }
            if (! Schema::hasColumn('foods', 'combo_start_at')) {
                $table->timestamp('combo_start_at')->nullable();
            }
            if (! Schema::hasColumn('foods', 'combo_end_at')) {
                $table->timestamp('combo_end_at')->nullable();
            }
            if (! Schema::hasColumn('foods', 'combo_active_days')) {
                $table->json('combo_active_days')->nullable();
            }
            if (! Schema::hasColumn('foods', 'combo_start_time')) {
                $table->string('combo_start_time', 10)->nullable();
            }
            if (! Schema::hasColumn('foods', 'combo_end_time')) {
                $table->string('combo_end_time', 10)->nullable();
            }
        });

        // 3. Delivery Zones
        if (! Schema::hasTable('delivery_zones')) {
            Schema::create('delivery_zones', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('code', 40)->nullable();
                $table->string('name', 120);
                $table->string('name_km', 120)->nullable();
                $table->text('description')->nullable();
                $table->json('provinces')->nullable();
                $table->json('cities')->nullable();
                $table->json('districts')->nullable();
                $table->json('communes')->nullable();
                $table->decimal('center_latitude', 10, 7)->nullable();
                $table->decimal('center_longitude', 10, 7)->nullable();
                $table->decimal('max_radius_km', 8, 2)->nullable();
                $table->string('fee_type', 30)->default('FIXED');
                $table->decimal('delivery_fee', 10, 2)->default(0);
                $table->decimal('free_delivery_threshold', 10, 2)->nullable();
                $table->decimal('minimum_order_amount', 10, 2)->default(0);
                $table->decimal('distance_fee_per_km', 10, 2)->default(0);
                $table->decimal('base_distance_km', 8, 2)->default(0);
                $table->unsignedInteger('estimated_minutes')->default(30);
                $table->integer('priority')->default(10);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['restaurant_id', 'is_active'], 'deliv_zones_rest_active_idx');
                $table->unique(['restaurant_id', 'code'], 'deliv_zones_rest_code_unique');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE delivery_zones ADD CONSTRAINT delivery_zones_fee_type_check CHECK (fee_type IN ('FIXED', 'DISTANCE_TIERED', 'ORDER_THRESHOLD'))");
                DB::statement('ALTER TABLE delivery_zones ADD CONSTRAINT delivery_zones_amounts_check CHECK (delivery_fee >= 0 AND minimum_order_amount >= 0 AND distance_fee_per_km >= 0 AND base_distance_km >= 0)');
            }
        }

        // 4. Driver Profiles
        if (! Schema::hasTable('driver_profiles')) {
            Schema::create('driver_profiles', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->foreignId('restaurant_id')->nullable()->constrained('restaurants')->nullOnDelete();
                $table->string('vehicle_type', 30)->default('MOTORBIKE');
                $table->string('vehicle_plate', 40)->nullable();
                $table->string('license_number', 60)->nullable();
                $table->string('availability_status', 30)->default('OFFLINE');
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('max_concurrent_deliveries')->default(2);
                $table->decimal('current_latitude', 10, 7)->nullable();
                $table->decimal('current_longitude', 10, 7)->nullable();
                $table->timestamp('last_location_at')->nullable();
                $table->string('emergency_contact', 120)->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['restaurant_id', 'availability_status', 'is_active'], 'driver_profiles_rest_avail_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE driver_profiles ADD CONSTRAINT driver_profiles_vehicle_check CHECK (vehicle_type IN ('MOTORBIKE', 'BICYCLE', 'CAR', 'VAN', 'OTHER'))");
                DB::statement("ALTER TABLE driver_profiles ADD CONSTRAINT driver_profiles_avail_check CHECK (availability_status IN ('AVAILABLE', 'BUSY', 'ON_BREAK', 'OFFLINE', 'SUSPENDED'))");
            }
        }

        // 5. Loyalty Programs, Tiers, Accounts & Rewards
        if (! Schema::hasTable('loyalty_programs')) {
            Schema::create('loyalty_programs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->unique()->constrained('restaurants')->cascadeOnDelete();
                $table->boolean('is_active')->default(true);
                $table->string('name', 120)->default('TrovJet Rewards');
                $table->string('name_km', 120)->nullable();
                $table->decimal('points_per_usd', 8, 2)->default(10.00);
                $table->decimal('usd_per_point', 8, 4)->default(0.0100);
                $table->decimal('minimum_order_to_earn', 10, 2)->default(1.00);
                $table->unsignedInteger('minimum_points_to_redeem')->default(50);
                $table->decimal('max_redemption_percent_of_order', 5, 2)->default(50.00);
                $table->unsignedInteger('points_expiry_days')->nullable();
                $table->string('rounding_mode', 20)->default('FLOOR');
                $table->string('calculation_basis', 40)->default('SUBTOTAL_AFTER_DISCOUNT');
                $table->boolean('earn_on_storefront')->default(true);
                $table->boolean('earn_on_pos')->default(true);
                $table->boolean('earn_on_dine_in')->default(true);
                $table->boolean('allow_partial_redemption')->default(true);
                $table->timestamps();
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE loyalty_programs ADD CONSTRAINT loyalty_programs_rounding_check CHECK (rounding_mode IN ('FLOOR', 'ROUND', 'CEIL'))");
                DB::statement("ALTER TABLE loyalty_programs ADD CONSTRAINT loyalty_programs_basis_check CHECK (calculation_basis IN ('SUBTOTAL_AFTER_DISCOUNT', 'NET_PAID_TOTAL'))");
                DB::statement('ALTER TABLE loyalty_programs ADD CONSTRAINT loyalty_programs_rates_check CHECK (points_per_usd >= 0 AND usd_per_point >= 0 AND minimum_order_to_earn >= 0 AND max_redemption_percent_of_order >= 0 AND max_redemption_percent_of_order <= 100)');
            }
        }

        if (! Schema::hasTable('loyalty_tiers')) {
            Schema::create('loyalty_tiers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('code', 40);
                $table->string('name', 80);
                $table->string('name_km', 80)->nullable();
                $table->decimal('min_lifetime_spent', 12, 2)->default(0);
                $table->unsignedInteger('min_lifetime_points')->default(0);
                $table->decimal('points_multiplier', 5, 2)->default(1.00);
                $table->decimal('discount_percent', 5, 2)->default(0);
                $table->boolean('free_delivery')->default(false);
                $table->unsignedInteger('priority')->default(1);
                $table->string('badge_color', 24)->nullable();
                $table->text('benefits_summary')->nullable();
                $table->text('benefits_summary_km')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['restaurant_id', 'code'], 'loyalty_tiers_rest_code_unique');
                $table->index(['restaurant_id', 'is_active', 'priority'], 'loyalty_tiers_rest_prio_idx');
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE loyalty_tiers ADD CONSTRAINT loyalty_tiers_vals_check CHECK (min_lifetime_spent >= 0 AND points_multiplier >= 1 AND discount_percent >= 0 AND discount_percent <= 100)');
            }
        }

        if (! Schema::hasTable('customer_loyalty_accounts')) {
            Schema::create('customer_loyalty_accounts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('loyalty_tier_id')->nullable()->constrained('loyalty_tiers')->nullOnDelete();
                $table->integer('points_balance')->default(0);
                $table->unsignedInteger('lifetime_points_earned')->default(0);
                $table->unsignedInteger('lifetime_points_redeemed')->default(0);
                $table->unsignedInteger('lifetime_points_expired')->default(0);
                $table->decimal('lifetime_qualifying_spent', 12, 2)->default(0);
                $table->unsignedInteger('qualifying_orders_count')->default(0);
                $table->timestamp('tier_evaluated_at')->nullable();
                $table->timestamp('last_activity_at')->nullable();
                $table->timestamps();

                $table->unique(['restaurant_id', 'user_id'], 'cust_loyalty_acct_unique');
                $table->index(['restaurant_id', 'points_balance'], 'cust_loyalty_acct_bal_idx');
            });
        }

        if (! Schema::hasTable('loyalty_rewards')) {
            Schema::create('loyalty_rewards', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('code', 60);
                $table->string('title', 140);
                $table->string('title_km', 140)->nullable();
                $table->text('description')->nullable();
                $table->text('description_km')->nullable();
                $table->string('reward_type', 30)->default('FIXED_DISCOUNT');
                $table->unsignedInteger('points_cost');
                $table->decimal('discount_value', 10, 2)->default(0);
                $table->decimal('max_discount_usd', 10, 2)->nullable();
                $table->foreignId('free_food_id')->nullable()->constrained('foods')->nullOnDelete();
                $table->decimal('minimum_order_amount', 10, 2)->default(0);
                $table->foreignId('min_loyalty_tier_id')->nullable()->constrained('loyalty_tiers')->nullOnDelete();
                $table->unsignedInteger('max_redemptions_total')->nullable();
                $table->unsignedInteger('max_redemptions_per_customer')->nullable();
                $table->unsignedInteger('redeemed_count')->default(0);
                $table->timestamp('valid_from')->nullable();
                $table->timestamp('valid_until')->nullable();
                $table->string('image_url', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['restaurant_id', 'code'], 'loyalty_rewards_rest_code_unique');
                $table->index(['restaurant_id', 'is_active'], 'loyalty_rewards_rest_active_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE loyalty_rewards ADD CONSTRAINT loyalty_rewards_type_check CHECK (reward_type IN ('FIXED_DISCOUNT', 'PERCENTAGE_DISCOUNT', 'FREE_ITEM', 'FREE_DELIVERY'))");
                DB::statement('ALTER TABLE loyalty_rewards ADD CONSTRAINT loyalty_rewards_cost_check CHECK (points_cost > 0 AND discount_value >= 0 AND minimum_order_amount >= 0)');
            }
        }

        // 6. Promotions Engine
        if (! Schema::hasTable('promotions')) {
            Schema::create('promotions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->string('code', 60)->nullable();
                $table->string('name', 150);
                $table->string('name_km', 150)->nullable();
                $table->text('description')->nullable();
                $table->text('description_km')->nullable();
                $table->string('type', 40);
                $table->string('target_scope', 30)->default('ALL_ITEMS');
                $table->string('discount_unit', 30)->default('PERCENTAGE');
                $table->decimal('discount_value', 10, 2)->default(0);
                $table->decimal('max_discount_usd', 10, 2)->nullable();
                $table->decimal('minimum_order_amount', 10, 2)->default(0);
                $table->unsignedInteger('buy_quantity')->nullable();
                $table->unsignedInteger('get_quantity')->nullable();
                $table->decimal('get_discount_percent', 5, 2)->default(100.00);
                $table->json('applicable_food_ids')->nullable();
                $table->json('applicable_category_ids')->nullable();
                $table->json('reward_food_ids')->nullable();
                $table->json('applicable_channels')->nullable();
                $table->json('applicable_fulfilments')->nullable();
                $table->foreignId('min_loyalty_tier_id')->nullable()->constrained('loyalty_tiers')->nullOnDelete();
                $table->boolean('requires_loyalty_member')->default(false);
                $table->boolean('new_customer_only')->default(false);
                $table->boolean('is_happy_hour')->default(false);
                $table->json('active_weekdays')->nullable();
                $table->string('happy_hour_start_time', 10)->nullable();
                $table->string('happy_hour_end_time', 10)->nullable();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->integer('priority')->default(10);
                $table->boolean('is_stackable')->default(false);
                $table->unsignedInteger('usage_limit')->nullable();
                $table->unsignedInteger('usage_limit_per_customer')->nullable();
                $table->unsignedInteger('usage_count')->default(0);
                $table->boolean('is_active')->default(true);
                $table->boolean('show_banner')->default(true);
                $table->string('banner_image_url', 255)->nullable();
                $table->timestamps();

                $table->index(['restaurant_id', 'is_active', 'type'], 'promotions_rest_active_type_idx');
                $table->unique(['restaurant_id', 'code'], 'promotions_rest_code_unique');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE promotions ADD CONSTRAINT promotions_scope_check CHECK (target_scope IN ('ALL_ITEMS', 'CATEGORIES', 'PRODUCTS', 'DELIVERY_FEE'))");
                DB::statement("ALTER TABLE promotions ADD CONSTRAINT promotions_unit_check CHECK (discount_unit IN ('PERCENTAGE', 'FIXED_USD', 'FREE_ITEM', 'FREE_DELIVERY'))");
                DB::statement('ALTER TABLE promotions ADD CONSTRAINT promotions_vals_check CHECK (discount_value >= 0 AND minimum_order_amount >= 0 AND get_discount_percent >= 0 AND get_discount_percent <= 100)');
            }
        }

        // 7. Loyalty Redemptions & Transactions (after orders/loyalty tables)
        if (! Schema::hasTable('loyalty_redemptions')) {
            Schema::create('loyalty_redemptions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('customer_loyalty_account_id')->constrained('customer_loyalty_accounts')->cascadeOnDelete();
                $table->foreignId('loyalty_reward_id')->constrained('loyalty_rewards')->cascadeOnDelete();
                $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->string('redemption_code', 40)->unique();
                $table->unsignedInteger('points_spent');
                $table->decimal('discount_amount_usd', 10, 2)->default(0);
                $table->string('status', 30)->default('RESERVED');
                $table->timestamp('reserved_at');
                $table->timestamp('applied_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['user_id', 'status'], 'loyalty_redemp_user_status_idx');
                $table->index('order_id', 'loyalty_redemp_order_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE loyalty_redemptions ADD CONSTRAINT loyalty_redemptions_status_check CHECK (status IN ('RESERVED', 'APPLIED', 'CANCELLED', 'EXPIRED'))");
            }
        }

        if (! Schema::hasTable('loyalty_transactions')) {
            Schema::create('loyalty_transactions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('customer_loyalty_account_id')->constrained('customer_loyalty_accounts')->cascadeOnDelete();
                $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->foreignId('loyalty_redemption_id')->nullable()->constrained('loyalty_redemptions')->nullOnDelete();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('type', 30);
                $table->integer('points');
                $table->integer('balance_after');
                $table->unsignedInteger('remaining_unexpired_points')->default(0);
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('expired_at')->nullable();
                $table->string('idempotency_key', 120)->nullable();
                $table->string('description', 255)->nullable();
                $table->json('metadata')->nullable();
                $table->timestamp('occurred_at');
                $table->timestamps();

                $table->unique(['restaurant_id', 'idempotency_key'], 'loyalty_tx_rest_idem_unique');
                $table->index(['customer_loyalty_account_id', 'occurred_at'], 'loyalty_tx_acct_time_idx');
                $table->index(['restaurant_id', 'type', 'expires_at'], 'loyalty_tx_expiry_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE loyalty_transactions ADD CONSTRAINT loyalty_tx_type_check CHECK (type IN ('EARNED', 'REDEEMED', 'EXPIRED', 'REVERSED', 'MANUAL_ADJUSTMENT', 'BONUS', 'REFUND_REVERSAL'))");
            }
        }

        // 8. Extend orders cleanly after referenced tables exist
        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'delivery_zone_id')) {
                $table->foreignId('delivery_zone_id')->nullable()->constrained('delivery_zones')->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'delivery_zone_name')) {
                $table->string('delivery_zone_name', 150)->nullable();
            }
            if (! Schema::hasColumn('orders', 'estimated_delivery_minutes')) {
                $table->unsignedInteger('estimated_delivery_minutes')->nullable();
            }
            if (! Schema::hasColumn('orders', 'promotion_id')) {
                $table->foreignId('promotion_id')->nullable()->constrained('promotions')->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'promotion_discount')) {
                $table->decimal('promotion_discount', 10, 2)->default(0);
            }
            if (! Schema::hasColumn('orders', 'loyalty_redemption_id')) {
                $table->foreignId('loyalty_redemption_id')->nullable()->constrained('loyalty_redemptions')->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'loyalty_discount')) {
                $table->decimal('loyalty_discount', 10, 2)->default(0);
            }
            if (! Schema::hasColumn('orders', 'tier_discount')) {
                $table->decimal('tier_discount', 10, 2)->default(0);
            }
            if (! Schema::hasColumn('orders', 'applied_discounts_breakdown')) {
                $table->json('applied_discounts_breakdown')->nullable();
            }
        });

        // 9. Promotion Usages
        if (! Schema::hasTable('promotion_usages')) {
            Schema::create('promotion_usages', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('promotion_id')->constrained('promotions')->cascadeOnDelete();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->decimal('discount_amount_usd', 10, 2)->default(0);
                $table->decimal('free_delivery_saved_usd', 10, 2)->default(0);
                $table->string('status', 30)->default('APPLIED');
                $table->timestamp('used_at');
                $table->timestamp('reversed_at')->nullable();
                $table->timestamps();

                $table->unique(['promotion_id', 'order_id'], 'promo_usage_unique');
                $table->index(['promotion_id', 'user_id', 'status'], 'promo_usage_user_idx');
            });
        }

        // 10. Deliveries, Assignments, History, Locations, Proofs, COD
        if (! Schema::hasTable('deliveries')) {
            Schema::create('deliveries', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
                $table->foreignId('delivery_zone_id')->nullable()->constrained('delivery_zones')->nullOnDelete();
                $table->foreignId('driver_profile_id')->nullable()->constrained('driver_profiles')->nullOnDelete();
                $table->foreignId('driver_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('tracking_code', 40)->unique();
                $table->string('status', 40)->default('PENDING_ASSIGNMENT');
                $table->decimal('delivery_fee', 10, 2)->default(0);
                $table->unsignedInteger('estimated_minutes')->nullable();
                $table->timestamp('estimated_delivery_at')->nullable();
                $table->string('customer_name', 120)->nullable();
                $table->string('customer_phone', 40)->nullable();
                $table->json('delivery_address')->nullable();
                $table->text('delivery_notes')->nullable();
                $table->timestamp('assigned_at')->nullable();
                $table->timestamp('driver_accepted_at')->nullable();
                $table->timestamp('ready_for_pickup_at')->nullable();
                $table->timestamp('picked_up_at')->nullable();
                $table->timestamp('on_the_way_at')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamp('failed_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->string('failure_reason', 255)->nullable();
                $table->unsignedTinyInteger('customer_rating')->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['restaurant_id', 'status', 'created_at'], 'deliveries_rest_status_idx');
                $table->index(['driver_user_id', 'status'], 'deliveries_driver_status_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_status_check CHECK (status IN ('PENDING_ASSIGNMENT','ASSIGNED','DRIVER_ACCEPTED','PREPARING_FOR_PICKUP','READY_FOR_PICKUP','PICKED_UP','ON_THE_WAY','DELIVERED','ASSIGNMENT_FAILED','DRIVER_REJECTED','DELIVERY_FAILED','CUSTOMER_UNAVAILABLE','DELIVERY_CANCELLED','RETURNED_TO_RESTAURANT'))");
            }
        }

        if (! Schema::hasTable('delivery_assignments')) {
            Schema::create('delivery_assignments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('delivery_id')->constrained('deliveries')->cascadeOnDelete();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('driver_profile_id')->constrained('driver_profiles')->cascadeOnDelete();
                $table->foreignId('driver_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('assignment_mode', 20)->default('MANUAL');
                $table->string('status', 30)->default('OFFERED');
                $table->timestamp('assigned_at');
                $table->timestamp('responded_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->string('rejection_reason', 255)->nullable();
                $table->string('reassigned_reason', 255)->nullable();
                $table->boolean('is_current')->default(true);
                $table->timestamps();

                $table->index(['delivery_id', 'is_current'], 'deliv_assign_current_idx');
                $table->index(['driver_user_id', 'status'], 'deliv_assign_driver_idx');
            });
        }

        if (! Schema::hasTable('delivery_status_histories')) {
            Schema::create('delivery_status_histories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('delivery_id')->constrained('deliveries')->cascadeOnDelete();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('actor_role', 40)->nullable();
                $table->string('from_status', 40)->nullable();
                $table->string('to_status', 40);
                $table->string('note', 255)->nullable();
                $table->json('metadata')->nullable();
                $table->timestamp('occurred_at');
                $table->timestamps();

                $table->index(['delivery_id', 'occurred_at'], 'deliv_hist_time_idx');
            });
        }

        if (! Schema::hasTable('delivery_driver_locations')) {
            Schema::create('delivery_driver_locations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('delivery_id')->constrained('deliveries')->cascadeOnDelete();
                $table->foreignId('driver_profile_id')->constrained('driver_profiles')->cascadeOnDelete();
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->decimal('accuracy_meters', 8, 2)->nullable();
                $table->decimal('heading', 6, 2)->nullable();
                $table->decimal('speed_kmh', 6, 2)->nullable();
                $table->timestamp('recorded_at');
                $table->timestamps();

                $table->index(['delivery_id', 'recorded_at'], 'deliv_loc_time_idx');
            });
        }

        if (! Schema::hasTable('delivery_proofs')) {
            Schema::create('delivery_proofs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('delivery_id')->constrained('deliveries')->cascadeOnDelete();
                $table->foreignId('driver_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('proof_type', 30)->default('PHOTO');
                $table->string('photo_path', 255)->nullable();
                $table->string('recipient_name', 120)->nullable();
                $table->string('signature_note', 255)->nullable();
                $table->boolean('pin_verified')->default(false);
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->timestamp('captured_at');
                $table->timestamps();

                $table->index('delivery_id', 'deliv_proofs_delivery_idx');
            });
        }

        if (! Schema::hasTable('delivery_cod_collections')) {
            Schema::create('delivery_cod_collections', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('delivery_id')->unique()->constrained('deliveries')->cascadeOnDelete();
                $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('driver_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('order_payment_id')->nullable()->constrained('order_payments')->nullOnDelete();
                $table->foreignId('cash_shift_id')->nullable()->constrained('cash_shifts')->nullOnDelete();
                $table->decimal('expected_amount', 10, 2)->default(0);
                $table->decimal('collected_amount', 10, 2)->default(0);
                $table->decimal('discrepancy_amount', 10, 2)->default(0);
                $table->string('status', 30)->default('PENDING');
                $table->timestamp('collected_at')->nullable();
                $table->timestamp('settled_at')->nullable();
                $table->foreignId('settled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['restaurant_id', 'status'], 'deliv_cod_rest_status_idx');
            });

            if ($isPgsql) {
                DB::statement("ALTER TABLE delivery_cod_collections ADD CONSTRAINT delivery_cod_status_check CHECK (status IN ('PENDING', 'COLLECTED', 'SETTLED', 'DISCREPANCY', 'CANCELLED', 'NOT_APPLICABLE'))");
                DB::statement('ALTER TABLE delivery_cod_collections ADD CONSTRAINT delivery_cod_amounts_check CHECK (expected_amount >= 0 AND collected_amount >= 0)');
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_cod_collections');
        Schema::dropIfExists('delivery_proofs');
        Schema::dropIfExists('delivery_driver_locations');
        Schema::dropIfExists('delivery_status_histories');
        Schema::dropIfExists('delivery_assignments');
        Schema::dropIfExists('deliveries');
        Schema::dropIfExists('promotion_usages');

        Schema::table('orders', function (Blueprint $table): void {
            if (Schema::hasColumn('orders', 'delivery_zone_id')) {
                $table->dropConstrainedForeignId('delivery_zone_id');
            }
            if (Schema::hasColumn('orders', 'promotion_id')) {
                $table->dropConstrainedForeignId('promotion_id');
            }
            if (Schema::hasColumn('orders', 'loyalty_redemption_id')) {
                $table->dropConstrainedForeignId('loyalty_redemption_id');
            }
            foreach ([
                'delivery_zone_name',
                'estimated_delivery_minutes',
                'promotion_discount',
                'loyalty_discount',
                'tier_discount',
                'applied_discounts_breakdown',
            ] as $col) {
                if (Schema::hasColumn('orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('loyalty_transactions');
        Schema::dropIfExists('loyalty_redemptions');
        Schema::dropIfExists('promotions');
        Schema::dropIfExists('loyalty_rewards');
        Schema::dropIfExists('customer_loyalty_accounts');
        Schema::dropIfExists('loyalty_tiers');
        Schema::dropIfExists('loyalty_programs');
        Schema::dropIfExists('driver_profiles');
        Schema::dropIfExists('delivery_zones');

        Schema::table('foods', function (Blueprint $table): void {
            foreach ([
                'combo_description',
                'combo_start_at',
                'combo_end_at',
                'combo_active_days',
                'combo_start_time',
                'combo_end_time',
            ] as $col) {
                if (Schema::hasColumn('foods', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('restaurants', function (Blueprint $table): void {
            foreach ([
                'auto_assign_driver',
                'delivery_max_active_per_driver',
                'default_delivery_eta_minutes',
                'loyalty_enabled',
                'promotions_allow_stacking',
                'driver_share_location_live',
            ] as $col) {
                if (Schema::hasColumn('restaurants', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
