<?php

namespace App\Enums;

enum SupportTicketStatus: string
{
    case Open = 'open';
    case Assigned = 'assigned';
    case PendingCustomer = 'pending_customer';
    case PendingStaff = 'pending_staff';
    case Resolved = 'resolved';
    case Closed = 'closed';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Open->value => 'Open',
            self::Assigned->value => 'Assigned',
            self::PendingCustomer->value => 'Pending Customer',
            self::PendingStaff->value => 'Pending Staff',
            self::Resolved->value => 'Resolved',
            self::Closed->value => 'Closed',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }

    public function badgeColor(): string
    {
        return $this->badgeVariant();
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Open => 'new',
            self::Assigned => 'assigned',
            self::PendingCustomer => 'preparing',
            self::PendingStaff => 'warning',
            self::Resolved => 'success',
            self::Closed => 'neutral',
        };
    }

    public function allowsCustomerReply(): bool
    {
        return $this !== self::Closed;
    }

    public function isTerminal(): bool
    {
        return $this === self::Closed;
    }
}
