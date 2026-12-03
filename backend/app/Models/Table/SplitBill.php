<?php

namespace App\Models\Table;

use App\Enums\Table\SplitBillStatus;
use App\Enums\Table\SplitBillType;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Order\OrderPayment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SplitBill extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'bill_number',
        'restaurant_id',
        'dining_session_id',
        'split_type',
        'split_index',
        'label',
        'guest_name',
        'subtotal',
        'discount',
        'tax_amount',
        'service_charge',
        'total_amount',
        'paid_amount',
        'status',
        'notes',
        'created_by_user_id',
        'paid_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'split_type' => SplitBillType::class,
            'split_index' => 'integer',
            'subtotal' => 'float',
            'discount' => 'float',
            'tax_amount' => 'float',
            'service_charge' => 'float',
            'total_amount' => 'float',
            'paid_amount' => 'float',
            'status' => SplitBillStatus::class,
            'paid_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(DiningSession::class, 'dining_session_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SplitBillItem::class, 'split_bill_id')->orderBy('id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(BillPaymentAllocation::class, 'split_bill_id')->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class, 'split_bill_id')->orderBy('id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function remainingBalance(): float
    {
        $totalCents = (int) round((float) $this->total_amount * 100);
        $paidCents = (int) round((float) $this->paid_amount * 100);

        return round(max($totalCents - $paidCents, 0) / 100, 2);
    }
}
