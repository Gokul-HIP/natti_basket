<?php

namespace App\Enums;

enum RazorpayPaymentStatus: string
{
    case Initiated = 'initiated';
    case Pending = 'pending';
    case Authorized = 'authorized';
    case Captured = 'captured';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
    case OrphanRefunded = 'orphan_refunded';
}
