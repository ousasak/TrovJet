# Database Schema

## Auth & Customer Tables
- `users` (`id`, `name`, `email`, `phone`, `role`, `password`, timestamps)
- `customer_addresses` (`user_id`, `label`, `recipient_name`, `phone`, `province`, `city`, `district`, `commune`, `street`, `house_number`, `is_default`)
- `personal_access_tokens` (Sanctum bearer tokens)
- `password_reset_tokens`, `sessions`, `cache`, `jobs`

## Catalog Tables
- `cities` (`name`, `position`, `active`)
- `categories` (`slug`, `name`, `name_km`, `emoji`, `kind` in `cuisine|shop_type`, `position`)
- `restaurants` (`slug`, `name`, `kind`, `status`, `city_id`, `owner_id`, pricing/delivery metadata, `logo_url`)
- `restaurant_categories` (pivot `restaurant_id` <-> `category_id`)
- `menu_categories` (`restaurant_id`, `name`, `position`)
- `foods` (`restaurant_id`, `menu_category_id`, `slug`, `name`, `price`, `discount_price`, `image_url`, `popular`, `available`, `prep_minutes`, `position`)
- `food_option_groups` (`food_id`, `key`, `name`, `required`, `position`)
- `food_option_choices` (`food_option_group_id`, `key`, `name`, `price_delta`, `position`)
- `food_addons` (`food_id`, `key`, `name`, `price`, `position`)
- `deals` (`key`, `title`, `subtitle`, `restaurant_id`, `section`, `tint_from`, `tint_to`, `emoji`, `active`, `position`)
- `coupons` (`code`, `description`, `discount_type`, `value`, `minimum_order`, `maximum_discount`, `usage_limit`, `used_count`, `starts_at`, `ends_at`, `active`)
- `exchange_rates` (`base_currency`, `quote_currency`, `rate`, `effective_from`, `active`)

## Selling & Order Tables
- `orders` (`order_number`, `restaurant_id`, `user_id`, `coupon_id`, `channel`, `fulfilment`, `payment_method`, `payment_status`, `status`, `subtotal`, `discount`, `delivery_fee`, `service_fee`, `total`, `delivery_address`, `placed_at`)
- `order_items` (`order_id`, `food_id`, `food_slug`, `food_name`, `unit_price`, `quantity`, `line_total`, `selections`, `addons`, `note`)
- `order_status_histories` (`order_id`, `status`, `changed_by_user_id`, `note`, `occurred_at`)

---

## Phase 4 Tables (`2026_12_01_200000_phase4_inventory_recipes_purchasing_expenses.php`)

- **Extensions**: `restaurants` (+`allow_negative_stock`, `block_order_on_insufficient_stock`, `auto_deduct_on_order`, `stock_deduction_event`, `tax_rate_percent`), `foods` (+`is_combo`).
- **Units & Categories**: `measurement_units`, `unit_conversions`, `ingredient_categories`, `inventory_locations`.
- **Ingredients & Ledger**: `ingredients`, `ingredient_conversions`, `ingredient_cost_histories`, `inventory_balances`, `inventory_batches`, `inventory_transactions`, `inventory_reservations`.
- **Suppliers & Purchasing**: `suppliers`, `supplier_ingredients`, `purchase_orders`, `purchase_order_items`, `goods_receipts`, `goods_receipt_items`.
- **Recipes & COGS Snapshots**: `recipes`, `recipe_items`, `recipe_versions`, `recipe_modifiers`, `food_combo_items`, `order_item_cost_snapshots`.
- **Inventory Operations**: `inventory_wastes`, `inventory_adjustments`, `stock_counts`, `stock_count_items`, `stock_transfers`, `stock_transfer_items`.
- **Operating Expenses**: `expense_categories`, `expenses`.

---

## Phase 5 Tables (`2026_12_02_100000_phase5_delivery_loyalty_promotions_analytics.php`)

- **Extensions**: `restaurants`, `foods`, and `orders` extended with delivery zone/ETA, loyalty & promotion configuration flags, and discount breakdown snapshots.
- **Delivery & Driver Operations**: `delivery_zones`, `driver_profiles`, `deliveries`, `delivery_assignments`, `delivery_status_histories`, `delivery_driver_locations`, `delivery_proofs`, `delivery_cod_collections`.
- **Loyalty & Rewards**: `loyalty_programs`, `loyalty_tiers`, `customer_loyalty_accounts`, `loyalty_rewards`, `loyalty_redemptions`, `loyalty_transactions`.
- **Promotions & Campaign Tracking**: `promotions`, `promotion_usages`.
