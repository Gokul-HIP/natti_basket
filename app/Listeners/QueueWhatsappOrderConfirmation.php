<?php

namespace App\Listeners;

use App\Events\CheckoutOrderPaid;
use App\Jobs\SendWhatsappOrderConfirmation;
use App\Models\CheckoutPaymentAttempt;
use App\Services\WebviewCheckoutPaymentService;

/**
 * Queues the WhatsApp confirmation for orders paid through the /w webview checkout only.
 */
class QueueWhatsappOrderConfirmation
{
    public function handle(CheckoutOrderPaid $event): void
    {
        $attempt = CheckoutPaymentAttempt::query()->find($event->checkoutPaymentAttemptId);

        if ($attempt === null || ! WebviewCheckoutPaymentService::isWebviewAttempt($attempt)) {
            return;
        }

        SendWhatsappOrderConfirmation::dispatch($event->orderId)->afterCommit();
    }
}
