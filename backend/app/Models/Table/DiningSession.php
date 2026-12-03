<?php

namespace App\Models\Table;

use App\Enums\Order\OrderStatus;
use App\Enums\Table\DiningSessionStatus;
use App\Models\Auth\User;
use App\Models\Catalog\Restaurant;
use App\Models\Order\Order;
use App\Models\Order\OrderPayment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiningSession extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'session_number',
        'restaurant_id',
        'primary_table_id',
        'reservation_id',
        'guest_count',
        'waiter_user_id',
        'customer_user_id',
        'customer_name',
        'customer_phone',
        'status',
        'started_by_user_id',
        'started_at',
        'bill_requested_at',
        'closed_by_user_id',
        'closed_at',
        'close_override_reason',
        'notes',
        'merged_into_session_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'guest_count' => 'integer',
            'status' => DiningSessionStatus::class,
            'started_at' => 'datetime',
            'bill_requested_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'session_number';
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        if ($field !== null) {
            return $this->where($field, $value)->first();
        }

        return $this->where('session_number', $value)
            ->when(ctype_digit((string) $value), fn ($q) => $q->orWhere('id', (int) $value))
            ->first();
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function primaryTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'primary_table_id');
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(TableReservation::class, 'reservation_id');
    }

    public function waiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waiter_user_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by_user_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    public function mergedIntoSession(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_session_id');
    }

    public function sessionTables(): HasMany
    {
        return $this->hasMany(DiningSessionTable::class, 'dining_session_id')->orderByDesc('is_primary')->orderBy('id');
    }

    public function activeSessionTables(): HasMany
    {
        return $this->hasMany(DiningSessionTable::class, 'dining_session_id')
            ->where('status', 'ACTIVE')
            ->orderByDesc('is_primary')
            ->orderBy('id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'dining_session_id')->orderBy('order_round')->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class, 'dining_session_id')->orderBy('created_at')->orderBy('id');
    }

    public function splitBills(): HasMany
    {
        return $this->hasMany(SplitBill::class, 'dining_session_id')->orderBy('split_index')->orderBy('id');
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(TableTransfer::class, 'dining_session_id')->latest('transferred_at');
    }

    public function merges(): HasMany
    {
        return $this->hasMany(TableMerge::class, 'primary_session_id')->latest('merged_at');
    }

    /**
     * @return array{subtotal: float, discount: float, total: float, paidAmount: float, refundedAmount: float, outstandingBalance: float}
     */
    public function financialSummary(): array
    {
        $orders = $this->relationLoaded('orders')
            ? $this->orders
            : $this->orders()->get();

        $subtotalCents = 0;
        $discountCents = 0;
        $bookedCents = 0;
        $collectedCents = 0;
        $refundedCents = 0;

        foreach ($orders as $order) {
            $status = $order->status instanceof OrderStatus ? $order->status : OrderStatus::from((string) $order->status);
            if ($status === OrderStatus::Cancelled) {
                continue;
            }
            $subtotalCents += (int) round((float) $order->subtotal * 100);
            $discountCents += (int) round((float) $order->discount * 100);
            $bookedCents += (int) round($order->bookedAmount() * 100);
            $collectedCents += (int) round($order->collectedAmount() * 100);
            $refundedCents += (int) round($order->refundedAmountValue() * 100);
        }

        $outstandingCents = max($bookedCents - $collectedCents, 0);

        return [
            'subtotal' => round($subtotalCents / 100, 2),
            'discount' => round($discountCents / 100, 2),
            'total' => round($bookedCents / 100, 2),
            'paidAmount' => round($collectedCents / 100, 2),
            'refundedAmount' => round($refundedCents / 100, 2),
            'outstandingBalance' => round($outstandingCents / 100, 2),
        ];
    }
}
