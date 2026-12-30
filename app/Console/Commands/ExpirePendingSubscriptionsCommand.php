<?php

namespace App\Console\Commands;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class ExpirePendingSubscriptionsCommand extends Command
{
    protected $signature = 'subscriptions:expire-pending';

    protected $description = 'Cancel pending_payment subscriptions older than 30 minutes and release live_user_id.';

    public function handle(): int
    {
        $cutoff = CarbonImmutable::now('Asia/Kolkata')->subMinutes(30);

        $expired = Subscription::query()
            ->where('status', SubscriptionStatus::PendingPayment->value)
            ->where('created_at', '<', $cutoff)
            ->get();

        $count = 0;
        foreach ($expired as $subscription) {
            $subscription->status = SubscriptionStatus::Cancelled;
            $subscription->live_user_id = null;
            $subscription->payment_status = 'expired';
            $subscription->cancelled_at = CarbonImmutable::now('Asia/Kolkata');
            $subscription->cancel_reason = 'Payment not completed within 30 minutes.';
            $subscription->save();
            $count++;
        }

        $this->info("Expired {$count} pending subscription(s).");

        return self::SUCCESS;
    }
}
