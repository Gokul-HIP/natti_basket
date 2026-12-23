<?php

namespace App\Enums;

enum WalletTransactionSource: string
{
    case Cashback = 'cashback';
    case Refund = 'refund';
    case OrderPayment = 'order_payment';
    case AdminAdjustment = 'admin_adjustment';
    case Reversal = 'reversal';
    case Referral = 'referral';

    public function label(): string
    {
        return match ($this) {
            self::Cashback => 'Cashback',
            self::Refund => 'Refund',
            self::OrderPayment => 'Order payment',
            self::AdminAdjustment => 'Adjustment',
            self::Reversal => 'Cashback reversal',
            self::Referral => 'Referral reward',
        };
    }

    /**
     * The label a customer sees. While cashback is switched off the ledger rows stay (it is the customer's money),
     * but they no longer use the word "cashback".
     */
    public function customerLabel(bool $cashbackVisible): string
    {
        if ($cashbackVisible) {
            return $this->label();
        }

        return match ($this) {
            self::Cashback => 'Wallet credit',
            self::Reversal => 'Wallet adjustment',
            default => $this->label(),
        };
    }
}
