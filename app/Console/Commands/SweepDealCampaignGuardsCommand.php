<?php

namespace App\Console\Commands;

use App\Services\DealCampaignService;
use Illuminate\Console\Command;

class SweepDealCampaignGuardsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'deals:sweep-guards';

    /**
     * @var string
     */
    protected $description = 'Reconcile Deal of the Day active_product_guard rows (clear stale, activate sole window-eligible)';

    public function handle(DealCampaignService $dealCampaignService): int
    {
        $count = $dealCampaignService->sweepGuards();

        $this->info("Reconciled deal guards for {$count} product(s).");

        return self::SUCCESS;
    }
}
