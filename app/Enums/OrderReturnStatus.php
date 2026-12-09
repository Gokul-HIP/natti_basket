<?php

namespace App\Enums;

enum OrderReturnStatus: string
{
    case PendingReceipt = 'pending_receipt';
    case PartiallyReceived = 'partially_received';
    case ReceivedPendingInspection = 'received_pending_inspection';
    case PartiallyInspected = 'partially_inspected';
    case Inspected = 'inspected';
    case Closed = 'closed';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::PendingReceipt->value => 'Pending Receipt',
            self::PartiallyReceived->value => 'Partially Received',
            self::ReceivedPendingInspection->value => 'Received (Pending Inspection)',
            self::PartiallyInspected->value => 'Partially Inspected',
            self::Inspected->value => 'Inspected',
            self::Closed->value => 'Closed',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }
}
