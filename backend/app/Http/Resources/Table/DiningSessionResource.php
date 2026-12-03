<?php

namespace App\Http\Resources\Table;

use App\Enums\Order\OrderStatus;
use App\Enums\Table\DiningSessionStatus;
use App\Enums\Table\SplitBillStatus;
use App\Http\Resources\Order\OrderPaymentResource;
use App\Http\Resources\Order\OrderResource;
use App\Models\Table\DiningSession;
use App\Models\Table\DiningSessionTable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DiningSession
 */
class DiningSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $financial = $this->financialSummary();
        $activeTableLinks = $this->relationLoaded('activeSessionTables')
            ? $this->activeSessionTables
            : ($this->relationLoaded('sessionTables')
                ? $this->sessionTables->where('status', 'ACTIVE')
                : collect());

        $tableNumbers = $activeTableLinks
            ->map(static fn (DiningSessionTable $st): ?string => $st->table?->table_number)
            ->filter()
            ->values()
            ->all();

        if ($tableNumbers === [] && $this->relationLoaded('primaryTable') && $this->primaryTable !== null) {
            $tableNumbers = [$this->primaryTable->table_number];
        }

        $elapsedMinutes = $this->started_at !== null
            ? max(0, (int) $this->started_at->diffInMinutes($this->closed_at ?? now()))
            : 0;

        $activeOrders = $this->relationLoaded('orders')
            ? $this->orders->filter(static fn ($o): bool => ($o->status instanceof OrderStatus ? $o->status : OrderStatus::from((string) $o->status)) !== OrderStatus::Cancelled)->values()
            : collect();

        return [
            'id' => $this->id,
            'sessionNumber' => $this->session_number,
            'restaurantId' => $this->restaurant_id,
            'primaryTableId' => $this->primary_table_id,
            'primaryTableNumber' => $this->relationLoaded('primaryTable') ? $this->primaryTable?->table_number : null,
            'primaryFloorName' => $this->relationLoaded('primaryTable') ? $this->primaryTable?->floor?->name : null,
            'tableLabel' => implode(' + ', $tableNumbers),
            'tableNumbers' => $tableNumbers,
            'reservationId' => $this->reservation_id !== null ? (int) $this->reservation_id : null,
            'reservationNumber' => $this->relationLoaded('reservation') ? $this->reservation?->reservation_number : null,
            'guestCount' => (int) $this->guest_count,
            'waiterUserId' => $this->waiter_user_id !== null ? (int) $this->waiter_user_id : null,
            'waiterName' => $this->relationLoaded('waiter') ? $this->waiter?->name : null,
            'customerUserId' => $this->customer_user_id !== null ? (int) $this->customer_user_id : null,
            'customerName' => $this->customer_name,
            'customerPhone' => $this->customer_phone,
            'status' => $this->status instanceof DiningSessionStatus ? $this->status->value : (string) $this->status,
            'startedByName' => $this->relationLoaded('startedBy') ? $this->startedBy?->name : null,
            'startedAt' => $this->started_at?->toIso8601String(),
            'billRequestedAt' => $this->bill_requested_at?->toIso8601String(),
            'closedByName' => $this->relationLoaded('closedBy') ? $this->closedBy?->name : null,
            'closedAt' => $this->closed_at?->toIso8601String(),
            'closeOverrideReason' => $this->close_override_reason,
            'notes' => $this->notes,
            'mergedIntoSessionId' => $this->merged_into_session_id !== null ? (int) $this->merged_into_session_id : null,
            'elapsedMinutes' => $elapsedMinutes,
            'ordersCount' => $activeOrders->count(),
            'financials' => $financial,
            'tables' => $this->whenLoaded('sessionTables', fn (): array => $this->sessionTables->map(static fn (DiningSessionTable $st): array => [
                'id' => $st->id,
                'tableId' => $st->dining_table_id,
                'tableNumber' => $st->table?->table_number,
                'floorName' => $st->table?->floor?->name,
                'isPrimary' => (bool) $st->is_primary,
                'status' => $st->status,
                'attachedAt' => $st->attached_at?->toIso8601String(),
                'detachedAt' => $st->detached_at?->toIso8601String(),
                'notes' => $st->notes,
            ])->values()->all()),
            'orders' => $this->whenLoaded('orders', fn (): array => OrderResource::collection($this->orders)->resolve($request)),
            'payments' => $this->whenLoaded('payments', fn (): array => OrderPaymentResource::collection($this->payments)->resolve($request)),
            'splitBills' => $this->whenLoaded('splitBills', fn (): array => SplitBillResource::collection(
                $this->splitBills->filter(static fn ($sb): bool => ($sb->status instanceof SplitBillStatus ? $sb->status : SplitBillStatus::from((string) $sb->status)) !== SplitBillStatus::Voided)->values()
            )->resolve($request)),
            'transfers' => $this->whenLoaded('transfers', fn (): array => TableTransferResource::collection($this->transfers)->resolve($request)),
            'merges' => $this->whenLoaded('merges', fn (): array => TableMergeResource::collection($this->merges)->resolve($request)),
        ];
    }
}
