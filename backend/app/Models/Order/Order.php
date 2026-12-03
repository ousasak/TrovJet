<?php

namespace App\Models\Order;

use App\Enums\Order\FulfilmentType;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Coupon;
use App\Models\Catalog\Restaurant;
use App\Models\Delivery\Delivery;
use App\Models\Delivery\DeliveryZone;
use App\Models\Inventory\InventoryReservation;
use App\Models\Inventory\OrderItemCostSnapshot;
use App\Models\Kds\KitchenTicket;
use App\Models\Loyalty\LoyaltyRedemption;
use App\Models\Promotion\Promotion;
use App\Models\Table\DiningSession;
use App\Models\Table\DiningTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_number',
        'idempotency_key',
        'restaurant_id',
        'user_id',
        'created_by_user_id',
        'cashier_id',
        'cash_shift_id',
        'dining_session_id',
        'origin_dining_session_id',
        'dining_table_id',
        'origin_table_id',
        'order_round',
        'customer_name',
        'customer_phone',
        'coupon_id',
        'coupon_code',
        'coupon_restored',
        'channel',
        'fulfilment',
        'payment_method',
        'payment_status',
        'payment_reference',
        'payment_verified_at',
        'payment_verified_by_user_id',
        'status',
        'currency',
        'exchange_rate',
        'subtotal',
        'discount',
        'delivery_fee',
        'service_fee',
        'delivery_zone_id',
        'delivery_zone_name',
        'estimated_delivery_minutes',
        'promotion_id',
        'promotion_discount',
        'loyalty_redemption_id',
        'loyalty_discount',
        'tier_discount',
        'applied_discounts_breakdown',
        'total',
        'paid_amount',
        'change_amount',
        'refunded_amount',
        'delivery_address',
        'special_instructions',
        'cancellation_reason',
        'placed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => OrderChannel::class,
            'fulfilment' => FulfilmentType::class,
            'payment_method' => PaymentMethod::class,
            'payment_status' => PaymentStatus::class,
            'status' => OrderStatus::class,
            'coupon_restored' => 'boolean',
            'exchange_rate' => 'float',
            'subtotal' => 'float',
            'discount' => 'float',
            'delivery_fee' => 'float',
            'service_fee' => 'float',
            'estimated_delivery_minutes' => 'integer',
            'promotion_discount' => 'float',
            'loyalty_discount' => 'float',
            'tier_discount' => 'float',
            'applied_discounts_breakdown' => 'array',
            'total' => 'float',
            'paid_amount' => 'float',
            'change_amount' => 'float',
            'refunded_amount' => 'float',
            'delivery_address' => 'array',
            'order_round' => 'integer',
            'payment_verified_at' => 'datetime',
            'placed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'order_number';
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        if ($field !== null) {
            return $this->where($field, $value)->first();
        }

        return $this->where('order_number', $value)
            ->when(ctype_digit((string) $value), fn ($query) => $query->orWhere('id', (int) $value))
            ->first();
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function paymentVerifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payment_verified_by_user_id');
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }

    public function deliveryZone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function loyaltyRedemption(): BelongsTo
    {
        return $this->belongsTo(LoyaltyRedemption::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('occurred_at');
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function cashShift(): BelongsTo
    {
        return $this->belongsTo(CashShift::class, 'cash_shift_id');
    }

    public function diningSession(): BelongsTo
    {
        return $this->belongsTo(DiningSession::class, 'dining_session_id');
    }

    public function originDiningSession(): BelongsTo
    {
        return $this->belongsTo(DiningSession::class, 'origin_dining_session_id');
    }

    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    public function originTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'origin_table_id');
    }

    public function kitchenTicket(): HasOne
    {
        return $this->hasOne(KitchenTicket::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class)->orderBy('created_at')->orderBy('id');
    }

    public function refundRequests(): HasMany
    {
        return $this->hasMany(RefundRequest::class)->orderBy('created_at')->orderBy('id');
    }

    public function refundTransactions(): HasMany
    {
        return $this->hasMany(RefundTransaction::class)->orderBy('created_at')->orderBy('id');
    }

    public function inventoryReservations(): HasMany
    {
        return $this->hasMany(InventoryReservation::class, 'order_id');
    }

    public function costSnapshots(): HasMany
    {
        return $this->hasMany(OrderItemCostSnapshot::class, 'order_id');
    }

    /**
     * Confirmed commercial value of qualifying orders (non-cancelled, non-refunded).
     */
    public function bookedAmount(): float
    {
        $status = $this->status instanceof OrderStatus ? $this->status : OrderStatus::from((string) $this->status);
        $paymentStatus = $this->payment_status instanceof PaymentStatus ? $this->payment_status : PaymentStatus::from((string) $this->payment_status);

        if ($status === OrderStatus::Cancelled || $paymentStatus === PaymentStatus::Refunded) {
            return 0.0;
        }

        return round((float) $this->total, 2);
    }

    /**
     * Actual amount successfully paid and verified (capped at payable total, excluding change).
     */
    public function collectedAmount(): float
    {
        $status = $this->status instanceof OrderStatus ? $this->status : OrderStatus::from((string) $this->status);
        $paymentStatus = $this->payment_status instanceof PaymentStatus ? $this->payment_status : PaymentStatus::from((string) $this->payment_status);

        if ($status === OrderStatus::Cancelled) {
            return 0.0;
        }

        if ($paymentStatus === PaymentStatus::Paid || $paymentStatus === PaymentStatus::PartiallyRefunded) {
            return round((float) $this->total, 2);
        }

        if ($paymentStatus === PaymentStatus::PartiallyPaid) {
            return round(min((float) ($this->paid_amount ?? 0), (float) $this->total), 2);
        }

        return 0.0;
    }

    /**
     * Remaining balance owed by the customer on active qualifying orders.
     */
    public function outstandingAmount(): float
    {
        return round(max($this->bookedAmount() - $this->collectedAmount(), 0.0), 2);
    }

    /**
     * Actual amount refunded for refunded or partially refunded orders.
     */
    public function refundedAmountValue(): float
    {
        $paymentStatus = $this->payment_status instanceof PaymentStatus ? $this->payment_status : PaymentStatus::from((string) $this->payment_status);

        if ($paymentStatus === PaymentStatus::Refunded) {
            return round((float) ($this->refunded_amount ?? $this->total), 2);
        }

        if ($paymentStatus === PaymentStatus::PartiallyRefunded) {
            return round((float) ($this->refunded_amount ?? 0), 2);
        }

        return 0.0;
    }
}
