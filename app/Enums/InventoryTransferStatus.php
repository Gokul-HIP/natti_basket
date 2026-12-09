<?php

namespace App\Enums;

enum InventoryTransferStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Dispatched = 'dispatched';
    case Received = 'received';
    case PartiallyReceived = 'partially_received';
    case Reconciled = 'reconciled';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Pending->value => 'Pending',
            self::Approved->value => 'Approved',
            self::Dispatched->value => 'Dispatched',
            self::PartiallyReceived->value => 'Partially Received',
            self::Received->value => 'Received',
            self::Reconciled->value => 'Reconciled',
            self::Rejected->value => 'Rejected',
            self::Cancelled->value => 'Cancelled',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Received, self::Reconciled => 'ready',
            self::Approved, self::Dispatched => 'info',
            self::Pending, self::PartiallyReceived => 'warning',
            self::Rejected, self::Cancelled => 'neutral',
        };
    }
}
