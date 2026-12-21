<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Raised after a verified capture produced an order for a checkout payment attempt
 * (and again, harmlessly, when the same capture is replayed). Listeners must be idempotent.
 */
class CheckoutOrderPaid implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $checkoutPaymentAttemptId,
        public readonly int $orderId,
    ) {}
}
