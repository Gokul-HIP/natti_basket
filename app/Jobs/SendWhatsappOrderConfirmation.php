<?php

namespace App\Jobs;

use App\Models\WhatsappOrderConfirmation;
use App\Services\WhatsappOrderConfirmationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends the order confirmation WhatsApp text once. Safe to dispatch repeatedly: the service claims a
 * per-order row first. It never throws into the caller, so a WhatsApp problem cannot affect the order.
 */
class SendWhatsappOrderConfirmation implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 120];

    public function __construct(public int $orderId) {}

    public function handle(WhatsappOrderConfirmationService $confirmations): void
    {
        try {
            $status = $confirmations->send($this->orderId);
        } catch (Throwable $exception) {
            Log::warning('WhatsApp order confirmation job failed unexpectedly.', [
                'order_id' => $this->orderId,
                'error' => class_basename($exception),
            ]);

            $this->retryOrGiveUp($confirmations, 'job_error');

            return;
        }

        if ($status === WhatsappOrderConfirmation::STATUS_PENDING || $status === 'busy') {
            $this->retryOrGiveUp($confirmations, 'whatsjet_unreachable');
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(WhatsappOrderConfirmationService::class)->markGaveUp($this->orderId, 'job_failed');
    }

    private function retryOrGiveUp(WhatsappOrderConfirmationService $confirmations, string $reason): void
    {
        if ($this->job !== null && $this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 120);

            return;
        }

        $confirmations->markGaveUp($this->orderId, $reason);
    }
}
