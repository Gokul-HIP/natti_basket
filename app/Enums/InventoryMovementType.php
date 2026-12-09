<?php

namespace App\Enums;

enum InventoryMovementType: string
{
    case OpeningStock = 'opening_stock';
    case StockIn = 'stock_in';
    case ManualDeduction = 'manual_deduction';
    case AdjustmentIncrease = 'adjustment_increase';
    case AdjustmentDecrease = 'adjustment_decrease';
    case Wastage = 'wastage';
    case Damage = 'damage';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case TransferReturnIn = 'transfer_return_in';
    case OrderDeduction = 'order_deduction';
    case OrderRestock = 'order_restock';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::OpeningStock->value => 'Opening Stock',
            self::StockIn->value => 'Stock In',
            self::ManualDeduction->value => 'Manual Deduction',
            self::AdjustmentIncrease->value => 'Adjustment (+)',
            self::AdjustmentDecrease->value => 'Adjustment (-)',
            self::Wastage->value => 'Wastage',
            self::Damage->value => 'Damage',
            self::TransferOut->value => 'Transfer Out',
            self::TransferIn->value => 'Transfer In',
            self::TransferReturnIn->value => 'Transfer Return In',
            self::OrderDeduction->value => 'Order Deduction',
            self::OrderRestock->value => 'Order Restock',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }

    public function isAddition(): bool
    {
        return in_array($this, [
            self::OpeningStock,
            self::StockIn,
            self::AdjustmentIncrease,
            self::TransferIn,
            self::TransferReturnIn,
            self::OrderRestock,
        ], true);
    }

    public function badgeVariant(): string
    {
        return $this->isAddition() ? 'ready' : 'warning';
    }
}
