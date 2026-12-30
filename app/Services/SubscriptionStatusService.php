<?php

namespace App\Services;

use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionPauseStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Single source of truth for effective subscription status based on Asia/Kolkata dates.
 *
 * Rules:
 * - Cancelled / PendingPayment: returned as stored.
 * - Completed: stored completed, OR all deliveries delivered, OR end_date strictly before today.
 * - Upcoming: start_date > today.
 * - Paused: today falls within an active/scheduled pause window.
 * - Active: start_date <= today and not ended, paused, or cancelled.
 */
class SubscriptionStatusService
{
    public const TIMEZONE = 'Asia/Kolkata';

    public function effectiveStatus(Subscription $subscription, ?CarbonInterface $on = null): SubscriptionStatus
    {
        if (in_array($subscription->status, [SubscriptionStatus::Cancelled, SubscriptionStatus::PendingPayment], true)) {
            return $subscription->status;
        }

        if ($subscription->status === SubscriptionStatus::Completed) {
            return SubscriptionStatus::Completed;
        }

        $today = ($on !== null
            ? CarbonImmutable::instance($on)
            : CarbonImmutable::now(self::TIMEZONE)
        )->setTimezone(self::TIMEZONE)->startOfDay();
        $todayStr = $today->toDateString();

        // If end_date has strictly passed, it's completed.
        if ($subscription->end_date !== null && $subscription->end_date->setTimezone(self::TIMEZONE)->startOfDay()->lt($today)) {
            return SubscriptionStatus::Completed;
        }

        // If delivered_count already reached plan_days, it's completed.
        $deliveredCount = $subscription->relationLoaded('deliveries')
            ? $subscription->deliveries->where('status', SubscriptionDeliveryStatus::Delivered)->count()
            : ($subscription->getAttribute('delivered_count') !== null
                ? (int) $subscription->getAttribute('delivered_count')
                : $subscription->deliveries()->where('status', SubscriptionDeliveryStatus::Delivered->value)->count());

        if ((int) $subscription->plan_days > 0 && $deliveredCount >= (int) $subscription->plan_days) {
            return SubscriptionStatus::Completed;
        }

        // Start date strictly in the future -> Upcoming.
        if ($subscription->start_date !== null && $subscription->start_date->setTimezone(self::TIMEZONE)->startOfDay()->gt($today)) {
            return SubscriptionStatus::Upcoming;
        }

        // Inside an active/scheduled pause today -> Paused.
        if ($this->isPausedOn($subscription, $todayStr)) {
            return SubscriptionStatus::Paused;
        }

        return SubscriptionStatus::Active;
    }

    public function isPausedOn(Subscription $subscription, string $dateStr): bool
    {
        if ($subscription->relationLoaded('pauses')) {
            return $subscription->pauses->contains(function ($pause) use ($dateStr): bool {
                if (! in_array($pause->status, [SubscriptionPauseStatus::Active, SubscriptionPauseStatus::Scheduled], true)) {
                    return false;
                }

                return $pause->from_date->toDateString() <= $dateStr
                    && $pause->to_date->toDateString() >= $dateStr;
            });
        }

        return $subscription->pauses()
            ->whereIn('status', [SubscriptionPauseStatus::Active->value, SubscriptionPauseStatus::Scheduled->value])
            ->where('from_date', '<=', $dateStr)
            ->where('to_date', '>=', $dateStr)
            ->exists();
    }

    /**
     * Persist status transition for a single subscription if its effective status differs.
     */
    public function sync(Subscription $subscription, ?CarbonInterface $on = null): bool
    {
        if (in_array($subscription->status, [SubscriptionStatus::Cancelled, SubscriptionStatus::PendingPayment, SubscriptionStatus::Completed], true)) {
            return false;
        }

        $effective = $this->effectiveStatus($subscription, $on);
        if ($effective === $subscription->status) {
            return false;
        }

        $subscription->status = $effective;
        if ($effective === SubscriptionStatus::Completed) {
            $subscription->live_user_id = null;
        }
        $subscription->save();

        return true;
    }

    /**
     * Persist transitions for all non-terminal subscriptions.
     */
    public function syncAll(?CarbonInterface $on = null): int
    {
        $today = ($on !== null
            ? CarbonImmutable::instance($on)
            : CarbonImmutable::now(self::TIMEZONE)
        )->setTimezone(self::TIMEZONE);

        $subs = Subscription::query()
            ->with(['pauses'])
            ->withCount([
                'deliveries as delivered_count' => fn ($q) => $q->where('status', SubscriptionDeliveryStatus::Delivered->value),
            ])
            ->whereIn('status', [
                SubscriptionStatus::Upcoming->value,
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Paused->value,
            ])
            ->get();

        $updated = 0;
        foreach ($subs as $sub) {
            if ($this->sync($sub, $today)) {
                $updated++;
            }
        }

        return $updated;
    }
}
