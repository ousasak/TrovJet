<?php

namespace App\Http\Resources\Catalog;

use App\Enums\Catalog\CouponDiscountType;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\Food;
use App\Models\Catalog\Restaurant;
use Illuminate\Http\Request;

/**
 * @mixin Restaurant
 */
class RestaurantDetailResource extends RestaurantResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $foods = $this->foods->sortBy([['position', 'asc'], ['id', 'asc']])->values();
        $now = now();
        $coupons = Coupon::query()
            ->active()
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'))
            ->orderBy('id')
            ->get()
            ->map(static fn (Coupon $coupon): array => [
                'code' => $coupon->code,
                'description' => $coupon->description,
                'discountType' => $coupon->discount_type instanceof CouponDiscountType
                    ? $coupon->discount_type->value
                    : (string) $coupon->discount_type,
                'value' => (float) $coupon->value,
                'minimumOrder' => (float) $coupon->minimum_order,
                'maximumDiscount' => $coupon->maximum_discount !== null ? (float) $coupon->maximum_discount : null,
            ])
            ->values()
            ->all();

        return array_merge(parent::toArray($request), [
            'foods' => FoodResource::collection($foods)->resolve($request),
            'menuCategories' => $foods
                ->map(static fn (Food $food): string => $food->menuCategory->name)
                ->unique()
                ->values()
                ->all(),
            'categories' => $this->relationLoaded('menuCategories')
                ? MenuCategoryResource::collection($this->menuCategories)->resolve($request)
                : [],
            'coupons' => $coupons,
        ]);
    }
}
