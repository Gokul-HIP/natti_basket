<?php

namespace App\Listeners;

use App\Enums\SubscriptionPackResultStatus;
use App\Events\ProductStockIncreased;
use App\Jobs\RetryWaitingSubscriptionPacksJob;
use App\Models\SubscriptionPack;
use Carbon\CarbonImmutable;

class RetryWaitingSubscriptionPacksListener
{
    public function handle(ProductStockIncreased $event): void
    {
        $todayStr = CarbonImmutable::now('Asia/Kolkata')->toDateString();

        $packIds = SubscriptionPack::query()
            ->whereDate('delivery_date', '>=', $todayStr)
            ->where('status', '!=', 'cancelled')
            ->whereHas('items', fn ($q) => $q->where('product_id', $event->productId))
            ->whereHas('results', fn ($q) => $q->where('status', SubscriptionPackResultStatus::WaitingForStock->value))
            ->pluck('id');

        foreach ($packIds as $packId) {
            RetryWaitingSubscriptionPacksJob::dispatch((int) $packId);
        }
    }
}
