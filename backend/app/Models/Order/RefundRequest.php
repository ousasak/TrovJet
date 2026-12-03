<?php

namespace App\Models\Order;

use App\Enums\Order\PaymentMethod;
use App\Enums\Order\RefundRequestStatus;
use App\Enums\Order\RefundType;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RefundRequest extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'refund_number',
        'order_id',
        'restaurant_id',
        'order_payment_id',
        'refund_type',
        'refund_method',
        'amount',
        'currency',
        'exchange_rate_snapshot',
        'reason',
        'notes',
        'supporting_reference',
        'refund_items',
        'status',
        'requested_by_user_id',
        'approved_by_user_id',
        'approved_at',
        'rejected_by_user_id',
        'rejected_at',
        'rejection_reason',
        'processed_by_user_id',
        'processed_at',
        'coupon_restored',
        'idempotency_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'refund_type' => RefundType::class,
            'refund_method' => PaymentMethod::class,
            'status' => RefundRequestStatus::class,
            'amount' => 'float',
            'exchange_rate_snapshot' => 'float',
            'refund_items' => 'array',
            'coupon_restored' => 'boolean',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function orderPayment(): BelongsTo
    {
        return $this->belongsTo(OrderPayment::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by_user_id');
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by_user_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(RefundTransaction::class)->orderBy('id');
    }
}
