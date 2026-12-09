<?php

namespace App\Enums;

enum OrderPaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case ReconciliationRequired = 'reconciliation_required';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Unpaid->value => 'Unpaid',
            self::Pending->value => 'Pending',
            self::Paid->value => 'Paid',
            self::Failed->value => 'Failed',
            self::ReconciliationRequired->value => 'Reconciliation Required',
            self::PartiallyRefunded->value => 'Partially Refunded',
            self::Refunded->value => 'Refunded',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Unpaid => 'neutral',
            self::Pending => 'warning',
            self::Paid => 'success',
            self::Failed => 'danger',
            self::ReconciliationRequired => 'warning',
            self::PartiallyRefunded => 'info',
            self::Refunded => 'neutral',
        };
    }
}
