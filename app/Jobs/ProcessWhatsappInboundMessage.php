<?php

namespace App\Jobs;

use App\Models\WhatsappInboundMessage;
use App\Services\WhatsappInboundMessageService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessWhatsappInboundMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30];

    public function __construct(public int $inboundMessageId) {}

    public function handle(WhatsappInboundMessageService $messages): void
    {
        $inbound = WhatsappInboundMessage::query()->find($this->inboundMessageId);

        if ($inbound === null) {
            return;
        }

        $messages->process($inbound);
    }
}
