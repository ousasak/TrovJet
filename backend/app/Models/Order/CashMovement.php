<?php

namespace App\Models\Order;

use App\Enums\Order\CashMovementType;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashMovement extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'cash_shift_id',
        'restaurant_id',
        'type',
        'amount',
        'currency',
        'reason',
        'reference',
        'order_payment_id',
        'refund_transaction_id',
        'created_by_user_id',
        'approved_by_user_id',
        'occurred_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CashMovementType::class,
            'amount' => 'float',
            'occurred_at' => 'datetime',
        ];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashShift::class, 'cash_shift_id');
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function orderPayment(): BelongsTo
    {
        return $this->belongsTo(OrderPayment::class);
    }

    public function refundTransaction(): BelongsTo
    {
        return $this->belongsTo(RefundTransaction::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }
}
