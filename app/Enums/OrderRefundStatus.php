<?php

namespace App\Enums;

enum OrderRefundStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Processing = 'processing';
    case ReconciliationRequired = 'reconciliation_required';
    case Processed = 'processed';
    case Failed = 'failed';
    case Rejected = 'rejected';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Pending->value => 'Pending Approval',
            self::Approved->value => 'Approved',
            self::Processing->value => 'Processing',
            self::ReconciliationRequired->value => 'Reconciliation Required',
            self::Processed->value => 'Processed',
            self::Failed->value => 'Failed',
            self::Rejected->value => 'Rejected',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }

    public function reservesCapturedAmount(): bool
    {
        return in_array($this, [
            self::Pending,
            self::Approved,
            self::Processing,
            self::ReconciliationRequired,
            self::Processed,
        ], true);
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'info',
            self::Processing => 'info',
            self::ReconciliationRequired => 'warning',
            self::Processed => 'success',
            self::Failed => 'danger',
            self::Rejected => 'neutral',
        };
    }
}
