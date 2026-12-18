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
    case SessionStarted = 'session_started';
    case SessionExtended = 'session_extended';
    case SessionExpired = 'session_expired';
    case SessionReopened = 'session_reopened';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Created',
            self::StatusChanged => 'Status changed',
            self::Assigned => 'Assigned',
            self::PriorityChanged => 'Priority changed',
            self::Reopened => 'Reopened',
            self::MessagePosted => 'Message posted',
            self::SessionStarted => 'Chat session started',
            self::SessionExtended => 'Chat session extended',
            self::SessionExpired => 'Chat session expired',
            self::SessionReopened => 'Chat session reopened',
        };
    }
}
