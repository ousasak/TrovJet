<?php

namespace App\Http\Resources\Order;

use App\Enums\Order\CashMovementType;
use App\Enums\Order\CashShiftStatus;
use App\Models\Order\CashMovement;
use App\Models\Order\CashShift;
use App\Services\Cashier\CashierShiftService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CashShift
 */
class CashShiftResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->status instanceof CashShiftStatus
            ? $this->status->value
            : (string) $this->status;

        $metrics = app(CashierShiftService::class)->computeShiftMetrics($this->resource);

        return [
            'id' => $this->id,
            'shiftNumber' => $this->shift_number,
            'restaurantId' => $this->restaurant_id,
            'register' => $this->whenLoaded('register', fn (): ?array => $this->register ? [
                'id' => $this->register->id,
                'code' => $this->register->code,
                'name' => $this->register->name,
            ] : null),
            'cashier' => $this->whenLoaded('cashier', fn (): ?array => $this->cashier ? [
                'id' => $this->cashier->id,
                'name' => $this->cashier->name,
                'email' => $this->cashier->email,
            ] : null),
            'status' => $status,
            'openingFloatUsd' => (float) $this->opening_float_usd,
            'openingFloatKhr' => (float) $this->opening_float_khr,
            'openingNotes' => $this->opening_notes,
            'openedAt' => $this->opened_at?->toIso8601String(),
            'openedByName' => $this->relationLoaded('openedBy') ? $this->openedBy?->name : null,
            'expectedCashUsd' => $this->expected_cash_usd !== null ? (float) $this->expected_cash_usd : (float) $metrics['expectedCashUsd'],
            'expectedCashKhr' => $this->expected_cash_khr !== null ? (float) $this->expected_cash_khr : (float) $metrics['expectedCashKhr'],
            'countedCashUsd' => $this->counted_cash_usd !== null ? (float) $this->counted_cash_usd : null,
            'countedCashKhr' => $this->counted_cash_khr !== null ? (float) $this->counted_cash_khr : null,
            'varianceUsd' => $this->variance_usd !== null ? (float) $this->variance_usd : null,
            'varianceKhr' => $this->variance_khr !== null ? (float) $this->variance_khr : null,
            'closingNotes' => $this->closing_notes,
            'closedAt' => $this->closed_at?->toIso8601String(),
            'closedByName' => $this->relationLoaded('closedBy') ? $this->closedBy?->name : null,
            'reviewedAt' => $this->reviewed_at?->toIso8601String(),
            'reviewedByName' => $this->relationLoaded('reviewedBy') ? $this->reviewedBy?->name : null,
            'reviewNotes' => $this->review_notes,
            'metrics' => $metrics,
            'movements' => $this->whenLoaded('movements', fn (): array => $this->movements->map(static fn (CashMovement $m): array => [
                'id' => $m->id,
                'type' => $m->type instanceof CashMovementType ? $m->type->value : (string) $m->type,
                'amount' => (float) $m->amount,
                'currency' => $m->currency,
                'reason' => $m->reason,
                'reference' => $m->reference,
                'createdByName' => $m->relationLoaded('createdBy') ? $m->createdBy?->name : null,
                'approvedByName' => $m->relationLoaded('approvedBy') ? $m->approvedBy?->name : null,
                'occurredAt' => $m->occurred_at?->toIso8601String(),
            ])->values()->all()),
        ];
    }
}
