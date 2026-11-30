<?php

namespace App\Http\Requests\Admin;

use App\Enums\Auth\UserRole;
use App\Enums\Catalog\CouponDiscountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCouponRequest extends FormRequest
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
        $couponParam = $this->route('coupon');
        $couponId = is_object($couponParam) ? $couponParam->id : $couponParam;

        $discountType = (string) $this->input('discount_type', '');
        $valueRules = ['required', 'numeric', 'min:0'];
        if ($discountType === CouponDiscountType::Percent->value) {
            $valueRules[] = 'max:100';
        }

        return [
            'code' => [
                'required',
                'string',
                'min:2',
                'max:40',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('coupons', 'code')->ignore($couponId),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'discount_type' => ['required', 'string', Rule::enum(CouponDiscountType::class)],
            'value' => $valueRules,
            'minimum_order' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'maximum_discount' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'usage_limit_per_user' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge([
                'code' => strtoupper(trim((string) $this->input('code'))),
            ]);
        }
    }
}
