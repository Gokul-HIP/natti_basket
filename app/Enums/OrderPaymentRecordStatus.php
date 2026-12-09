<?php

namespace App\Enums;

enum OrderPaymentRecordStatus: string
{
    case Initiated = 'initiated';
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case ReconciliationRequired = 'reconciliation_required';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Initiated->value => 'Initiated',
            self::Pending->value => 'Pending',
            self::Paid->value => 'Paid',
            self::Failed->value => 'Failed',
            self::ReconciliationRequired->value => 'Reconciliation Required',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }
}
