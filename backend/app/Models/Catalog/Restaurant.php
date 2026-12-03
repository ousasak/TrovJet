<?php

namespace App\Models\Catalog;

use App\Enums\Catalog\RestaurantKind;
use App\Enums\Catalog\RestaurantStatus;
use App\Models\Auth\User;
use App\Models\Inventory\Expense;
use App\Models\Inventory\ExpenseCategory;
use App\Models\Inventory\Ingredient;
use App\Models\Inventory\IngredientCategory;
use App\Models\Inventory\InventoryLocation;
use App\Models\Inventory\PurchaseOrder;
use App\Models\Inventory\Recipe;
use App\Models\Inventory\Supplier;
use App\Models\Kds\KitchenStation;
use App\Models\Order\CashRegister;
use App\Models\Order\CashShift;
use App\Models\Order\Order;
use App\Models\Table\DiningSession;
use App\Models\Table\DiningTable;
use App\Models\Table\RestaurantFloor;
use App\Models\Table\TableReservation;
use Database\Factories\Catalog\RestaurantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Restaurant extends Model
{
    /** @use HasFactory<RestaurantFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'name',
        'kind',
        'status',
        'description',
        'emoji',
        'tint_from',
        'tint_to',
        'rating',
        'review_count',
        'delivery_minutes',
        'delivery_fee',
        'minimum_order',
        'free_delivery_threshold',
        'service_fee',
        'price_level',
        'distance_km',
        'is_open',
        'is_primary',
        'delivery_enabled',
        'pickup_enabled',
        'pos_enabled',
        'dine_in_enabled',
        'auto_assign_driver',
        'delivery_max_active_per_driver',
        'default_delivery_eta_minutes',
        'loyalty_enabled',
        'promotions_allow_stacking',
        'driver_share_location_live',
        'allow_negative_stock',
        'block_order_on_insufficient_stock',
        'auto_deduct_on_order',
        'stock_deduction_event',
        'tax_rate_percent',
        'accepts_vouchers',
        'free_delivery_first_order',
        'promotion',
        'pickup_discount_percent',
        'phone',
        'email',
        'address',
        'city_id',
        'owner_id',
        'opening_hours',
        'opening_time',
        'closing_time',
        'business_days',
        'temporarily_closed',
        'enforce_opening_hours',
        'payment_methods',
        'social_links',
        'logo_url',
        'cover_image_url',
        'favicon_url',
    ];

    protected static function newFactory(): RestaurantFactory
    {
        return RestaurantFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => RestaurantKind::class,
            'status' => RestaurantStatus::class,
            'rating' => 'float',
            'review_count' => 'integer',
            'delivery_minutes' => 'integer',
            'delivery_fee' => 'float',
            'minimum_order' => 'float',
            'free_delivery_threshold' => 'float',
            'service_fee' => 'float',
            'price_level' => 'integer',
            'distance_km' => 'float',
            'is_open' => 'boolean',
            'is_primary' => 'boolean',
            'delivery_enabled' => 'boolean',
            'pickup_enabled' => 'boolean',
            'pos_enabled' => 'boolean',
            'dine_in_enabled' => 'boolean',
            'auto_assign_driver' => 'boolean',
            'delivery_max_active_per_driver' => 'integer',
            'default_delivery_eta_minutes' => 'integer',
            'loyalty_enabled' => 'boolean',
            'promotions_allow_stacking' => 'boolean',
            'driver_share_location_live' => 'boolean',
            'allow_negative_stock' => 'boolean',
            'block_order_on_insufficient_stock' => 'boolean',
            'auto_deduct_on_order' => 'boolean',
            'tax_rate_percent' => 'float',
            'accepts_vouchers' => 'boolean',
            'free_delivery_first_order' => 'boolean',
            'pickup_discount_percent' => 'integer',
            'temporarily_closed' => 'boolean',
            'enforce_opening_hours' => 'boolean',
            'business_days' => 'array',
            'payment_methods' => 'array',
            'social_links' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->latest('placed_at');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'restaurant_categories')
            ->withTimestamps();
    }

    public function menuCategories(): HasMany
    {
        return $this->hasMany(MenuCategory::class)->orderBy('position');
    }

    public function foods(): HasMany
    {
        return $this->hasMany(Food::class)->orderBy('position');
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function kitchenStations(): HasMany
    {
        return $this->hasMany(KitchenStation::class)->orderBy('sort_order');
    }

    public function cashRegisters(): HasMany
    {
        return $this->hasMany(CashRegister::class);
    }

    public function cashShifts(): HasMany
    {
        return $this->hasMany(CashShift::class)->latest('opened_at');
    }

    public function floors(): HasMany
    {
        return $this->hasMany(RestaurantFloor::class)->orderBy('sort_order')->orderBy('id');
    }

    public function diningTables(): HasMany
    {
        return $this->hasMany(DiningTable::class)->orderBy('table_number')->orderBy('id');
    }

    public function diningSessions(): HasMany
    {
        return $this->hasMany(DiningSession::class)->latest('started_at');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(TableReservation::class)->orderBy('starts_at');
    }

    public function inventoryLocations(): HasMany
    {
        return $this->hasMany(InventoryLocation::class)->orderByDesc('is_default')->orderBy('id');
    }

    public function ingredientCategories(): HasMany
    {
        return $this->hasMany(IngredientCategory::class)->orderBy('sort_order')->orderBy('id');
    }

    public function ingredients(): HasMany
    {
        return $this->hasMany(Ingredient::class)->orderBy('name');
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class)->orderBy('name');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class)->latest('order_date')->latest('id');
    }

    public function recipes(): HasMany
    {
        return $this->hasMany(Recipe::class)->orderBy('name');
    }

    public function expenseCategories(): HasMany
    {
        return $this->hasMany(ExpenseCategory::class)->orderBy('sort_order')->orderBy('id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class)->latest('expense_date')->latest('id');
    }

    /**
     * @param  Builder<Restaurant>  $query
     * @return Builder<Restaurant>
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', RestaurantStatus::Approved->value);
    }

    /**
     * @param  Builder<Restaurant>  $query
     * @return Builder<Restaurant>
     */
    public function scopePrimary(Builder $query): Builder
    {
        return $query->where('is_primary', true);
    }

    public function isCurrentlyOpen(?Carbon $now = null): bool
    {
        if (! $this->is_open || $this->temporarily_closed) {
            return false;
        }

        if (! $this->enforce_opening_hours) {
            return true;
        }

        $clock = ($now ?? now())->copy()->timezone('Asia/Phnom_Penh');
        $dayKey = strtolower($clock->format('D'));
        $businessDays = is_array($this->business_days) ? $this->business_days : [];

        if ($businessDays !== [] && ! in_array($dayKey, $businessDays, true)) {
            return false;
        }

        if (filled($this->opening_time) && filled($this->closing_time)) {
            $currentTime = $clock->format('H:i');
            $open = (string) $this->opening_time;
            $close = (string) $this->closing_time;

            if ($open <= $close) {
                return $currentTime >= $open && $currentTime <= $close;
            }

            // Overnight window (e.g. 17:00 - 02:00)
            return $currentTime >= $open || $currentTime <= $close;
        }

        return true;
    }

    /**
     * @return list<string>
     */
    public function enabledPaymentMethods(): array
    {
        $methods = is_array($this->payment_methods) ? $this->payment_methods : ['cash'];

        return $methods !== [] ? array_values(array_map('strval', $methods)) : ['cash'];
    }

    public function resolveCoverImageUrl(): ?string
    {
        if (filled($this->cover_image_url)) {
            return $this->cover_image_url;
        }

        if (filled($this->logo_url)) {
            return $this->logo_url;
        }

        if ($this->relationLoaded('foods')) {
            return $this->foods
                ->sortBy('position')
                ->first(fn (Food $food): bool => filled($food->image_url))
                ?->image_url;
        }

        return $this->foods()
            ->whereNotNull('image_url')
            ->where('image_url', '!=', '')
            ->orderBy('position')
            ->value('image_url');
    }
}
