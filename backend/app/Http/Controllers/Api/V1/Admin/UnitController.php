<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Inventory\UnitDimension;
use App\Http\Controllers\Controller;
use App\Http\Resources\Inventory\IngredientConversionResource;
use App\Http\Resources\Inventory\MeasurementUnitResource;
use App\Http\Resources\Inventory\UnitConversionResource;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\IngredientConversion;
use App\Models\Inventory\MeasurementUnit;
use App\Services\Inventory\UnitConversionService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UnitController extends Controller
{
    public function __construct(
        private readonly UnitConversionService $units,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $items = $this->units->listUnits(
            $request->user(),
            $request->only(['restaurant_slug', 'dimension', 'active_only'])
        );

        return ApiResponse::success(
            data: MeasurementUnitResource::collection($items)->resolve($request),
            message: 'Measurement units retrieved'
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_slug' => ['sometimes', 'nullable', 'string'],
            'code' => ['sometimes', 'nullable', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:100'],
            'name_km' => ['sometimes', 'nullable', 'string', 'max:100'],
            'dimension' => ['required', Rule::in(array_map(static fn (UnitDimension $d): string => $d->value, UnitDimension::cases()))],
            'symbol' => ['sometimes', 'nullable', 'string', 'max:24'],
            'decimal_places' => ['sometimes', 'integer', 'min:0', 'max:6'],
            'is_base' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $unit = $this->units->createUnit($request->user(), $validated);

        return ApiResponse::success(
            data: (new MeasurementUnitResource($unit))->resolve($request),
            message: 'Measurement unit created',
            status: 201
        );
    }

    public function update(Request $request, MeasurementUnit $unit): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'name_km' => ['sometimes', 'nullable', 'string', 'max:100'],
            'symbol' => ['sometimes', 'nullable', 'string', 'max:24'],
            'decimal_places' => ['sometimes', 'integer', 'min:0', 'max:6'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $updated = $this->units->updateUnit($request->user(), $unit, $validated);

        return ApiResponse::success(
            data: (new MeasurementUnitResource($updated))->resolve($request),
            message: 'Measurement unit updated'
        );
    }

    public function conversions(Request $request): JsonResponse
    {
        $ingredientId = $request->filled('ingredient_id') ? (int) $request->input('ingredient_id') : null;

        $result = $this->units->listConversions(
            $request->user(),
            $request->input('restaurant_slug'),
            $ingredientId
        );

        return ApiResponse::success(
            data: [
                'generic' => UnitConversionResource::collection($result['generic'])->resolve($request),
                'ingredient' => IngredientConversionResource::collection($result['ingredient'])->resolve($request),
            ],
            message: 'Unit conversions retrieved'
        );
    }

    public function storeConversion(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_slug' => ['sometimes', 'nullable', 'string'],
            'from_unit_id' => ['required', 'integer', 'exists:measurement_units,id'],
            'to_unit_id' => ['required', 'integer', 'exists:measurement_units,id'],
            'factor' => ['required', 'numeric', 'gt:0'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $conversion = $this->units->createGenericConversion($request->user(), $validated);

        return ApiResponse::success(
            data: (new UnitConversionResource($conversion))->resolve($request),
            message: 'Unit conversion saved',
            status: 201
        );
    }

    public function upsertIngredientConversion(Request $request, Ingredient $ingredient): JsonResponse
    {
        $validated = $request->validate([
            'from_unit_id' => ['required', 'integer', 'exists:measurement_units,id'],
            'to_unit_id' => ['required', 'integer', 'exists:measurement_units,id'],
            'factor' => ['required', 'numeric', 'gt:0'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $conversion = $this->units->upsertIngredientConversion($request->user(), $ingredient, $validated);

        return ApiResponse::success(
            data: (new IngredientConversionResource($conversion))->resolve($request),
            message: 'Ingredient conversion saved',
            status: 201
        );
    }

    public function destroyIngredientConversion(
        Request $request,
        Ingredient $ingredient,
        IngredientConversion $conversion
    ): JsonResponse {
        $this->units->deleteIngredientConversion($request->user(), $ingredient, $conversion);

        return ApiResponse::success(
            data: null,
            message: 'Ingredient conversion deleted'
        );
    }
}
