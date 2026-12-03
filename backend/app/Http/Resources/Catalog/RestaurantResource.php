<?php

namespace App\Http\Resources\Catalog;

use App\Enums\Catalog\RestaurantKind;
use App\Enums\Catalog\RestaurantStatus;
use App\Models\Catalog\ExchangeRate;
use App\Models\Catalog\Restaurant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Restaurant
 */
class RestaurantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $rate = ExchangeRate::current();

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'kind' => $this->kind instanceof RestaurantKind ? $this->kind->value : (string) $this->kind,
            'status' => $this->status instanceof RestaurantStatus ? $this->status->value : (string) $this->status,
            'isPrimary' => (bool) $this->is_primary,
            'tags' => $this->categories->sortBy('position')->pluck('slug')->values()->all(),
            'emoji' => $this->emoji,
            'tint' => [$this->tint_from ?: '#00008B', $this->tint_to ?: '#3B5BDB'],
            'imageUrl' => $this->resolveCoverImageUrl(),
            'logoUrl' => $this->logo_url,
            'coverImageUrl' => $this->cover_image_url,
            'faviconUrl' => $this->favicon_url,
            'rating' => (float) $this->rating,
            'reviewCount' => (int) $this->review_count,
            'deliveryMinutes' => (int) $this->delivery_minutes,
            'deliveryFee' => (float) $this->delivery_fee,
            'freeDeliveryThreshold' => $this->free_delivery_threshold !== null ? (float) $this->free_delivery_threshold : null,
            'minimumOrder' => (float) $this->minimum_order,
            'serviceFee' => (float) ($this->service_fee ?? 0.25),
            'priceLevel' => (int) $this->price_level,
            'distanceKm' => $this->distance_km !== null ? (float) $this->distance_km : 0,
            'isOpen' => (bool) $this->is_open,
            'currentlyOpen' => $this->isCurrentlyOpen(),
            'temporarilyClosed' => (bool) $this->temporarily_closed,
            'enforceOpeningHours' => (bool) $this->enforce_opening_hours,
            'deliveryEnabled' => (bool) $this->delivery_enabled,
            'pickupEnabled' => (bool) $this->pickup_enabled,
            'posEnabled' => (bool) $this->pos_enabled,
            'dineInEnabled' => (bool) ($this->dine_in_enabled ?? true),
            'autoAssignDriver' => (bool) ($this->auto_assign_driver ?? false),
            'deliveryMaxActivePerDriver' => (int) ($this->delivery_max_active_per_driver ?? 3),
            'defaultDeliveryEtaMinutes' => (int) ($this->default_delivery_eta_minutes ?? 35),
            'loyaltyEnabled' => (bool) ($this->loyalty_enabled ?? true),
            'promotionsAllowStacking' => (bool) ($this->promotions_allow_stacking ?? true),
            'driverShareLocationLive' => (bool) ($this->driver_share_location_live ?? true),
            'allowNegativeStock' => (bool) ($this->allow_negative_stock ?? false),
            'blockOrderOnInsufficientStock' => (bool) ($this->block_order_on_insufficient_stock ?? true),
            'autoDeductOnOrder' => (bool) ($this->auto_deduct_on_order ?? true),
            'stockDeductionEvent' => (string) ($this->stock_deduction_event ?? 'PREPARING'),
            'taxRatePercent' => (float) ($this->tax_rate_percent ?? 0),
            'acceptsVouchers' => (bool) $this->accepts_vouchers,
            'freeDeliveryFirstOrder' => (bool) $this->free_delivery_first_order,
            'promotion' => $this->promotion,
            'pickupDiscountPercent' => $this->pickup_discount_percent !== null ? (int) $this->pickup_discount_percent : null,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'city' => $this->city?->name,
            'cityId' => $this->city_id,
            'description' => $this->description,
            'openingHours' => $this->opening_hours,
            'openingTime' => $this->opening_time,
            'closingTime' => $this->closing_time,
            'businessDays' => is_array($this->business_days) ? $this->business_days : ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'],
            'paymentMethods' => $this->enabledPaymentMethods(),
            'socialLinks' => is_array($this->social_links) ? $this->social_links : [],
            'exchangeRate' => $rate !== null ? (float) $rate->rate : (float) config('trovjet.khr_per_usd', 4100),
            'foodsCount' => $this->foods_count ?? ($this->relationLoaded('foods') ? $this->foods->count() : 0),
        ];
    }
}
