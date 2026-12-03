<?php

namespace App\Http\Requests\Customer;

use App\Enums\Order\FulfilmentType;
use App\Enums\Order\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'fulfilment' => ['nullable', 'string', Rule::enum(FulfilmentType::class)],
            'payment_method' => ['nullable', 'string', Rule::enum(PaymentMethod::class)],
            'coupon_code' => ['nullable', 'string', 'max:64'],
            'loyalty_redemption_id' => ['nullable', 'integer', 'min:1'],
            'customer_user_id' => ['nullable', 'integer', 'min:1'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:32'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'cash_shift_id' => ['nullable', 'integer', 'min:1'],
            'dining_session_id' => ['nullable', 'integer', 'min:1'],
            'dining_table_id' => ['nullable', 'integer', 'min:1'],
            'guest_count' => ['nullable', 'integer', 'min:1', 'max:100'],
            'waiter_user_id' => ['nullable', 'integer', 'min:1'],
            'mark_paid' => ['nullable', 'boolean'],
            'complete_immediately' => ['nullable', 'boolean'],
            'stock_override' => ['nullable', 'boolean'],
            'stock_override_reason' => ['nullable', 'string', 'max:255'],
            'special_instructions' => ['nullable', 'string', 'max:300'],
            'address_id' => ['nullable', 'integer', 'min:1'],
            'address' => [
                'nullable',
                'array',
                Rule::requiredIf(fn (): bool => $this->input('fulfilment') === FulfilmentType::Delivery->value
                    && ! $this->filled('address_id')
                    && ! $this->is('*/orders/preview')),
            ],
            'address.recipientName' => ['nullable', 'string', 'max:120'],
            'address.phone' => ['nullable', 'string', 'max:32'],
            'address.province' => ['nullable', 'string', 'max:100'],
            'address.city' => ['nullable', 'string', 'max:100'],
            'address.district' => ['nullable', 'string', 'max:100'],
            'address.commune' => ['nullable', 'string', 'max:100'],
            'address.street' => ['required_with:address', 'string', 'min:1', 'max:180'],
            'address.houseNumber' => ['nullable', 'string', 'max:60'],
            'address.additionalInfo' => ['nullable', 'string', 'max:255'],
            'address.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'address.longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.food_id' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.selections' => ['nullable', 'array'],
            'items.*.selections.*.group_id' => ['required_with:items.*.selections', 'string', 'max:64'],
            'items.*.selections.*.choice_id' => ['required_with:items.*.selections', 'string', 'max:64'],
            'items.*.addon_ids' => ['nullable', 'array'],
            'items.*.addon_ids.*' => ['string', 'max:64'],
            'items.*.note' => ['nullable', 'string', 'max:250'],
        ];
    }
}
