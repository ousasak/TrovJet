<?php

namespace App\Models\Order;

use App\Enums\Order\PaymentMethod;
use App\Enums\Order\PaymentTransactionStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Table\DiningSession;
use App\Models\Table\SplitBill;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderPayment extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'payment_number',
        'order_id',
        'restaurant_id',
        'cash_shift_id',
        'dining_session_id',
        'split_bill_id',
        'cashier_user_id',
        'payment_method',
        'provider',
        'provider_transaction_id',
        'payment_reference',
        'idempotency_key',
        'amount',
        'tendered_amount',
        'change_amount',
        'currency',
        'exchange_rate_snapshot',
        'amount_khr',
        'status',
        'refunded_amount',
        'paid_at',
        'verified_at',
        'verified_by_user_id',
        'verification_note',
        'qr_payload',
        'provider_expires_at',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payment_method' => PaymentMethod::class,
            'status' => PaymentTransactionStatus::class,
            'amount' => 'float',
            'tendered_amount' => 'float',
            'change_amount' => 'float',
            'exchange_rate_snapshot' => 'float',
            'amount_khr' => 'float',
            'refunded_amount' => 'float',
            'paid_at' => 'datetime',
            'verified_at' => 'datetime',
            'provider_expires_at' => 'datetime',
            'metadata' => 'array',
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

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashShift::class, 'cash_shift_id');
    }

    public function diningSession(): BelongsTo
    {
        return $this->belongsTo(DiningSession::class, 'dining_session_id');
    }

    public function splitBill(): BelongsTo
    {
        return $this->belongsTo(SplitBill::class, 'split_bill_id');
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_user_id');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }

    public function verificationEvents(): HasMany
    {
        return $this->hasMany(PaymentVerificationEvent::class)->orderBy('occurred_at');
    }

    public function refundTransactions(): HasMany
    {
        return $this->hasMany(RefundTransaction::class);
    }

    public function remainingRefundableAmount(): float
    {
        $status = $this->status instanceof PaymentTransactionStatus
            ? $this->status
            : PaymentTransactionStatus::from((string) $this->status);

        if (! $status->isSettled()) {
            return 0.0;
        }

        $cents = max(
            (int) round(((float) $this->amount) * 100) - (int) round(((float) $this->refunded_amount) * 100),
            0
        );

        return round($cents / 100, 2);
    }
}
