<?php

namespace App\Http\Requests\Admin;

use App\Enums\Auth\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class SaveFoodRequest extends FormRequest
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
        return [
            'menu_category_id' => ['required', 'integer', 'exists:menu_categories,id'],
            'kitchen_station_id' => ['nullable', 'integer', 'exists:kitchen_stations,id'],
            'name' => ['required', 'string', 'min:2', 'max:140'],
            'sku' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => ['required', 'numeric', 'min:0', 'max:10000'],
            'discount_price' => ['nullable', 'numeric', 'min:0', 'lt:price'],
            'emoji' => ['nullable', 'string', 'max:16'],
            'image_url' => ['nullable', 'string', 'max:500'],
            'popular' => ['sometimes', 'boolean'],
            'available' => ['sometimes', 'boolean'],
            'is_combo' => ['sometimes', 'boolean'],
            'prep_minutes' => ['nullable', 'integer', 'min:1', 'max:180'],
            'position' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'option_groups' => ['nullable', 'array'],
            'option_groups.*.key' => ['nullable', 'string', 'max:64'],
            'option_groups.*.name' => ['required_with:option_groups', 'string', 'max:80'],
            'option_groups.*.required' => ['sometimes', 'boolean'],
            'option_groups.*.choices' => ['required_with:option_groups', 'array', 'min:1'],
            'option_groups.*.choices.*.key' => ['nullable', 'string', 'max:64'],
            'option_groups.*.choices.*.name' => ['required', 'string', 'max:80'],
            'option_groups.*.choices.*.price_delta' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'addons' => ['nullable', 'array'],
            'addons.*.key' => ['nullable', 'string', 'max:64'],
            'addons.*.name' => ['required_with:addons', 'string', 'max:80'],
            'addons.*.price' => ['required_with:addons', 'numeric', 'min:0', 'max:500'],
        ];
    }
}
