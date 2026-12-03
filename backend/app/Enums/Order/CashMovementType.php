<?php

namespace App\Enums\Order;

enum CashMovementType: string
{
    case CashIn = 'CASH_IN';
    case CashOut = 'CASH_OUT';
    case CashDeposit = 'CASH_DEPOSIT';
    case CashWithdrawal = 'CASH_WITHDRAWAL';
    case CashSale = 'CASH_SALE';
    case CashRefund = 'CASH_REFUND';
    case Adjustment = 'ADJUSTMENT';
}
