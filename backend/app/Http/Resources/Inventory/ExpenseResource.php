<?php

namespace App\Http\Resources\Inventory;

use App\Enums\Inventory\ApprovalStatus;
use App\Models\Inventory\Expense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Expense
 */
class ExpenseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'expenseNumber' => $this->expense_number,
            'restaurantId' => (int) $this->restaurant_id,
            'expenseCategoryId' => (int) $this->expense_category_id,
            'category' => $this->whenLoaded('category', fn (): ?array => $this->category ? (new ExpenseCategoryResource($this->category))->resolve($request) : null),
            'description' => $this->description,
            'amount' => (float) $this->amount,
            'currency' => $this->currency,
            'exchangeRateSnapshot' => (float) $this->exchange_rate_snapshot,
            'amountUsd' => (float) $this->amount_usd,
            'expenseDate' => $this->expense_date?->toDateString(),
            'paymentMethod' => $this->payment_method,
            'referenceNumber' => $this->reference_number,
            'attachmentUrl' => $this->attachment_url,
            'notes' => $this->notes,
            'status' => $this->status instanceof ApprovalStatus ? $this->status->value : (string) $this->status,
            'rejectionReason' => $this->rejection_reason,
            'createdByName' => $this->whenLoaded('createdBy', fn () => $this->createdBy?->name),
            'approvedByName' => $this->whenLoaded('approvedBy', fn () => $this->approvedBy?->name),
            'approvedAt' => $this->approved_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
