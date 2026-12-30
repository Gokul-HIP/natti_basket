<?php

namespace App\Console\Commands;

use App\Models\SubscriptionPack;
use App\Services\SubscriptionPackOrderService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class CreateSubscriptionPackOrdersCommand extends Command
{
    protected $signature = 'subscriptions:create-pack-orders {date? : Delivery date (Y-m-d), defaults to tomorrow IST}';

    protected $description = 'Create zero-payment orders for a published Daily Pack on the given date.';

    public function handle(SubscriptionPackOrderService $service): int
    {
        $rawDate = $this->argument('date');
        $date = $rawDate
            ? CarbonImmutable::parse((string) $rawDate, 'Asia/Kolkata')->toDateString()
            : CarbonImmutable::now('Asia/Kolkata')->addDay()->toDateString();

        $pack = SubscriptionPack::query()
            ->whereDate('delivery_date', $date)
            ->where('status', '!=', 'cancelled')
            ->first();

        if ($pack === null) {
            $this->warn("No active Daily Pack found for {$date}.");

            return self::SUCCESS;
        }

        $result = $service->generateOrders($pack);
        $this->info("Pack #{$pack->id} ({$date}): created={$result['created']}, skipped={$result['skipped']}, needs_attention={$result['needs_attention']}, already_created={$result['already_created']}.");

        return self::SUCCESS;
    }
}
