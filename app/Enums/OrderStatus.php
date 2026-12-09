<?php

namespace App\Enums;

enum OrderStatus: string
{
    case PendingPayment = 'pending_payment';
    case Placed = 'placed';
    case Confirmed = 'confirmed';
    case Packing = 'packing';
    case ReadyForDispatch = 'ready_for_dispatch';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case ReturnPending = 'return_pending';
    case ReturnedToStore = 'returned_to_store';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::PendingPayment->value => 'Pending Payment',
            self::Placed->value => 'Placed',
            self::Confirmed->value => 'Confirmed',
            self::Packing->value => 'Packing',
            self::ReadyForDispatch->value => 'Ready for Dispatch',
            self::Completed->value => 'Completed',
            self::Cancelled->value => 'Cancelled',
            self::ReturnPending->value => 'Return Pending',
            self::ReturnedToStore->value => 'Returned to Store',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::PendingPayment => 'warning',
            self::Placed => 'info',
            self::Confirmed => 'info',
            self::Packing => 'warning',
            self::ReadyForDispatch => 'info',
            self::Completed => 'success',
            self::Cancelled => 'danger',
            self::ReturnPending => 'warning',
            self::ReturnedToStore => 'neutral',
        };
    }

    public function isCancellable(): bool
    {
        return in_array($this, [
            self::PendingPayment,
            self::Placed,
            self::Confirmed,
            self::Packing,
            self::ReadyForDispatch,
        ], true);
    }
}
