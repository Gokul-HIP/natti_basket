<?php

namespace App\Jobs;

use App\Models\SubscriptionPack;
use App\Services\SubscriptionPackOrderService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateSubscriptionPackOrdersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public function __construct(
        public int $packId,
        public bool $onlyFailed = false,
    ) {}

    public function handle(SubscriptionPackOrderService $service): void
    {
        $pack = SubscriptionPack::query()->find($this->packId);
        if ($pack === null) {
            return;
        }

        $service->generateOrders($pack, null, $this->onlyFailed);
    }
}
