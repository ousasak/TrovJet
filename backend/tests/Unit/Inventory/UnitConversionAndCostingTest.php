<?php

namespace Tests\Unit\Inventory;

use App\Enums\Inventory\IngredientStatus;
use App\Enums\Inventory\ModifierAdjustmentType;
use App\Models\Auth\User;
use App\Models\Catalog\Food;
use App\Models\Catalog\FoodAddon;
use App\Models\Catalog\FoodOptionChoice;
use App\Models\Catalog\FoodOptionGroup;
use App\Models\Catalog\MenuCategory;
use App\Models\Catalog\Restaurant;
use App\Models\Inventory\FoodComboItem;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\IngredientCategory;
use App\Models\Inventory\MeasurementUnit;
use App\Models\Inventory\Recipe;
use App\Models\Inventory\RecipeItem;
use App\Models\Inventory\RecipeModifier;
use App\Services\Inventory\RecipeCostService;
use App\Services\Inventory\UnitConversionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UnitConversionAndCostingTest extends TestCase
{
    use RefreshDatabase;

    public function test_unit_conversion_respects_dimensions_and_supports_ingredient_packaging_and_density(): void
    {
        $owner = User::factory()->create(['role' => 'restaurant_owner']);
        $restaurant = Restaurant::factory()->create(['owner_id' => $owner->id]);

        /** @var UnitConversionService $unitsSvc */
        $unitsSvc = app(UnitConversionService::class);
        $units = $unitsSvc->ensureSystemDefaults()->keyBy(static fn (MeasurementUnit $u) => strtolower($u->code));

        $kg = $units['kg'];
        $g = $units['g'];
        $L = $units['l'];
        $ml = $units['ml'];
        $bag = $units['bag'];
        $pcs = $units['pcs'];
        $tray = $units['tray'];

        // Metric conversions inside same dimension (direct and reverse)
        $this->assertSame('2500.000000', $unitsSvc->convertQuantity(2.5, $kg->id, $g->id));
        $this->assertSame('0.250000', $unitsSvc->convertQuantity(250, $g->id, $kg->id));
        $this->assertSame('1500.000000', $unitsSvc->convertQuantity(1.5, $L->id, $ml->id));

        // Cross-dimension Weight <-> Volume without explicit ingredient density MUST fail
        $this->expectException(ValidationException::class);
        $unitsSvc->convertQuantity(1, $kg->id, $L->id);
    }

    public function test_ingredient_specific_conversion_and_unit_cost_calculation(): void
    {
        $owner = User::factory()->create(['role' => 'restaurant_owner']);
        $restaurant = Restaurant::factory()->create(['owner_id' => $owner->id]);

        /** @var UnitConversionService $unitsSvc */
        $unitsSvc = app(UnitConversionService::class);
        $units = $unitsSvc->ensureSystemDefaults()->keyBy(static fn (MeasurementUnit $u) => strtolower($u->code));

        $cat = IngredientCategory::query()->create([
            'restaurant_id' => $restaurant->id,
            'code' => 'dry_goods',
            'name' => 'Dry Goods',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $rice = Ingredient::query()->create([
            'restaurant_id' => $restaurant->id,
            'ingredient_category_id' => $cat->id,
            'sku' => 'RICE-UNIT-01',
            'name' => 'Jasmine Rice',
            'base_unit_id' => $units['kg']->id,
            'purchase_unit_id' => $units['bag']->id,
            'status' => IngredientStatus::Active->value,
            'average_unit_cost' => 1.60,
        ]);

        // 1 bag = 25 kg
        $unitsSvc->upsertIngredientConversion($owner, $rice, [
            'from_unit_id' => $units['bag']->id,
            'to_unit_id' => $units['kg']->id,
            'factor' => 25,
            'notes' => '25kg rice sack',
        ]);

        // 2 bags -> 50 kg; 250 g -> 0.25 kg
        $this->assertSame('50.000000', $unitsSvc->convertQuantity(2, $units['bag']->id, $units['kg']->id, $rice));
        $this->assertSame('0.250000', $unitsSvc->convertQuantity(250, $units['g']->id, $units['kg']->id, $rice));

        // $40 per 25kg bag -> $1.6000 per kg
        $this->assertSame('1.6000', $unitsSvc->convertUnitCost(40, $units['bag']->id, $units['kg']->id, $rice, 4));
    }

    public function test_recipe_cost_engine_computes_wastage_variations_modifiers_combos_and_missing_cost_flag(): void
    {
        $owner = User::factory()->create(['role' => 'restaurant_owner']);
        $restaurant = Restaurant::factory()->create(['owner_id' => $owner->id]);
        $menuCat = MenuCategory::factory()->create(['restaurant_id' => $restaurant->id]);

        /** @var UnitConversionService $unitsSvc */
        $unitsSvc = app(UnitConversionService::class);
        $units = $unitsSvc->ensureSystemDefaults()->keyBy(static fn (MeasurementUnit $u) => strtolower($u->code));
        $ingCat = IngredientCategory::query()->create([
            'restaurant_id' => $restaurant->id,
            'code' => 'meat',
            'name' => 'Meat',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $beef = Ingredient::query()->create([
            'restaurant_id' => $restaurant->id,
            'ingredient_category_id' => $ingCat->id,
            'sku' => 'BEEF-COST',
            'name' => 'Beef',
            'base_unit_id' => $units['kg']->id,
            'average_unit_cost' => 10.00, // $10/kg => $0.01/g
        ]);
        $rice = Ingredient::query()->create([
            'restaurant_id' => $restaurant->id,
            'ingredient_category_id' => $ingCat->id,
            'sku' => 'RICE-COST',
            'name' => 'Rice',
            'base_unit_id' => $units['kg']->id,
            'average_unit_cost' => 2.00,
        ]);
        $sauceNoCost = Ingredient::query()->create([
            'restaurant_id' => $restaurant->id,
            'ingredient_category_id' => $ingCat->id,
            'sku' => 'SAUCE-MISSING',
            'name' => 'Secret Sauce',
            'base_unit_id' => $units['ml']->id,
            'average_unit_cost' => null,
        ]);

        $food = Food::factory()->create([
            'restaurant_id' => $restaurant->id,
            'menu_category_id' => $menuCat->id,
            'name' => 'Beef Plate',
            'price' => 6.00,
        ]);

        $sizeGroup = FoodOptionGroup::query()->create([
            'food_id' => $food->id,
            'key' => 'portion',
            'name' => 'Portion',
            'required' => true,
        ]);
        $largeChoice = FoodOptionChoice::query()->create([
            'food_option_group_id' => $sizeGroup->id,
            'key' => 'large',
            'name' => 'Large',
            'price_delta' => 2.00,
        ]);
        $extraBeefAddon = FoodAddon::query()->create([
            'food_id' => $food->id,
            'key' => 'extra-beef',
            'name' => 'Extra Beef',
            'price' => 2.50,
        ]);

        // Base recipe: 200g beef with 10% wastage (= 0.22 kg * $10 = $2.20) + 250g rice (= 0.25 kg * $2 = $0.50) => $2.70
        $recipe = Recipe::query()->create([
            'restaurant_id' => $restaurant->id,
            'food_id' => $food->id,
            'name' => 'Beef Plate Base',
            'serving_size' => 1,
            'yield_quantity' => 1,
            'yield_unit' => 'serving',
        ]);
        RecipeItem::query()->create([
            'recipe_id' => $recipe->id,
            'ingredient_id' => $beef->id,
            'unit_id' => $units['g']->id,
            'quantity' => 200,
            'wastage_percent' => 10,
        ]);
        RecipeItem::query()->create([
            'recipe_id' => $recipe->id,
            'ingredient_id' => $rice->id,
            'unit_id' => $units['g']->id,
            'quantity' => 250,
            'wastage_percent' => 0,
        ]);

        // Add modifier rules: Large multiplies Beef x1.5, Extra Beef Addon adds 100g Beef
        RecipeModifier::query()->create([
            'restaurant_id' => $restaurant->id,
            'food_id' => $food->id,
            'food_option_choice_id' => $largeChoice->id,
            'ingredient_id' => $beef->id,
            'unit_id' => $units['g']->id,
            'adjustment_type' => ModifierAdjustmentType::Multiply->value,
            'quantity' => 1.5,
        ]);
        RecipeModifier::query()->create([
            'restaurant_id' => $restaurant->id,
            'food_id' => $food->id,
            'food_addon_id' => $extraBeefAddon->id,
            'ingredient_id' => $beef->id,
            'unit_id' => $units['g']->id,
            'adjustment_type' => ModifierAdjustmentType::Add->value,
            'quantity' => 100,
        ]);

        /** @var RecipeCostService $costing */
        $costing = app(RecipeCostService::class);
        $baseBreakdown = $costing->calculateRecipeCost($recipe, persistCache: true);

        $this->assertTrue($baseBreakdown['costComplete']);
        $this->assertEqualsWithDelta(2.70, $baseBreakdown['costPerServing'], 0.001);
        $this->assertEqualsWithDelta(45.0, $baseBreakdown['foodCostPercent'], 0.05);

        // Order item with Large option (200g*1.1*1.5 = 0.33 kg Beef) + Extra Beef Addon (+0.1 kg Beef) = 0.43 kg Beef ($4.30) + 0.25 kg Rice ($0.50) = $4.80
        $resolved = $costing->resolveEffectiveRecipeForOrderItem(
            food: $food->fresh(['optionGroups.choices', 'addons']),
            orderItemQuantity: 1,
            selections: [['groupId' => 'portion', 'choiceId' => 'large']],
            addons: [['id' => 'extra-beef', 'name' => 'Extra Beef', 'price' => 2.50]],
        );

        $this->assertTrue($resolved['costComplete']);
        $this->assertEqualsWithDelta(4.80, $resolved['theoreticalTotalCost'], 0.01);

        // Combo item delegates to component without duplicating own items
        $comboFood = Food::factory()->create([
            'restaurant_id' => $restaurant->id,
            'menu_category_id' => $menuCat->id,
            'name' => 'Twin Beef Combo',
            'price' => 11.00,
            'is_combo' => true,
        ]);
        FoodComboItem::query()->create([
            'restaurant_id' => $restaurant->id,
            'combo_food_id' => $comboFood->id,
            'component_food_id' => $food->id,
            'quantity' => 2,
        ]);
        $comboResolved = $costing->resolveEffectiveRecipeForOrderItem($comboFood, 1);
        $this->assertEqualsWithDelta(5.40, $comboResolved['theoreticalTotalCost'], 0.01);

        // Ingredient without unit cost flags costComplete = false
        RecipeItem::query()->create([
            'recipe_id' => $recipe->id,
            'ingredient_id' => $sauceNoCost->id,
            'unit_id' => $units['ml']->id,
            'quantity' => 30,
        ]);
        $incompleteBreakdown = $costing->calculateRecipeCost($recipe->fresh('items.ingredient.baseUnit', 'items.unit'));
        $this->assertFalse($incompleteBreakdown['costComplete']);
        $this->assertCount(1, $incompleteBreakdown['missingCostIngredients']);
        $this->assertSame('SAUCE-MISSING', $incompleteBreakdown['missingCostIngredients'][0]['sku']);
    }
}
