<?php

namespace App\Http\Resources\Catalog;

use App\Enums\Catalog\CouponDiscountType;
use App\Models\Catalog\Coupon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Coupon
 */
class CouponResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'description' => $this->description,
            'discountType' => $this->discount_type instanceof CouponDiscountType
                ? $this->discount_type->value
                : (string) $this->discount_type,
            'value' => (float) $this->value,
            'minimumOrder' => (float) $this->minimum_order,
            'maximumDiscount' => $this->maximum_discount !== null ? (float) $this->maximum_discount : null,
            'usageLimit' => $this->usage_limit !== null ? (int) $this->usage_limit : null,
            'usageLimitPerUser' => $this->usage_limit_per_user !== null ? (int) $this->usage_limit_per_user : null,
            'usedCount' => (int) $this->used_count,
            'active' => (bool) $this->active,
            'startsAt' => $this->starts_at?->toIso8601String(),
            'endsAt' => $this->ends_at?->toIso8601String(),
        ];
    }
}
