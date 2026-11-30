<?php

namespace App\Http\Requests\Catalog;

use App\Enums\Catalog\RestaurantKind;
use Illuminate\Foundation\Http\FormRequest;

class ListRestaurantsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1'],
            'kind' => ['nullable', 'string'],
            'q' => ['nullable', 'string', 'max:255'],
            'tag' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function page(): int
    {
        return max((int) $this->input('page', 1), 1);
    }

    public function perPage(): int
    {
        $perPage = (int) $this->input('per_page', 24);

        return min(max($perPage, 1), 60);
    }

    public function restaurantKind(): ?RestaurantKind
    {
        $kind = $this->input('kind');

        return is_string($kind) ? RestaurantKind::tryFrom($kind) : null;
    }
}
