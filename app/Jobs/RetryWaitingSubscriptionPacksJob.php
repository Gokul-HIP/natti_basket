<?php

namespace App\Jobs;

use App\Enums\SubscriptionPackResultStatus;
use App\Models\SubscriptionPack;
use App\Services\SubscriptionPackOrderService;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RetryWaitingSubscriptionPacksJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $uniqueFor = 30;

    public function __construct(
        public int $packId,
    ) {}

    public function uniqueId(): string
    {
        return 'retry-waiting-pack-'.$this->packId;
    }

    public function handle(SubscriptionPackOrderService $service): void
    {
        $pack = SubscriptionPack::query()->find($this->packId);
        if ($pack === null) {
            return;
        }

        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        if ($pack->delivery_date->setTimezone('Asia/Kolkata')->startOfDay()->lt($today)) {
            return;
        }

        $hasWaiting = $pack->results()
            ->where('status', SubscriptionPackResultStatus::WaitingForStock->value)
            ->exists();
        if (! $hasWaiting) {
            return;
        }

        $service->generateOrders($pack, null, true);
    }
}
