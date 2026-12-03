<?php

namespace App\Models\Order;

use App\Enums\Order\PaymentMethod;
use App\Enums\Order\RefundTransactionStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefundTransaction extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'refund_request_id',
        'order_id',
        'order_payment_id',
        'restaurant_id',
        'cash_shift_id',
        'refund_method',
        'provider',
        'provider_refund_id',
        'amount',
        'currency',
        'exchange_rate_snapshot',
        'amount_khr',
        'status',
        'processed_by_user_id',
        'processed_at',
        'failure_reason',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'refund_method' => PaymentMethod::class,
            'status' => RefundTransactionStatus::class,
            'amount' => 'float',
            'exchange_rate_snapshot' => 'float',
            'amount_khr' => 'float',
            'processed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function refundRequest(): BelongsTo
    {
        return $this->belongsTo(RefundRequest::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderPayment(): BelongsTo
    {
        return $this->belongsTo(OrderPayment::class);
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashShift::class, 'cash_shift_id');
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by_user_id');
    }
}
