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
