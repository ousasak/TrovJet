<?php

namespace App\Http\Resources\Inventory;

use App\Enums\Inventory\SupplierStatus;
use App\Models\Inventory\Supplier;
use App\Models\Inventory\SupplierIngredient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Supplier
 */
class SupplierResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'restaurantId' => (int) $this->restaurant_id,
            'code' => $this->code,
            'name' => $this->name,
            'contactPerson' => $this->contact_person,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'taxId' => $this->tax_id,
            'paymentTerms' => $this->payment_terms,
            'notes' => $this->notes,
            'status' => $this->status instanceof SupplierStatus ? $this->status->value : (string) $this->status,
            'archivedAt' => $this->archived_at?->toIso8601String(),
            'purchaseOrdersCount' => $this->whenCounted('purchaseOrders', (int) ($this->purchase_orders_count ?? 0)),
            'ingredientsCount' => $this->whenCounted('supplierIngredients', (int) ($this->supplier_ingredients_count ?? 0)),
            'supplierIngredients' => $this->whenLoaded('supplierIngredients', fn (): array => $this->supplierIngredients->map(static fn (SupplierIngredient $link): array => [
                'id' => $link->id,
                'ingredientId' => $link->ingredient_id,
                'ingredientSku' => $link->ingredient?->sku,
                'ingredientName' => $link->ingredient?->name,
                'baseUnitCode' => $link->ingredient?->baseUnit?->code,
                'purchaseUnitId' => $link->purchase_unit_id,
                'purchaseUnitCode' => $link->purchaseUnit?->code,
                'supplierSku' => $link->supplier_sku,
                'lastUnitPrice' => $link->last_unit_price !== null ? (float) $link->last_unit_price : null,
                'leadTimeDays' => $link->lead_time_days,
                'isPreferred' => (bool) $link->is_preferred,
            ])->values()->all()),
            'purchaseOrders' => $this->whenLoaded('purchaseOrders', fn (): array => PurchaseOrderResource::collection($this->purchaseOrders)->resolve($request)),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
