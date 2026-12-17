<?php

namespace App\Enums;

enum CheckoutPaymentAttemptStatus: string
{
    case Initiated = 'initiated';
    case Failed = 'failed';
    case Abandoned = 'abandoned';
    case Superseded = 'superseded';
    case Completed = 'completed';

    public function isOpen(): bool
    {
        return $this === self::Initiated;
    }

    public function isRecoverable(): bool
    {
        return in_array($this, [self::Initiated, self::Failed, self::Abandoned], true);
    }
}
