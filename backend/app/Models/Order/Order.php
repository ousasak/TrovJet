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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
        'customer_name',
        'customer_phone',
        'coupon_id',
        'coupon_code',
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
        'total',
        'paid_amount',
        'change_amount',
        'refunded_amount',
        'delivery_address',
        'special_instructions',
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
            'exchange_rate' => 'float',
            'subtotal' => 'float',
            'discount' => 'float',
            'delivery_fee' => 'float',
            'service_fee' => 'float',
            'total' => 'float',
            'paid_amount' => 'float',
            'change_amount' => 'float',
            'refunded_amount' => 'float',
            'delivery_address' => 'array',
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

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('occurred_at');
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
     * Actual amount successfully paid and verified.
     */
    public function collectedAmount(): float
    {
        $status = $this->status instanceof OrderStatus ? $this->status : OrderStatus::from((string) $this->status);
        $paymentStatus = $this->payment_status instanceof PaymentStatus ? $this->payment_status : PaymentStatus::from((string) $this->payment_status);

        if ($status === OrderStatus::Cancelled || $paymentStatus !== PaymentStatus::Paid) {
            return 0.0;
        }

        return round((float) $this->total, 2);
    }

    /**
     * Remaining balance owed by the customer on active qualifying orders.
     */
    public function outstandingAmount(): float
    {
        return round(max($this->bookedAmount() - $this->collectedAmount(), 0.0), 2);
    }

    /**
     * Actual amount refunded for refunded orders.
     */
    public function refundedAmountValue(): float
    {
        $paymentStatus = $this->payment_status instanceof PaymentStatus ? $this->payment_status : PaymentStatus::from((string) $this->payment_status);

        if ($paymentStatus !== PaymentStatus::Refunded) {
            return 0.0;
        }

        return round((float) ($this->refunded_amount ?? $this->total), 2);
    }
}
