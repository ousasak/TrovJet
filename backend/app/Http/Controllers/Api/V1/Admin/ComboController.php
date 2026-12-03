<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auth\User;
use App\Models\Catalog\Food;
use App\Services\Promotion\ComboService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ComboController extends Controller
{
    public function index(Request $request, ComboService $combos): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $list = $combos->listCombos($actor, $request->query('restaurant_slug'));

        $rows = $list->map(static function (Food $combo) use ($combos): array {
            $cost = $combos->calculateComboCostSummary($combo);

            return [
                'id' => $combo->id,
                'slug' => $combo->slug,
                'sku' => $combo->sku,
                'restaurantId' => $combo->restaurant_id,
                'restaurantName' => $combo->restaurant?->name,
                'menuCategoryId' => $combo->menu_category_id,
                'categoryName' => $combo->menuCategory?->name,
                'name' => $combo->name,
                'description' => $combo->description,
                'comboDescription' => $combo->combo_description,
                'price' => (float) $combo->price,
                'discountPrice' => $combo->discount_price,
                'emoji' => $combo->emoji,
                'imageUrl' => $combo->image_url,
                'available' => (bool) $combo->available,
                'popular' => (bool) $combo->popular,
                'comboStartAt' => $combo->combo_start_at?->toIso8601String(),
                'comboEndAt' => $combo->combo_end_at?->toIso8601String(),
                'comboActiveDays' => $combo->combo_active_days ?? [],
                'comboStartTime' => $combo->combo_start_time,
                'comboEndTime' => $combo->combo_end_time,
                'estimatedBomCost' => $cost['totalCost'] ?? null,
                'foodCostPercent' => $cost['foodCostPercent'] ?? null,
                'components' => $combo->comboItems->map(static fn ($c): array => [
                    'id' => $c->id,
                    'componentFoodId' => $c->component_food_id,
                    'componentFoodSlug' => $c->componentFood?->slug,
                    'componentFoodName' => $c->componentFood?->name,
                    'componentUnitPrice' => (float) ($c->componentFood?->price ?? 0),
                    'componentOptionChoiceId' => $c->component_option_choice_id,
                    'quantity' => (float) $c->quantity,
                ])->values()->all(),
            ];
        })->values()->all();

        return ApiResponse::success(data: $rows, message: 'Combo meals loaded');
    }

    public function store(Request $request, ComboService $combos): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validate([
            'restaurant_slug' => ['nullable', 'string', 'max:255'],
            'menu_category_id' => ['nullable', 'integer', 'min:1'],
            'sku' => ['nullable', 'string', 'max:48'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'combo_description' => ['nullable', 'string', 'max:1000'],
            'price' => ['required', 'numeric', 'min:0.01'],
            'discount_price' => ['nullable', 'numeric', 'min:0'],
            'emoji' => ['nullable', 'string', 'max:16'],
            'image_url' => ['nullable', 'string', 'max:500'],
            'popular' => ['nullable', 'boolean'],
            'available' => ['nullable', 'boolean'],
            'combo_start_at' => ['nullable', 'date'],
            'combo_end_at' => ['nullable', 'date'],
            'combo_active_days' => ['nullable', 'array'],
            'combo_start_time' => ['nullable', 'string', 'max:10'],
            'combo_end_time' => ['nullable', 'string', 'max:10'],
            'prep_minutes' => ['nullable', 'integer', 'min:1', 'max:180'],
            'components' => ['required', 'array', 'min:1'],
            'components.*.component_food_id' => ['required', 'integer', 'min:1'],
            'components.*.component_option_choice_id' => ['nullable', 'integer', 'min:1'],
            'components.*.quantity' => ['required', 'numeric', 'min:0.1'],
        ]);

        $combo = $combos->createCombo($actor, $validated);

        return ApiResponse::success(data: $combo, message: 'Combo meal created', status: 201);
    }

    public function update(Request $request, string $foodIdentifier, ComboService $combos): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $food = ctype_digit($foodIdentifier)
            ? Food::query()->findOrFail((int) $foodIdentifier)
            : Food::query()->where('slug', $foodIdentifier)->firstOrFail();

        $validated = $request->validate([
            'menu_category_id' => ['nullable', 'integer', 'min:1'],
            'sku' => ['nullable', 'string', 'max:48'],
            'name' => ['sometimes', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'combo_description' => ['nullable', 'string', 'max:1000'],
            'price' => ['sometimes', 'numeric', 'min:0.01'],
            'discount_price' => ['nullable', 'numeric', 'min:0'],
            'emoji' => ['nullable', 'string', 'max:16'],
            'image_url' => ['nullable', 'string', 'max:500'],
            'popular' => ['nullable', 'boolean'],
            'available' => ['nullable', 'boolean'],
            'combo_start_at' => ['nullable', 'date'],
            'combo_end_at' => ['nullable', 'date'],
            'combo_active_days' => ['nullable', 'array'],
            'combo_start_time' => ['nullable', 'string', 'max:10'],
            'combo_end_time' => ['nullable', 'string', 'max:10'],
            'prep_minutes' => ['nullable', 'integer', 'min:1', 'max:180'],
            'components' => ['sometimes', 'array', 'min:1'],
            'components.*.component_food_id' => ['required_with:components', 'integer', 'min:1'],
            'components.*.component_option_choice_id' => ['nullable', 'integer', 'min:1'],
            'components.*.quantity' => ['required_with:components', 'numeric', 'min:0.1'],
        ]);

        $updated = $combos->updateCombo($actor, $food, $validated);

        return ApiResponse::success(data: $updated, message: 'Combo meal updated');
    }
}
