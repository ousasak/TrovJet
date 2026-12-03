<?php

namespace App\Enums\Auth;

enum StaffPermission: string
{
    case TableView = 'table.view';
    case TableCreate = 'table.create';
    case TableUpdate = 'table.update';
    case TableDelete = 'table.delete';
    case TableManageFloor = 'table.manage_floor';
    case TableStartSession = 'table.start_session';
    case TableCloseSession = 'table.close_session';
    case TableTransfer = 'table.transfer';
    case TableMerge = 'table.merge';
    case ReservationView = 'reservation.view';
    case ReservationCreate = 'reservation.create';
    case ReservationUpdate = 'reservation.update';
    case ReservationCancel = 'reservation.cancel';
    case ReservationCheckIn = 'reservation.check_in';
    case SplitBillCreate = 'split_bill.create';
    case SplitBillManage = 'split_bill.manage';
    case SplitBillPay = 'split_bill.pay';
    case WaiterManageOrders = 'waiter.manage_orders';
    case DineInManage = 'dine_in.manage';

    // Phase 4: Inventory, Purchasing, Recipes, Expenses & Profit Reports
    case InventoryView = 'inventory.view';
    case InventoryCreate = 'inventory.create';
    case InventoryUpdate = 'inventory.update';
    case InventoryArchive = 'inventory.archive';
    case InventoryAdjust = 'inventory.adjust';
    case InventoryWasteCreate = 'inventory.waste.create';
    case InventoryWasteApprove = 'inventory.waste.approve';
    case InventoryCount = 'inventory.count';
    case InventoryCountApprove = 'inventory.count.approve';
    case InventoryTransfer = 'inventory.transfer';
    case InventoryOverride = 'inventory.override';
    case SupplierView = 'supplier.view';
    case SupplierManage = 'supplier.manage';
    case PurchaseView = 'purchase.view';
    case PurchaseCreate = 'purchase.create';
    case PurchaseApprove = 'purchase.approve';
    case PurchaseReceive = 'purchase.receive';
    case RecipeView = 'recipe.view';
    case RecipeCreate = 'recipe.create';
    case RecipeUpdate = 'recipe.update';
    case RecipeCostView = 'recipe.cost.view';
    case ExpenseView = 'expense.view';
    case ExpenseCreate = 'expense.create';
    case ExpenseApprove = 'expense.approve';
    case ReportsInventory = 'reports.inventory';
    case ReportsProfit = 'reports.profit';

    // Phase 5 — Delivery, Loyalty, Promotions & Business Analytics
    case DeliveryView = 'delivery.view';
    case DeliveryManage = 'delivery.manage';
    case DeliveryAssign = 'delivery.assign';
    case DeliveryZoneManage = 'delivery.zone_manage';
    case DeliveryCodCollect = 'delivery.cod_collect';
    case DriversView = 'drivers.view';
    case DriversManage = 'drivers.manage';
    case LoyaltyView = 'loyalty.view';
    case LoyaltyManage = 'loyalty.manage';
    case LoyaltyAdjust = 'loyalty.adjust';
    case PromotionsView = 'promotions.view';
    case PromotionsManage = 'promotions.manage';
    case AnalyticsView = 'analytics.view';
    case AnalyticsExport = 'analytics.export';

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $p): string => $p->value, self::cases());
    }

    /**
     * @return list<string>
     */
    public static function defaultsForStaffRole(?StaffRole $staffRole): array
    {
        return match ($staffRole) {
            StaffRole::Manager => self::allValues(),
            StaffRole::Waiter => [
                self::TableView->value,
                self::TableStartSession->value,
                self::TableCloseSession->value,
                self::TableTransfer->value,
                self::ReservationView->value,
                self::ReservationCreate->value,
                self::ReservationUpdate->value,
                self::ReservationCheckIn->value,
                self::SplitBillCreate->value,
                self::WaiterManageOrders->value,
                self::DineInManage->value,
                self::LoyaltyView->value,
                self::PromotionsView->value,
            ],
            StaffRole::Cashier => [
                self::TableView->value,
                self::TableCloseSession->value,
                self::ReservationView->value,
                self::SplitBillCreate->value,
                self::SplitBillManage->value,
                self::SplitBillPay->value,
                self::DineInManage->value,
                self::InventoryView->value,
                self::RecipeView->value,
                self::DeliveryView->value,
                self::DeliveryCodCollect->value,
                self::LoyaltyView->value,
                self::PromotionsView->value,
            ],
            StaffRole::Kitchen => [
                self::TableView->value,
                self::InventoryView->value,
                self::InventoryWasteCreate->value,
                self::RecipeView->value,
                self::DeliveryView->value,
            ],
            StaffRole::InventoryClerk => [
                self::InventoryView->value,
                self::InventoryCreate->value,
                self::InventoryUpdate->value,
                self::InventoryAdjust->value,
                self::InventoryWasteCreate->value,
                self::InventoryCount->value,
                self::InventoryTransfer->value,
                self::SupplierView->value,
                self::SupplierManage->value,
                self::PurchaseView->value,
                self::PurchaseCreate->value,
                self::PurchaseReceive->value,
                self::RecipeView->value,
                self::RecipeCreate->value,
                self::RecipeUpdate->value,
                self::RecipeCostView->value,
                self::ReportsInventory->value,
                self::AnalyticsView->value,
            ],
            StaffRole::Accountant => [
                self::InventoryView->value,
                self::SupplierView->value,
                self::PurchaseView->value,
                self::RecipeView->value,
                self::RecipeCostView->value,
                self::ExpenseView->value,
                self::ExpenseCreate->value,
                self::ExpenseApprove->value,
                self::ReportsInventory->value,
                self::ReportsProfit->value,
                self::DeliveryView->value,
                self::LoyaltyView->value,
                self::PromotionsView->value,
                self::AnalyticsView->value,
                self::AnalyticsExport->value,
            ],
            null => [
                self::TableView->value,
                self::TableStartSession->value,
                self::TableCloseSession->value,
                self::ReservationView->value,
                self::ReservationCreate->value,
                self::ReservationUpdate->value,
                self::ReservationCancel->value,
                self::ReservationCheckIn->value,
                self::SplitBillCreate->value,
                self::SplitBillManage->value,
                self::SplitBillPay->value,
                self::WaiterManageOrders->value,
                self::DineInManage->value,
                self::InventoryView->value,
                self::InventoryWasteCreate->value,
                self::SupplierView->value,
                self::PurchaseView->value,
                self::RecipeView->value,
                self::ExpenseView->value,
                self::DeliveryView->value,
                self::LoyaltyView->value,
                self::PromotionsView->value,
            ],
        };
    }
}
