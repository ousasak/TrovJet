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
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:32'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'mark_paid' => ['nullable', 'boolean'],
            'complete_immediately' => ['nullable', 'boolean'],
            'special_instructions' => ['nullable', 'string', 'max:300'],
            'address' => ['nullable', 'array'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.food_id' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.selections' => ['nullable', 'array'],
            'items.*.selections.*.group_id' => ['required_with:items.*.selections', 'string'],
            'items.*.selections.*.choice_id' => ['required_with:items.*.selections', 'string'],
            'items.*.addon_ids' => ['nullable', 'array'],
            'items.*.addon_ids.*' => ['string'],
            'items.*.note' => ['nullable', 'string', 'max:250'],
        ];
    }
}
