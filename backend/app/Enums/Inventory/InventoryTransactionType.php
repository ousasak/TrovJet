<?php

namespace App\Enums\Inventory;

enum InventoryTransactionType: string
{
    case OpeningStock = 'OPENING_STOCK';
    case PurchaseReceived = 'PURCHASE_RECEIVED';
    case RecipeConsumption = 'RECIPE_CONSUMPTION';
    case StockAdjustmentIn = 'STOCK_ADJUSTMENT_IN';
    case StockAdjustmentOut = 'STOCK_ADJUSTMENT_OUT';
    case Waste = 'WASTE';
    case ExpiredStock = 'EXPIRED_STOCK';
    case ReturnToSupplier = 'RETURN_TO_SUPPLIER';
    case StockTransferIn = 'STOCK_TRANSFER_IN';
    case StockTransferOut = 'STOCK_TRANSFER_OUT';
    case Reservation = 'RESERVATION';
    case ReservationRelease = 'RESERVATION_RELEASE';
    case ConsumptionReversal = 'CONSUMPTION_REVERSAL';

    public function affectsOnHand(): bool
    {
        return ! in_array($this, [self::Reservation, self::ReservationRelease], true);
    }
}
