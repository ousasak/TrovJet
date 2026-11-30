<?php

namespace App\Http\Requests\Admin;

use App\Enums\Auth\UserRole;
use App\Enums\Catalog\RestaurantKind;
use App\Enums\Order\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateShopSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $dayKeys = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'kind' => ['nullable', 'string', Rule::enum(RestaurantKind::class)],
            'description' => ['nullable', 'string', 'max:1000'],
            'emoji' => ['nullable', 'string', 'max:16'],
            'tint_from' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'tint_to' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo_url' => ['nullable', 'string', 'max:500'],
            'cover_image_url' => ['nullable', 'string', 'max:500'],
            'favicon_url' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'opening_hours' => ['nullable', 'string', 'max:120'],
            'opening_time' => ['nullable', 'date_format:H:i'],
            'closing_time' => ['nullable', 'date_format:H:i'],
            'business_days' => ['nullable', 'array'],
            'business_days.*' => ['string', Rule::in($dayKeys)],
            'is_open' => ['sometimes', 'boolean'],
            'temporarily_closed' => ['sometimes', 'boolean'],
            'enforce_opening_hours' => ['sometimes', 'boolean'],
            'delivery_enabled' => ['sometimes', 'boolean'],
            'pickup_enabled' => ['sometimes', 'boolean'],
            'pos_enabled' => ['sometimes', 'boolean'],
            'delivery_minutes' => ['nullable', 'integer', 'min:1', 'max:180'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'free_delivery_threshold' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'minimum_order' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'service_fee' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'pickup_discount_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'accepts_vouchers' => ['sometimes', 'boolean'],
            'free_delivery_first_order' => ['sometimes', 'boolean'],
            'promotion' => ['nullable', 'string', 'max:160'],
            'payment_methods' => ['nullable', 'array', 'min:1'],
            'payment_methods.*' => ['string', Rule::enum(PaymentMethod::class)],
            'social_links' => ['nullable', 'array'],
            'social_links.facebook' => ['nullable', 'string', 'max:255'],
            'social_links.telegram' => ['nullable', 'string', 'max:255'],
            'social_links.instagram' => ['nullable', 'string', 'max:255'],
            'social_links.tiktok' => ['nullable', 'string', 'max:255'],
            'social_links.mapUrl' => ['nullable', 'string', 'max:500'],
            'exchange_rate' => ['nullable', 'numeric', 'min:100', 'max:50000'],
        ];
    }
}
