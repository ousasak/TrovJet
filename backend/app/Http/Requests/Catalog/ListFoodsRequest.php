<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

class ListFoodsRequest extends FormRequest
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
            'popular' => ['nullable'],
            'available' => ['nullable'],
            'only_available' => ['nullable'],
            'include_unavailable' => ['nullable'],
            'menu_category_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'category' => ['nullable', 'string', 'max:255'],
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'q' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function page(): int
    {
        return max((int) $this->input('page', 1), 1);
    }

    public function perPage(): int
    {
        $perPage = (int) $this->input('per_page', 24);

        return min(max($perPage, 1), 100);
    }

    public function popularOnly(): bool
    {
        return filter_var($this->input('popular', false), FILTER_VALIDATE_BOOLEAN);
    }

    public function availableFilter(): ?bool
    {
        if (filter_var($this->input('include_unavailable', false), FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        $raw = $this->has('available') ? $this->input('available') : $this->input('only_available');
        if ($raw === '' || $raw === null) {
            return true;
        }

        if (is_string($raw) && strtolower(trim($raw)) === 'all') {
            return null;
        }

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }

    public function menuCategoryId(): ?int
    {
        $value = $this->input('menu_category_id') ?? $this->input('category_id');

        return is_numeric($value) ? (int) $value : null;
    }

    public function categoryName(): ?string
    {
        $value = trim((string) $this->input('category', ''));

        return $value === '' ? null : $value;
    }
}
