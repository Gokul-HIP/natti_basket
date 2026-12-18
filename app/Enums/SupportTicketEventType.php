<?php

namespace App\Enums;

enum SupportTicketEventType: string
{
    case Created = 'created';
    case StatusChanged = 'status_changed';
    case Assigned = 'assigned';
    case PriorityChanged = 'priority_changed';
    case Reopened = 'reopened';
    case MessagePosted = 'message_posted';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Created',
            self::StatusChanged => 'Status changed',
            self::Assigned => 'Assigned',
            self::PriorityChanged => 'Priority changed',
            self::Reopened => 'Reopened',
            self::MessagePosted => 'Message posted',
        };
    }
}
