<?php

namespace App\Models\Inventory;

use App\Enums\Inventory\IngredientStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ingredient extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'restaurant_id',
        'ingredient_category_id',
        'sku',
        'name',
        'name_en',
        'name_km',
        'image_url',
        'description',
        'base_unit_id',
        'purchase_unit_id',
        'preferred_supplier_id',
        'default_location_id',
        'storage_location',
        'minimum_stock',
        'reorder_level',
        'current_stock',
        'reserved_stock',
        'average_unit_cost',
        'last_purchase_cost',
        'track_expiry',
        'track_batch',
        'status',
        'archived_at',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'minimum_stock' => 'float',
            'reorder_level' => 'float',
            'current_stock' => 'float',
            'reserved_stock' => 'float',
            'average_unit_cost' => 'float',
            'last_purchase_cost' => 'float',
            'track_expiry' => 'boolean',
            'track_batch' => 'boolean',
            'status' => IngredientStatus::class,
            'archived_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(IngredientCategory::class, 'ingredient_category_id');
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(MeasurementUnit::class, 'base_unit_id');
    }

    public function purchaseUnit(): BelongsTo
    {
        return $this->belongsTo(MeasurementUnit::class, 'purchase_unit_id');
    }

    public function preferredSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'preferred_supplier_id');
    }

    public function defaultLocation(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'default_location_id');
    }

    public function conversions(): HasMany
    {
        return $this->hasMany(IngredientConversion::class, 'ingredient_id');
    }

    public function costHistories(): HasMany
    {
        return $this->hasMany(IngredientCostHistory::class, 'ingredient_id')->latest('recorded_at')->latest('id');
    }

    public function supplierLinks(): HasMany
    {
        return $this->hasMany(SupplierIngredient::class, 'ingredient_id');
    }

    public function balances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class, 'ingredient_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(InventoryBatch::class, 'ingredient_id')->orderBy('expiry_date');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(InventoryTransaction::class, 'ingredient_id')->latest('transaction_date')->latest('id');
    }

    public function recipeItems(): HasMany
    {
        return $this->hasMany(RecipeItem::class, 'ingredient_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function availableStock(): float
    {
        return round((float) $this->current_stock - (float) $this->reserved_stock, 6);
    }

    public function isLowStock(): bool
    {
        $threshold = max((float) $this->minimum_stock, (float) $this->reorder_level);

        return $threshold > 0 && $this->availableStock() <= $threshold && $this->availableStock() > 0;
    }

    public function isOutOfStock(): bool
    {
        return $this->availableStock() <= 0;
    }
}
