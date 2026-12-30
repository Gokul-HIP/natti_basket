<?php

namespace App\Console\Commands;

use App\Services\SubscriptionStatusService;
use Illuminate\Console\Command;

class SyncSubscriptionStatusesCommand extends Command
{
    protected $signature = 'subscriptions:sync-status';

    protected $description = 'Sync stored subscription statuses (upcoming -> active -> paused -> completed) in Asia/Kolkata.';

    public function handle(SubscriptionStatusService $statusService, \App\Services\SubscriptionPackOrderService $packService): int
    {
        $updated = $statusService->syncAll();
        $missed = $packService->expirePastWaitingDeliveries();
        $this->info("Synced {$updated} subscription status transition(s); marked {$missed} past waiting delivery row(s) missed.");

        return self::SUCCESS;
    }
}
