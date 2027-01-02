<?php

namespace App\Console\Commands;

use App\Services\SubscriptionDailyOrderService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class CreateDailySubscriptionOrdersCommand extends Command
{
    protected $signature = 'subscriptions:create-daily-orders {date? : Optional explicit up-to delivery date (Y-m-d); bypasses notice cutoff gate}';

    protected $description = 'Auto-create empty daily subscription orders hourly (today always; tomorrow at/after vacation notice cutoff).';

    public function handle(SubscriptionDailyOrderService $service): int
    {
        $dateArg = $this->argument('date');
        $upTo = $dateArg
            ? CarbonImmutable::parse((string) $dateArg, SubscriptionDailyOrderService::TIMEZONE)->startOfDay()
            : null;

        $res = $service->generateDueOrders($upTo);

        $gateSuffix = $res['gated']
            ? sprintf(', tomorrow gated until %s', $res['cutoff_label'])
            : '';

        $this->info(sprintf(
            'Daily subscription orders up to %s: created %d, skipped %d, already_created %d, failed %d, missed_past %d%s',
            $res['up_to'],
            $res['created'],
            $res['skipped'],
            $res['already_created'],
            $res['failed'],
            $res['missed_past'],
            $gateSuffix,
        ));

        return $res['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
