<?php

namespace App\Console\Commands;

use App\Enums\SubscriptionDeliveryStatus;
use App\Models\Subscription;
use App\Models\SubscriptionDelivery;
use Illuminate\Console\Command;

class BackfillSubscriptionUpdatedDatesCommand extends Command
{
    protected $signature = 'subscriptions:backfill-updated-dates {--apply : Write changes (default is dry-run)}';

    protected $description = 'Pair existing skipped_vacation rows with trailing compensating rows to backfill updated_date and extension_for_delivery_id.';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $pairedTotal = 0;

        $subscriptions = Subscription::query()
            ->whereHas('deliveries', fn ($q) => $q
                ->where('status', SubscriptionDeliveryStatus::SkippedVacation->value)
                ->whereNull('updated_date'))
            ->orderBy('id')
            ->get();

        foreach ($subscriptions as $subscription) {
            $skippedRows = SubscriptionDelivery::query()
                ->where('subscription_id', $subscription->id)
                ->where('status', SubscriptionDeliveryStatus::SkippedVacation->value)
                ->whereNull('updated_date')
                ->orderBy('delivery_date')
                ->orderBy('id')
                ->get();

            if ($skippedRows->isEmpty()) {
                continue;
            }

            $compCandidates = SubscriptionDelivery::query()
                ->where('subscription_id', $subscription->id)
                ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
                ->whereNull('extension_for_delivery_id')
                ->orderByDesc('delivery_date')
                ->orderByDesc('id')
                ->limit($skippedRows->count())
                ->get()
                ->sortBy('delivery_date')
                ->values();

            foreach ($skippedRows->values() as $idx => $skipped) {
                $comp = $compCandidates->get($idx);
                if ($comp === null) {
                    $this->line(sprintf(
                        '  [sub #%d] skipped #%d (%s) -> no compensating row found',
                        $subscription->id,
                        $skipped->id,
                        $skipped->delivery_date->toDateString(),
                    ));

                    continue;
                }

                $this->line(sprintf(
                    '  [sub #%d] skipped #%d (%s) -> comp #%d (%s)%s',
                    $subscription->id,
                    $skipped->id,
                    $skipped->delivery_date->toDateString(),
                    $comp->id,
                    $comp->delivery_date->toDateString(),
                    $apply ? ' [APPLIED]' : ' [DRY-RUN]',
                ));

                if ($apply) {
                    $skipped->update(['updated_date' => $comp->delivery_date->toDateString()]);
                    $comp->update(['extension_for_delivery_id' => $skipped->id]);
                }

                $pairedTotal++;
            }
        }

        $this->info(sprintf(
            '%s: %d pair(s) %s.',
            $apply ? 'Applied' : 'Dry run complete',
            $pairedTotal,
            $apply ? 'updated' : 'ready (re-run with --apply to write)',
        ));

        return self::SUCCESS;
    }
}
