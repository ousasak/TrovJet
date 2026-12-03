<?php

namespace App\Models\Order;

use App\Enums\Order\CashShiftStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashShift extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'shift_number',
        'restaurant_id',
        'cash_register_id',
        'cashier_user_id',
        'status',
        'opening_float_usd',
        'opening_float_khr',
        'opening_notes',
        'opened_at',
        'opened_by_user_id',
        'expected_cash_usd',
        'expected_cash_khr',
        'counted_cash_usd',
        'counted_cash_khr',
        'variance_usd',
        'variance_khr',
        'closing_notes',
        'closed_at',
        'closed_by_user_id',
        'reviewed_at',
        'reviewed_by_user_id',
        'review_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CashShiftStatus::class,
            'opening_float_usd' => 'float',
            'opening_float_khr' => 'float',
            'expected_cash_usd' => 'float',
            'expected_cash_khr' => 'float',
            'counted_cash_usd' => 'float',
            'counted_cash_khr' => 'float',
            'variance_usd' => 'float',
            'variance_khr' => 'float',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'cash_register_id');
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_user_id');
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by_user_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class)->orderBy('occurred_at');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
